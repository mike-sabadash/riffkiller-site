/* The tab cursor, the fretboard and the technique markers follow the same shot clock. */
(function (global) {
    'use strict';

    const PITCHES = ['C', 'C♯', 'D', 'D♯', 'E', 'F', 'F♯', 'G', 'G♯', 'A', 'A♯', 'B'];
    const FRET_COUNT = 8;
    const TECHNIQUE_STYLES = {
        slide: 'slide', hammer: 'legato', pull: 'legato', legato: 'legato',
        bend: 'bend', qbend: 'bend', release: 'bend', prebend: 'bend', unison: 'bend',
        palm: 'palm', mute: 'palm', dead: 'palm'
    };

    function element(tag, className, text) {
        const node = document.createElement(tag);
        node.className = className;
        if (text) node.textContent = text;
        if (tag === 'button') node.type = 'button';
        return node;
    }

    function upperBound(events, tick) {
        let low = 0, high = events.length;
        while (low < high) {
            const mid = (low + high) >>> 1;
            if (events[mid].tick <= tick) low = mid + 1;
            else high = mid;
        }
        return low;
    }

    function readNotes(staff, range, timeline, stringCount) {
        const voices = [], attacks = new Map();
        for (let bar = range.from; bar <= range.to; bar++) {
            const offset = timeline.startOf[bar - range.from];
            const musicBar = staff.bars[bar - 1];
            if (!musicBar || offset === undefined) continue;
            musicBar.voices.forEach((voice, index) => {
                if (!voices[index]) voices[index] = [];
                voice.beats.forEach(beat => {
                    const tick = offset + beat.playbackStart;
                    const notes = beat.notes
                        .filter(note => note.string > 0 && note.string <= stringCount && note.fret >= 0)
                        .map(note => ({
                            string: note.string, fret: note.fret, muted: note.isDead, tick, duration: beat.playbackDuration,
                            slide: note.slideTarget?.fret, bend: note.bendPoints
                        }));
                    voices[index].push({ tick, end: tick + beat.playbackDuration, notes });
                    if (notes.length) attacks.set(tick, (attacks.get(tick) || []).concat(notes));
                });
            });
        }
        voices.forEach(voice => voice.sort((a, b) => a.tick - b.tick));
        return {
            voices,
            attacks: Array.from(attacks, ([tick, notes]) => ({ tick, notes })).sort((a, b) => a.tick - b.tick)
        };
    }

    function notesAt(music, tick) {
        // A media seek can report the exact attack as a fraction of a tick early.
        tick += 1e-6;
        const current = music.voices.flatMap(voice => {
            const beat = voice[upperBound(voice, tick) - 1];
            return beat && tick < beat.end ? beat.notes : [];
        });
        const next = music.attacks[upperBound(music.attacks, tick)];
        return { current, next: next ? next.notes : [] };
    }

    function fretStart(current, next, previous) {
        const sounding = current.concat(next).map(note => note.fret).filter(fret => fret > 0);
        if (!sounding.length) return previous || 1;
        const low = Math.min(...sounding), high = Math.max(...sounding);
        const first = current.find(note => note.fret > 0);
        const focus = high - low < FRET_COUNT ? low : (first ? first.fret : low);
        if (previous && low >= previous && high < previous + FRET_COUNT) return previous;
        return Math.max(1, focus - 1);
    }

    function create(host, overlay, riff, actions) {
        const toggle = element('button', 'practice-score-toggle', 'Fretboard');
        toggle.setAttribute('aria-controls', 'practiceFretboard');
        document.getElementById('practiceHelp').before(toggle);

        const rail = element('div', 'practice-score-markers');
        host.append(rail);

        const board = element('div', 'practice-fretboard');
        board.id = 'practiceFretboard';
        const neck = element('div', 'practice-fretboard-neck');
        const canvas = element('canvas', 'practice-fretboard-strings');
        canvas.setAttribute('aria-hidden', 'true');
        const grid = element('div', 'practice-fretboard-grid');
        neck.append(canvas, grid);
        board.append(neck);

        const detail = element('div', 'practice-score-detail');
        const choices = element('div', 'practice-score-choices');
        const hint = element('p', 'practice-score-hint');
        const loop = element('button', 'practice-score-loop', 'Loop technique');
        detail.append(choices, hint, loop);
        overlay.append(board, detail);

        const ctx = canvas.getContext('2d');
        const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
        const widths = [.54, ...Array.from({ length: FRET_COUNT }, (_, i) => 2 ** (-i / 12))];
        const totalWidth = widths.reduce((a, b) => a + b, 0);
        const fretEdges = widths.map((_, i) => widths.slice(0, i + 1).reduce((a, b) => a + b, 0) / totalWidth);
        grid.style.setProperty('--neck-frets', widths.map(width => width + 'fr').join(' '));
        let expanded = false, scoreVisible = true, lastDraw = '';

        let model, selected, pins = [], activePin, chosenPin, previousKey = '', firstFret = 0, lastShift = 0, lastRailWidth = 0;
        let cells = new Map(), marked = new Map();
        const atoms = global.RiffDNA ? global.RiffDNA.atomsForRiff(riff) : [];
        const techniquesByPart = riff.segments.map((seg, index) => atoms.filter(atom => atom.segment?.index === index));

        function showBoard() {
            const show = !!model && expanded && scoreVisible;
            board.hidden = !show;
            toggle.hidden = !model || !scoreVisible;
            toggle.textContent = expanded ? 'Tablature' : 'Fretboard';
            toggle.setAttribute('aria-expanded', String(show));
            overlay.classList.toggle('is-fretboard', show);
        }
        toggle.onclick = () => { expanded = !expanded; showBoard(); };
        function setVisible(visible) {
            scoreVisible = visible;
            showBoard();
        }
        loop.onclick = () => {
            if (selected) actions.loop(model.index, selected);
            updateLoop();
        };

        function updateLoop() {
            const pressed = String(!!(selected && actions.looping(model.index, selected)));
            if (loop.getAttribute('aria-pressed') !== pressed) loop.setAttribute('aria-pressed', pressed);
            loop.disabled = !actions.ready() || !selected || selected.end - selected.start < 0.3;
        }

        function select(group, atom, seek) {
            const pin = pins.find(pin => pin.group === group);
            if (chosenPin !== pin) {
                chosenPin?.button.classList.remove('is-chosen');
                chosenPin = pin;
                pin.button.classList.add('is-chosen');
                choices.replaceChildren(...group.items.map(item => {
                    const button = element('button', 'practice-score-chip', item.name);
                    button.onclick = () => select(group, item, true);
                    return button;
                }));
            }
            selected = atom;
            detail.hidden = false;
            group.items.forEach((item, index) => choices.children[index].setAttribute('aria-pressed', String(item === atom)));
            hint.textContent = atom.tip || atom.label || atom.hint;
            hint.hidden = !hint.textContent;
            if (seek) actions.seek(model.index, atom.time);
            updateLoop();
        }

        function markers(index, layout, timeline) {
            const segment = riff.segments[index];
            const groups = [];
            techniquesByPart[index].forEach((atom, i, list) => {
                const time = Math.max(segment.start, Math.min(atom.time, segment.end));
                const next = list.slice(i + 1).find(item => item.time >= time + 0.55);
                const start = Math.max(segment.start, Math.min(time - 0.12, segment.end - 0.4));
                const end = Math.min(segment.end, next?.time ?? time + 1.15, start + 1.4);
                const p = timeline.positionAt(time);
                const x = TabLive.xAtTick(layout[p.bar], p.tick);
                const item = { ...atom, time, start, end };
                const last = groups[groups.length - 1];
                if (last && x - last.x < 32) last.items.push(item);
                else groups.push({ x, items: [item] });
            });
            pins = groups.map(group => {
                const button = element('button', 'practice-score-pin', group.items[0].short || '•');
                button.style.left = group.x + 'px';
                button.setAttribute('translate', 'no');
                button.setAttribute('aria-label', group.items.map(item => item.name).join(', '));
                button.title = button.getAttribute('aria-label');
                button.dataset.graphic = TECHNIQUE_STYLES[group.items[0].key] || 'mark';
                if (group.items.length > 1) button.append(element('sup', 'practice-score-pin-count', '+' + (group.items.length - 1)));
                button.onclick = () => select(group, group.items[0], true);
                return { button, group };
            });
            rail.replaceChildren(...pins.map(pin => pin.button));
            host.classList.toggle('has-techniques', !!pins.length);
            if (pins.length) select(pins[0].group, pins[0].group.items[0], false);
        }

        function buildGrid(start) {
            firstFret = start;
            cells = new Map();
            marked = new Map();
            const frets = [0, ...Array.from({ length: FRET_COUNT }, (_, i) => i + start)];
            const fragment = document.createDocumentFragment();
            fragment.append(element('span', 'practice-fretboard-corner'));
            frets.forEach(fret => {
                const label = element('span', 'practice-fretboard-number', String(fret));
                label.dataset.inlay = String([3, 5, 7, 9, 12].includes(fret % 12 || 12) && fret !== 0);
                fragment.append(label);
            });
            model.tuning.forEach((pitch, row) => {
                const string = model.tuning.length - row;
                const name = PITCHES[((pitch % 12) + 12) % 12];
                fragment.append(element('span', 'practice-fretboard-string', name));
                frets.forEach(fret => {
                    const cell = element('div', 'practice-fretboard-cell');
                    cells.set(string + ':' + fret, { cell, name });
                    fragment.append(cell);
                });
            });
            grid.replaceChildren(fragment);
        }

        function drawGrid(current, next) {
            const start = fretStart(current, next, firstFret);
            const key = [start, ...current.map(note => 'c' + note.tick + '/' + note.string + '/' + note.fret),
                ...next.map(note => 'n' + note.tick + '/' + note.string + '/' + note.fret)].join('|');
            if (key === previousKey) return;
            previousKey = key;
            if (start !== firstFret) buildGrid(start);

            const visible = new Map();
            next.forEach(note => visible.set(note.string + ':' + note.fret, { note, playing: false }));
            current.forEach(note => visible.set(note.string + ':' + note.fret, { note, playing: true }));
            marked.forEach((dot, position) => {
                if (!visible.has(position)) { dot.remove(); marked.delete(position); }
            });
            visible.forEach(({ note, playing }, position) => {
                const target = cells.get(position);
                if (!target) return;
                let dot = marked.get(position);
                if (!dot) {
                    dot = element('button', 'practice-fretboard-note');
                    dot.dataset.string = note.string;
                    dot.dataset.fret = note.fret;
                    dot.setAttribute('aria-label', target.name + ' · ' + note.fret);
                    marked.set(position, dot);
                    target.cell.append(dot);
                }
                dot.classList.toggle('is-sounding', playing);
                dot.classList.toggle('is-next', !playing);
                dot.textContent = note.muted ? '×' : String(note.fret);
                dot.onclick = () => actions.seek(model.index, model.timeline.timeAt(note.tick));
            });
        }

        function clear() {
            model = selected = chosenPin = activePin = null;
            pins = [];
            previousKey = '';
            firstFret = lastShift = lastRailWidth = 0;
            rail.style.transform = '';
            rail.replaceChildren();
            host.classList.remove('has-techniques');
            overlay.classList.remove('has-practice-score');
            toggle.hidden = board.hidden = detail.hidden = true;
            overlay.classList.remove('is-fretboard');
            lastDraw = '';
        }

        function part(index, staff, range, layout, timeline) {
            const tuning = staff.stringTuning?.tunings || staff.tuning;
            if (!timeline || !tuning?.length) { clear(); return; }
            const restore = model?.index === index ? selected?.index : null;
            clear();
            model = { index, tuning, timeline, music: readNotes(staff, range, timeline, tuning.length) };
            overlay.classList.add('has-practice-score');
            showBoard();
            markers(index, layout, timeline);
            if (restore != null) focus(restore, false);
        }

        function focus(atomIndex, seek) {
            const pin = pins.find(pin => pin.group.items.some(atom => atom.index === atomIndex));
            if (!pin) return false;
            select(pin.group, pin.group.items.find(atom => atom.index === atomIndex), seek);
            return true;
        }

        function bendAt(points, progress) {
            if (!points?.length) return 0;
            const offset = progress * 60;
            const i = points.findIndex(point => point.offset >= offset);
            if (i <= 0) return points[i === 0 ? 0 : points.length - 1].value;
            const from = points[i - 1], to = points[i];
            const blend = (offset - from.offset) / Math.max(1, to.offset - from.offset);
            return from.value + (to.value - from.value) * blend;
        }

        function drawStrings(notes, time, tick, playing) {
            if (!ctx) return;
            const width = canvas.clientWidth, height = canvas.clientHeight;
            if (!width || !height) return;
            const ratio = Math.min(2, window.devicePixelRatio || 1);
            const moving = playing && !reducedMotion.matches;
            const signature = [width, height, ratio, firstFret, ...notes.map(note => note.tick + ':' + note.string + ':' + note.fret)].join('|');
            const totalStrings = model.tuning.length;
            const ages = notes.map(note => Math.max(0, time - model.timeline.timeAt(note.tick)));
            const ringing = moving && ages.some(age => age < .30);
            const gesturing = !reducedMotion.matches && notes.some(note => note.bend?.length || note.slide != null);
            const frameKey = gesturing ? signature + ':' + tick : signature;
            if (!ringing && frameKey === lastDraw) return;
            lastDraw = ringing ? '' : frameKey;

            if (canvas.width !== Math.round(width * ratio) || canvas.height !== Math.round(height * ratio)) {
                canvas.width = Math.round(width * ratio);
                canvas.height = Math.round(height * ratio);
            }
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            ctx.clearRect(0, 0, width, height);

            const xAt = i => fretEdges[i] * width;
            const rowHeight = height / totalStrings;
            const endRail = xAt(0);
            ctx.fillStyle = 'rgba(0,0,0,.24)';
            ctx.fillRect(0, 0, endRail, height);

            // The nut and frets have a bevel, while the markers sit inside the wood.
            fretEdges.forEach((_, i) => {
                const x = xAt(i), fret = firstFret + i - 1;
                ctx.fillStyle = 'rgba(0,0,0,.54)';
                ctx.fillRect(x - 1, 0, i === 0 ? 5 : 4, height);
                ctx.fillStyle = i === 0 ? '#d2c7af' : '#9a9892';
                ctx.fillRect(x, 0, i === 0 ? 2 : 1, height);
                ctx.fillStyle = 'rgba(223,225,222,.32)';
                ctx.fillRect(x + 1, 0, 1, height);
                if (i === 0 || ![3, 5, 7, 9, 0].includes(fret % 12)) return;
                const ys = fret % 12 ? [height / 2] : [height * .29, height * .71];
                ys.forEach(y => {
                    ctx.beginPath();
                    ctx.fillStyle = 'rgba(193,175,145,.32)';
                    ctx.arc((x + xAt(i - 1)) / 2, y, i <= 3 ? 2.4 : 2.1, 0, Math.PI * 2);
                    ctx.fill();
                });
            });

            for (let row = 0; row < totalStrings; row++) {
                const y = rowHeight * (row + .5);
                const index = notes.findIndex(note => note.string === totalStrings - row);
                const note = notes[index];
                const age = ages[index] || 0;
                const fretX = fret => {
                    const column = fret - firstFret + 1;
                    if (fret === 0 || column < 1) return endRail;
                    if (column >= widths.length) return width;
                    return (xAt(column - 1) + xAt(column)) / 2;
                };
                const anchor = note ? fretX(note.fret) : endRail;
                const progress = note ? Math.min(1, Math.max(0, (tick - note.tick) / (note.duration || 1))) : 0;
                const dx = gesturing && note?.slide != null ? (fretX(note.slide) - anchor) * Math.max(0, (progress - .38) / .62) : 0;
                const dy = gesturing && note ? Math.min(rowHeight * .65, bendAt(note.bend, progress) * 2.5) * (row === 0 ? 1 : -1) : 0;
                const attack = anchor + dx, pitchY = y + dy;
                if (note) {
                    const dot = marked.get(note.string + ':' + note.fret);
                    dot?.style.setProperty('--neck-x', dx + 'px');
                    dot?.style.setProperty('--neck-y', dy + 'px');
                }
                const amplitude = ringing && note && !note.muted ? (2.6 + row * .25) * Math.exp(-age * 14) : 0;

                ctx.fillStyle = 'rgba(0,0,0,.44)';
                ctx.fillRect(0, y + 1, width, 1.6);
                ctx.beginPath();
                ctx.moveTo(0, y);
                ctx.quadraticCurveTo(attack * .56, y, attack, pitchY);
                for (let x = attack + 5; x < width; x += 5) {
                    const relative = (x - attack) / Math.max(1, width - attack);
                    const flex = Math.sin(relative * Math.PI) * Math.sin(age * (92 + row * 7) - relative * 6);
                    ctx.lineTo(x, y + dy * (1 - relative) + amplitude * flex);
                }
                ctx.lineTo(width, y);
                ctx.strokeStyle = note ? '#e5f9a2' : row < totalStrings / 2 ? '#a7b3bb' : '#bab0a0';
                ctx.lineWidth = .55 + row * .16 + (note ? .35 : 0);
                if (note) {
                    ctx.shadowColor = '#c4f15b';
                    ctx.shadowBlur = ringing ? 6 + amplitude * 2 : 4;
                }
                ctx.stroke();
                ctx.shadowBlur = 0;
            }
        }

        function frame(time, tick, shift, playing) {
            if (!model) return;
            const width = rail.clientWidth;
            if (shift !== lastShift || width !== lastRailWidth) {
                rail.style.transform = 'translateX(' + -shift + 'px)';
                pins.forEach(pin => { pin.button.tabIndex = pin.group.x >= shift && pin.group.x < shift + width ? 0 : -1; });
                lastShift = shift;
                lastRailWidth = width;
            }
            let sounding;
            for (const pin of pins) {
                if (pin.group.items.some(atom => time >= atom.time && time < atom.end)) sounding = pin;
            }
            if (sounding !== activePin) {
                if (activePin) activePin.button.classList.remove('is-sounding');
                if (sounding) sounding.button.classList.add('is-sounding');
                activePin = sounding;
            }
            if (expanded && scoreVisible) {
                const notes = notesAt(model.music, tick);
                drawGrid(notes.current, notes.next);
                drawStrings(notes.current, time, tick, playing);
            }
            if (selected) updateLoop();
        }

        clear();
        return { part, frame, clear, focus, setVisible, destroy() { toggle.remove(); rail.remove(); board.remove(); detail.remove(); } };
    }

    global.PracticeScore = { create, readNotes, notesAt, fretStart };
})(typeof window !== 'undefined' ? window : this);
