/**
 * Live tab: renders a riff's tab file (Guitar Pro, MusicXML or alphaTex) with alphaTab as a horizontal
 * strip and moves a cursor in step with the video.
 *
 * Data: riff.tab = { file: 'assets/tabs/.../riff.gp' } or { tex: '...alphaTex...' }, optional track (0-based).
 *       segment.tabBars = [from, to], 1-based bar numbers of the file the shot plays.
 * The video is a set of shots, not one take, so each shot is mapped to its own bars and the bars'
 * musical length is stretched over the shot's length in the video.
 */
(function (global) {
    'use strict';

    var QUARTER = 960; // alphaTab ticks per quarter note
    // Paths are resolved from this script, so the admin (one folder down) loads the same files.
    var script = typeof document !== 'undefined' && document.currentScript;
    var BASE = script && script.src ? script.src.replace(/js\/tab-live\.js.*$/, '') : '';
    // Size of the live tab when the page sets none (the admin preview); the practice page sets it in css/riff-dna.css.
    var DEFAULT_SCALE = 0.85;
    var LIB = BASE + 'js/vendor/alphatab/alphaTab.min.js?v=1.6.3';
    var FONTS = BASE + 'js/vendor/alphatab/font/';

    // ---- Timing (pure, unit-tested) ----

    /** Length of every master bar in milliseconds, carrying tempo changes forward. */
    function barDurations(masterBars, scoreTempo) {
        var bpm = scoreTempo || 120;
        return masterBars.map(function (mb) {
            var auto = mb.tempoAutomations && mb.tempoAutomations.length ? mb.tempoAutomations[0] : mb.tempoAutomation;
            if (auto && auto.value > 0) bpm = auto.value;
            var ticks = typeof mb.calculateDuration === 'function' ? mb.calculateDuration() : mb.ticks;
            return { ticks: ticks, ms: ticks / QUARTER * 60000 / bpm };
        });
    }

    /**
     * Where the cursor is at video time t inside a shot.
     * bars: [{ ticks, ms, x0, x1, beats: [{ start, x }] }] for the shot's bars in order.
     * Returns { bar, beat, x } with bar/beat as indices into the arrays given.
     */
    function cursorAt(bars, segStart, segEnd, t) {
        if (!bars.length) return null;
        var total = bars.reduce(function (s, b) { return s + b.ms; }, 0);
        var span = Math.max(0.001, segEnd - segStart);
        var ms = Math.min(1, Math.max(0, (t - segStart) / span)) * total;
        var i = 0;
        while (i < bars.length - 1 && ms >= bars[i].ms) { ms -= bars[i].ms; i++; }
        var bar = bars[i];
        var tick = Math.min(bar.ticks, (bar.ms ? ms / bar.ms : 0) * bar.ticks);
        var beat = beatAt(bar, tick);
        return { bar: i, beat: beat.k, x: beat.x };
    }

    // Cursor x at a tick inside a laid-out bar: between the beats around it.
    function beatAt(bar, tick) {
        var beats = bar.beats || [];
        if (!beats.length) return { k: -1, x: bar.x0 + (bar.x1 - bar.x0) * tick / (bar.ticks || 1) };
        var k = 0;
        while (k < beats.length - 1 && beats[k + 1].start <= tick) k++;
        var from = beats[k], nextStart = k + 1 < beats.length ? beats[k + 1].start : bar.ticks;
        var nextX = k + 1 < beats.length ? beats[k + 1].x : bar.x1;
        if (tick < from.start) return { k: -1, x: bar.x0 + (from.x - bar.x0) * tick / (from.start || 1) };
        var f = nextStart > from.start ? (tick - from.start) / (nextStart - from.start) : 0;
        return { k: k, x: from.x + (nextX - from.x) * f };
    }

    function xAtTick(bar, tick) { return beatAt(bar, tick).x; }

    /** The closest visible attack to a point on the staff. */
    function attackAtX(layout, x) {
        var closest = null, distance = Infinity;
        layout.forEach(function (bar, index) {
            bar.beats.forEach(function (beat) {
                if (!beat.playable) return;
                var delta = Math.abs(x - beat.x);
                if (delta < distance) {
                    closest = { bar: index, tick: beat.start };
                    distance = delta;
                }
            });
        });
        return closest;
    }

    /**
     * Suggests bars for every shot. Shots with the same role play the same bars; a new role takes the next
     * bars of the file, as many as best fill the shot's length. Practice-only shots (no role) stay empty.
     * segments: [{ start, end, role }], bars: [{ ms }]. Returns [[from, to] | null], 1-based.
     */
    function autoMap(segments, bars) {
        var next = 0, byRole = {};
        return segments.map(function (s) {
            if (!s.role) return null;
            if (byRole[s.role]) return byRole[s.role].slice();
            if (next >= bars.length) return null;
            var want = Math.max(0, s.end - s.start) * 1000, sum = 0, best = next, bestErr = Infinity;
            for (var k = next; k < bars.length; k++) {
                sum += bars[k].ms;
                var err = Math.abs(sum - want);
                if (err < bestErr) { bestErr = err; best = k; }
                if (sum > want) break;
            }
            byRole[s.role] = [next + 1, best + 1];
            next = best + 1;
            return byRole[s.role].slice();
        });
    }

    /** "1-2", "3", "1–2" → [from, to]; empty or invalid → null. */
    function parseBars(text) {
        var m = String(text || '').trim().match(/^(\d+)\s*(?:[-–—]\s*(\d+))?$/);
        if (!m) return null;
        var from = Number(m[1]), to = m[2] ? Number(m[2]) : from;
        return from >= 1 && to >= from ? [from, to] : null;
    }

    function formatBars(range) {
        return Array.isArray(range) && range.length ? (range[0] === range[1] || range[1] == null ? String(range[0]) : range[0] + '–' + range[1]) : '';
    }

    /** Bar list of a loaded score for the admin: length and time signature of every bar. */
    function summarize(score) {
        return barDurations(score.masterBars, score.tempo).map(function (d, i) {
            var mb = score.masterBars[i];
            return { ms: d.ms, ticks: d.ticks, ts: mb.timeSignatureNumerator + '/' + mb.timeSignatureDenominator };
        });
    }

    /** Reads a tab without drawing it: { tex } or { bytes } or { file } (site path). */
    function readScore(source) {
        return loadLib().then(function (at) {
            if (source.tex) return at.importer.ScoreLoader.loadAlphaTex(source.tex);
            var bytes = source.bytes ? Promise.resolve(source.bytes) : fetch(BASE + source.file).then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.arrayBuffer();
            });
            return bytes.then(function (b) { return at.importer.ScoreLoader.loadScoreFromBytes(new Uint8Array(b)); });
        });
    }

    /** Bars of a shot: its own tabBars, clamped to the file. */
    function barsOf(segment, barCount) {
        var r = segment && segment.tabBars;
        if (!Array.isArray(r) || r.length < 1) return null;
        var from = Math.max(1, Math.min(barCount, Math.round(Number(r[0]) || 1)));
        var to = Math.max(from, Math.min(barCount, Math.round(Number(r[1] != null ? r[1] : r[0]) || from)));
        return { from: from, to: to };
    }

    // ---- Shots synced to the sound (segment.tabSync, written by js/tab-sync.js in the admin) ----

    /** Monotone conversion between video seconds and ticks for a synced shot. */
    function syncTimeline(anchors, from, layout, segStart, segEnd) {
        if (!anchors || !anchors.length || !layout.length) return null;
        var startOf = [], total = 0;
        layout.forEach(function (bar) { startOf.push(total); total += bar.ticks; });
        var points = [];
        anchors.forEach(function (anchor) {
            var bar = anchor[0] - from, last = points[points.length - 1];
            if (bar < 0 || bar >= layout.length) return;
            var tick = startOf[bar] + anchor[1];
            if (last && (anchor[2] <= last[0] || tick < last[1])) return;
            points.push([anchor[2], tick]);
        });
        if (!points.length || points[0][0] > segStart) points.unshift([segStart, 0]);
        if (segEnd > points[points.length - 1][0]) points.push([segEnd, total]);

        function interpolate(value, axis) {
            var other = 1 - axis, i = 0;
            if (value <= points[0][axis]) return points[0][other];
            while (i < points.length - 1 && points[i + 1][axis] < value) i++;
            var left = points[i], right = points[i + 1];
            if (!right) return left[other];
            var span = right[axis] - left[axis];
            return span ? left[other] + (right[other] - left[other]) * (value - left[axis]) / span : left[other];
        }

        return {
            timeAt: function (tick) { return interpolate(tick, 1); },
            positionAt: function (time) {
                var at = Math.min(total, Math.max(0, interpolate(time, 0))), bar = 0;
                while (bar < layout.length - 1 && at >= startOf[bar + 1]) bar++;
                return { bar: bar, tick: at - startOf[bar] };
            },
            startOf: startOf
        };
    }

    /** Where the music is at video time t for a shot synced to the sound. */
    function positionAt(anchors, from, layout, segStart, segEnd, t) {
        var timeline = syncTimeline(anchors, from, layout, segStart, segEnd);
        return timeline && timeline.positionAt(t);
    }

    /** Video time of a bar/tick in a synced part (inverse of positionAt between anchors), or null. */
    function timeOf(anchors, bar, tick) {
        if (!anchors || !anchors.length) return null;
        var key = function (a) { return a[0] * 1e6 + a[1]; }, want = bar * 1e6 + tick;
        for (var i = 0; i < anchors.length; i++) {
            if (key(anchors[i]) === want) return anchors[i][2];
            if (key(anchors[i]) > want) {
                if (!i) return anchors[0][2];
                var a = anchors[i - 1], b = anchors[i];
                // Same bar: ticks are proportional; across bars use the order only.
                var f = a[0] === b[0] ? (tick - a[1]) / ((b[1] - a[1]) || 1) : 0.5;
                return Math.round((a[2] + (b[2] - a[2]) * f) * 100) / 100;
            }
        }
        return anchors[anchors.length - 1][2];
    }

    var EARLY = QUARTER / 8; // a note heard a little before the part's first anchor still belongs to it

    /**
     * Whether the beat at bar/tick sounds in the part synced with these anchors. Parts are cut by phrase, so
     * the first and last bar of a part are often shared with its neighbours; their notes are not this part's.
     */
    function playedIn(anchors, bar, tick) {
        if (!anchors || !anchors.length) return true;
        var lo = anchors[0], hi = anchors[anchors.length - 1];
        if (bar < lo[0] || bar > hi[0]) return false;
        if (bar === lo[0] && tick < lo[1] - EARLY) return false;
        return !(bar === hi[0] && tick >= hi[1]);
    }

    /** A shot's sync anchors when they still fit its bars and its place in the video, otherwise null. */
    function syncOf(segment) {
        var a = segment && segment.tabSync, r = segment && segment.tabBars;
        if (!Array.isArray(a) || !a.length || !Array.isArray(r)) return null;
        var from = r[0], to = r[1] != null ? r[1] : r[0];
        var ok = a.every(function (x) {
            return Array.isArray(x) && x[0] >= from && x[0] <= to && x[2] >= segment.start - 0.3 && x[2] <= segment.end + 0.3;
        });
        return ok ? a : null;
    }

    // ---- Browser part ----

    var libPromise = null;
    /** Starts fetching alphaTab and its music font ahead of time (call when a riff with a tab opens). */
    function preload() {
        try {
            var font = document.createElement('link');
            font.rel = 'preload'; font.as = 'font'; font.type = 'font/woff2'; font.crossOrigin = 'anonymous';
            font.href = FONTS + 'Bravura.woff2';
            document.head.appendChild(font);
        } catch (e) {}
        return loadLib().catch(function () {});
    }
    function loadLib() {
        if (global.alphaTab && global.alphaTab.AlphaTabApi) return Promise.resolve(global.alphaTab);
        if (libPromise) return libPromise;
        libPromise = new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = LIB;
            // The riff's videos download in the background at the same time; the tab is small and goes first.
            s.setAttribute('fetchpriority', 'high');
            s.onload = function () { global.alphaTab ? resolve(global.alphaTab) : reject(new Error('alphaTab missing')); };
            s.onerror = function () { libPromise = null; reject(new Error('alphaTab failed to load')); };
            document.head.appendChild(s);
        });
        return libPromise;
    }

    function hasTab(riff) {
        return !!(riff && riff.tab && (riff.tab.file || riff.tab.tex) &&
            (riff.segments || []).some(function (s) { return Array.isArray(s.tabBars); }));
    }

    /**
     * Creates the live strip inside host. Returns a controller:
     *   showSegment(index) - render that shot's bars (false when the shot has no bars)
     *   update(time)       - move the cursor to video time
     */
    function create(host, riff, visuals) {
        var api = null, score = null, durations = [], current = -1, layout = [], ready = null, shift = 0, lastTime = -1;
        var timeline = null;
        var canvas = document.createElement('div');
        canvas.className = 'tab-live-score';
        var cursor = document.createElement('div');
        cursor.className = 'tab-live-cursor';
        // Shown until the first bars are drawn, so a slow phone connection does not look like an empty black strip.
        var loading = document.createElement('div');
        loading.className = 'tab-live-loading';
        loading.textContent = 'Loading tab…';
        host.appendChild(canvas);
        host.appendChild(cursor);
        host.appendChild(loading);
        var staffHit = visuals && document.createElement('div');
        if (staffHit) {
            staffHit.className = 'tab-live-hit';
            staffHit.setAttribute('role', 'group');
            staffHit.setAttribute('aria-label', 'Tab notes. Use the left and right arrows to seek.');
            staffHit.tabIndex = 0;
            staffHit.hidden = true;
            host.appendChild(staffHit);
            staffHit.addEventListener('click', function (event) {
                if (!timeline) return;
                // The canvas may still be sliding. Read its drawn position, not the next scroll target.
                var x = event.clientX - canvas.getBoundingClientRect().left;
                if (!layout.length || x < layout[0].x0 || x > layout[layout.length - 1].x1) return;
                var attack = attackAtX(layout, x);
                if (attack) visuals.seek(current, timeline.timeAt(timeline.startOf[attack.bar] + attack.tick));
            });
            staffHit.addEventListener('keydown', function (event) {
                if (!timeline || (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight')) return;
                event.preventDefault();
                event.stopPropagation();
                var position = timeline.positionAt(visuals.time());
                var tick = timeline.startOf[position.bar] + position.tick;
                var attacks = layout.flatMap(function (bar, index) {
                    return bar.beats.filter(function (beat) { return beat.playable; }).map(function (beat) {
                        return timeline.startOf[index] + beat.start;
                    });
                });
                var next = event.key === 'ArrowRight'
                    ? attacks.find(function (at) { return at > tick + 1; })
                    : attacks.reverse().find(function (at) { return at < tick - 1; });
                if (next != null) visuals.seek(current, timeline.timeAt(next));
            });
        }

        ready = loadLib().then(function (at) {
            var track = Number(riff.tab.track) || 0;
            api = new at.AlphaTabApi(canvas, {
                core: { fontDirectory: FONTS, useWorkers: false, engine: 'svg', enableLazyLoading: false, tracks: [track] },
                display: {
                    layoutMode: at.LayoutMode.Horizontal,
                    staveProfile: at.StaveProfile.TabMixed, // tab only, without time signatures and rests
                    scale: parseFloat(getComputedStyle(host).getPropertyValue('--tab-live-scale')) || DEFAULT_SCALE,
                    padding: [8, 4, 8, 4],
                    firstSystemPaddingTop: 0,
                    systemPaddingTop: 0,
                    startBar: 1,
                    barCount: 1,
                    resources: {
                        mainGlyphColor: '#F4F4F6',
                        secondaryGlyphColor: 'rgba(244,244,246,0.55)',
                        staffLineColor: 'rgba(244,244,246,0.32)',
                        barSeparatorColor: 'rgba(244,244,246,0.45)',
                        barNumberColor: 'rgba(244,244,246,0.45)',
                        scoreInfoColor: '#F4F4F6'
                    }
                },
                notation: { elements: { effectTempo: false, effectDynamics: false, scoreTitle: false, scoreSubTitle: false, scoreArtist: false } },
                player: { playerMode: at.PlayerMode.Disabled }
            });
            return new Promise(function (resolve, reject) {
                api.scoreLoaded.on(function (s) {
                    score = s;
                    durations = barDurations(s.masterBars, s.tempo);
                    resolve();
                });
                api.error.on(function (e) { reject(e); });
                // alphaTab keeps the drawing of the previous render in the strip; a new one replaces it.
                api.renderStarted.on(function () {
                    var surface = canvas.querySelector('.at-surface');
                    if (surface) while (surface.firstChild) surface.removeChild(surface.firstChild);
                });
                api.renderFinished.on(rendered);
                if (riff.tab.tex) api.tex(riff.tab.tex, [track]);
                else api.load(BASE + riff.tab.file, [track]);
            });
        });

        // One render at a time: a render asked for while another is drawing (a part switch, the fit to width)
        // waits for it, otherwise alphaTab leaves both drawings on top of each other.
        var drawing = false, again = false;
        function render() {
            if (drawing) { again = true; return; }
            drawing = true;
            api.render();
        }
        function rendered() {
            drawing = false;
            if (again) { again = false; render(); return; }
            measure();
        }

        function trackStaff() {
            var t = score && score.tracks[Number(riff.tab.track) || 0];
            return t && t.staves[0];
        }

        function measure() {
            var range = barsOf(riff.segments[current], durations.length);
            var staff = trackStaff(), lookup = api && api.renderer && api.renderer.boundsLookup;
            layout = [];
            if (!range || !staff || !lookup) return;
            for (var n = range.from; n <= range.to; n++) {
                var bar = staff.bars[n - 1];
                var mbb = lookup.findMasterBarByIndex(n - 1);
                if (!bar || !mbb) continue;
                var beats = [];
                bar.voices.forEach(function (voice) {
                    voice.beats.forEach(function (beat) {
                        var bounds = lookup.findBeat(beat);
                        if (!bounds) return;
                        var existing = beats.find(function (item) { return item.start === beat.playbackStart; });
                        if (existing) existing.playable = existing.playable || beat.notes.length > 0;
                        else beats.push({ start: beat.playbackStart, x: bounds.onNotesX || bounds.visualBounds.x, playable: beat.notes.length > 0 });
                    });
                });
                beats.sort(function (a, b) { return a.start - b.start; });
                layout.push({
                    ticks: durations[n - 1].ticks, ms: durations[n - 1].ms, beats: beats,
                    x0: mbb.realBounds.x, x1: mbb.realBounds.x + mbb.realBounds.w
                });
            }
            var seg = riff.segments[current];
            timeline = syncTimeline(syncOf(seg), range.from, layout, seg.start, seg.end);
            if (visuals) visuals.part(current, staff, range, layout, timeline);
            host.classList.toggle('is-ready', layout.length > 0);
            fitCursor(lookup.findMasterBarByIndex(range.from - 1));
            fitWidth();
        }

        // The cursor covers the six tab lines and a little more (not the bends and bar numbers above them); the margin
        // follows the line spacing, so it scales with the tab. Its width stays as in the CSS.
        function fitCursor(mbb) {
            var lines = mbb && mbb.bars && mbb.bars[0] && mbb.bars[0].visualBounds;
            var surface = canvas.querySelector('.at-surface');
            if (!lines || !lines.h || !surface) return;
            var gap = lines.h / 5; // six strings, five gaps
            var top = surface.getBoundingClientRect().top - host.getBoundingClientRect().top + lines.y;
            var pad = Math.round(gap * 0.45);
            cursor.style.top = Math.round(top - pad) + 'px';
            cursor.style.height = Math.round(lines.h + 2 * pad) + 'px';
            cursor.style.bottom = 'auto';
            if (staffHit) {
                staffHit.hidden = !timeline;
                staffHit.style.top = cursor.style.top;
                staffHit.style.height = cursor.style.height;
            }
        }

        // One fixed size for every riff, so fret numbers look the same in Black Dog, Paranoid, Iron Man and any
        // future riff: the scale comes from the CSS (--tab-live-scale, smaller on phones), never from the notes.
        // Sparse bars (a whole note with a bend) used to blow the tab up to 1.6x; bends above the tab only make the
        // strip a little taller, they do not change the size of the numbers. Read again on every draw, so a phone
        // turned sideways picks up the other size.
        function fitWidth() {
            if (!layout.length) return;
            var s = api.settings.display.scale;
            var target = parseFloat(getComputedStyle(host).getPropertyValue('--tab-live-scale')) || DEFAULT_SCALE;
            if (Math.abs(target - s) < 0.01) return;
            api.settings.display.scale = target;
            api.updateSettings();
            render();
        }

        function showSegment(index) {
            return ready.then(function () {
                var range = barsOf(riff.segments[index], durations.length);
                if (!range) {
                    if (staffHit) staffHit.hidden = true;
                    current = index; layout = []; timeline = null;
                    if (visuals) visuals.clear();
                    host.classList.remove('is-ready');
                    return false;
                }
                if (index === current && layout.length) return true;
                if (staffHit) staffHit.hidden = true;
                current = index;
                layout = []; timeline = null;
                if (visuals) visuals.clear();
                shift = 0; lastTime = -1; canvas.style.transform = '';
                hideNeighbours(riff.segments[index], range);
                api.settings.display.startBar = range.from;
                api.settings.display.barCount = range.to - range.from + 1;
                api.updateSettings();
                render();
                return true;
            });
        }

        // Notes of the shared first and last bars that belong to the next or previous part are taken out for
        // this part's drawing (an empty beat is drawn as nothing) and put back before the next part is drawn.
        var hidden = [];
        function hideNeighbours(segment, range) {
            hidden.forEach(function (h) { h.beat.notes = h.notes; });
            hidden = [];
            var staff = trackStaff(), sync = syncOf(segment);
            if (!staff || !sync) return;
            for (var n = range.from; n <= range.to; n++) {
                var bar = staff.bars[n - 1];
                if (!bar) continue;
                bar.voices.forEach(function (voice) {
                    voice.beats.forEach(function (beat) {
                        if (!beat.notes.length || playedIn(sync, n, beat.playbackStart)) return;
                        hidden.push({ beat: beat, notes: beat.notes });
                        beat.notes = [];
                    });
                });
            }
        }

        function update(time, seeking) {
            var seg = riff.segments[current];
            if (!seg || !layout.length) return;
            // The two cameras are kept in step by small seeks; a step back of a few frames is not a move back.
            if (!seeking && lastTime >= 0 && time < lastTime && lastTime - time < 0.25) time = lastTime;
            lastTime = time;
            var p = timeline && timeline.positionAt(time);
            var at = p ? { x: xAtTick(layout[p.bar], p.tick) } : cursorAt(layout, seg.start, seg.end, time);
            if (!at) return;
            // Bars wider than the strip turn like pages: the view stays put while the cursor crosses it and
            // moves on once the cursor nears the right edge (or jumps back when the part loops).
            var width = host.clientWidth, overflow = layout[layout.length - 1].x1 + 8 - width;
            var next = shift;
            if (overflow <= 16) next = 0;
            else if (at.x - shift > width * 0.8 || at.x < shift + width * 0.05) next = Math.max(0, Math.min(overflow, at.x - width * 0.2));
            if (next !== shift) {
                shift = next;
                canvas.style.transform = shift ? 'translateX(' + (-shift).toFixed(0) + 'px)' : '';
            }
            if (staffHit && p) {
                var exposed = Math.max(0, Math.min(width, Math.round(layout[layout.length - 1].x1 - shift)));
                if (staffHit.style.width !== exposed + 'px') staffHit.style.width = exposed + 'px';
            }
            if (visuals && p) visuals.frame(time, timeline.startOf[p.bar] + p.tick, shift);
            cursor.style.transform = 'translateX(' + Math.round(at.x - shift) + 'px)'; // whole pixels: even edges
        }

        function destroy() {
            if (api) api.destroy();
            host.innerHTML = '';
        }

        return { ready: ready, showSegment: showSegment, update: update, resetClock: function () { lastTime = -1; }, destroy: destroy };
    }

    global.TabLive = {
        barDurations: barDurations, cursorAt: cursorAt, barsOf: barsOf, autoMap: autoMap, parseBars: parseBars, formatBars: formatBars,
        hasTab: hasTab, create: create, preload: preload, readScore: readScore, summarize: summarize,
        positionAt: positionAt, timeOf: timeOf, syncOf: syncOf, playedIn: playedIn, xAtTick: xAtTick, attackAtX: attackAtX
    };
})(typeof window !== 'undefined' ? window : this);
