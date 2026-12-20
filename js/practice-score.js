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
        return music.voices.flatMap(voice => {
            const beat = voice[upperBound(voice, tick) - 1];
            return beat && tick < beat.end ? beat.notes : [];
        });
    }

    function positionKey(note) {
        return note.string + ':' + note.fret;
    }

    function fretStart(notes, previous) {
        const frets = notes.flatMap(note => [note.fret, note.slide]).filter(fret => fret > 0);
        if (!frets.length) return previous || 1;
        const low = Math.min(...frets), high = Math.max(...frets);
        const span = high - low;
        if (previous && low >= previous && high < previous + FRET_COUNT) return previous;
        if (span < FRET_COUNT) return Math.max(1, low - (span < FRET_COUNT - 1 ? 1 : 0));
        return Math.max(1, (notes.find(note => note.fret > 0)?.fret || low) - 1);
    }

    function fretboardPlan(music, previous) {
        const notes = music.attacks.flatMap(attack => attack.notes);
        const frets = notes.flatMap(note => [note.fret, note.slide]).filter(fret => fret > 0);
        const fixed = !frets.length || Math.max(...frets) - Math.min(...frets) < FRET_COUNT;
        const monophonic = music.attacks.every(attack => {
            const strings = new Set(notesAt(music, attack.tick).filter(note => !note.muted).map(note => note.string));
            return strings.size <= 1;
        });
        return {
            start: fretStart(fixed ? notes : music.attacks[0]?.notes || [], previous),
            fixed,
            // A melodic map shows positions actually played in the shot. Chord parts only show sounding notes.
            positions: monophonic && fixed ? new Set(notes.filter(note => !note.muted).map(positionKey)) : new Set(),
            notePositions: new Set(notes.map(positionKey))
        };
    }

    function create(host, overlay, riff, actions) {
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
        let view = null, lastDraw = '';

        let model, selected, pins = [], activePin, chosenPin, previousKey = '', firstFret = 0, gridStart = null, lastShift = 0, lastRailWidth = 0;
        let marked = new Map(), soundingNotes = new Map();
        const atoms = global.RiffDNA ? global.RiffDNA.atomsForRiff(riff) : [];
        const techniquesByPart = riff.segments.map((seg, index) => atoms.filter(atom => atom.segment?.index === index));

        function setView(nextView) {
            view = nextView;
            const showBoard = view === 'fretboard';
            board.hidden = !showBoard;
            overlay.classList.toggle('is-fretboard', showBoard);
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
            firstFret = gridStart = start;
            marked = new Map();
            soundingNotes = new Map();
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
                    const key = string + ':' + fret;
                    if (model.plan.positions.has(key)) {
                        const position = element('span', 'practice-fretboard-position');
                        position.setAttribute('aria-hidden', 'true');
                        cell.append(position);
                    }
                    if (model.plan.notePositions.has(key)) {
                        const dot = element('button', 'practice-fretboard-note', String(fret));
                        dot.dataset.string = string;
                        dot.dataset.fret = fret;
                        dot.setAttribute('aria-label', name + ' · ' + fret);
                        dot.disabled = true;
                        dot.setAttribute('aria-hidden', 'true');
                        dot.onclick = () => {
                            const note = soundingNotes.get(key);
                            if (note) actions.seek(model.index, model.timeline.timeAt(note.tick));
                        };
                        marked.set(key, dot);
                        cell.append(dot);
                    }
                    fragment.append(cell);
                });
            });
            grid.replaceChildren(fragment);
        }

        function drawGrid(current, playing) {
            const start = model.plan.fixed ? model.plan.start : fretStart(current, firstFret || model.plan.start);
            const key = [start, ...current.map(note => note.tick + '/' + positionKey(note) + '/' + note.muted)].join('|');
            if (key === previousKey) return;
            previousKey = key;
            if (start !== gridStart) buildGrid(start);

            const active = new Map(current.map(note => [positionKey(note), note]));
            soundingNotes.forEach((_, position) => {
                const dot = marked.get(position);
                if (!dot || active.has(position)) return;
                dot.classList.remove('is-sounding');
                dot.classList.toggle('is-releasing', playing);
                dot.disabled = true;
                dot.setAttribute('aria-hidden', 'true');
            });
            active.forEach((note, position) => {
                const dot = marked.get(position);
                if (!dot) return;
                if (soundingNotes.get(position)?.tick !== note.tick) {
                    dot.style.removeProperty('--neck-x');
                    dot.style.removeProperty('--neck-y');
                    if (playing && !reducedMotion.matches) {
                        dot.animate(
                            [{ boxShadow: '0 0 7px 2px rgba(187,156,245,.75)' }, { boxShadow: '0 0 3px 0 rgba(187,156,245,0)' }],
                            { duration: 150, easing: 'ease-out' }
                        );
                    }
                }
                dot.classList.remove('is-releasing');
                dot.classList.add('is-sounding');
                dot.disabled = false;
                dot.removeAttribute('aria-hidden');
                dot.textContent = note.muted ? '×' : String(note.fret);
            });
            soundingNotes = active;
        }

        function clear() {
            model = selected = chosenPin = activePin = null;
            pins = [];
            previousKey = '';
            gridStart = null;
            lastShift = lastRailWidth = 0;
            rail.style.transform = '';
            rail.replaceChildren();
            host.classList.remove('has-techniques');
            overlay.classList.toggle('has-practice-score', view === 'fretboard');
            detail.hidden = true;
            grid.replaceChildren();
            if (ctx) ctx.clearRect(0, 0, canvas.width, canvas.height);
            setView(view);
            lastDraw = '';
        }

        function part(index, staff, range, layout, timeline) {
            const tuning = staff.stringTuning?.tunings || staff.tuning;
            if (!timeline || !tuning?.length) { clear(); return; }
            const restore = model?.index === index ? selected?.index : null;
            clear();
            const music = readNotes(staff, range, timeline, tuning.length);
            model = { index, tuning, timeline, music, plan: fretboardPlan(music, firstFret) };
            overlay.classList.add('has-practice-score');
            setView(view);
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
                ctx.fillStyle = i === 0 ? '#a4a4b0' : '#777780';
                ctx.fillRect(x, 0, i === 0 ? 2 : 1, height);
                ctx.fillStyle = 'rgba(223,225,222,.32)';
                ctx.fillRect(x + 1, 0, 1, height);
                if (i === 0 || ![3, 5, 7, 9, 0].includes(fret % 12)) return;
                const ys = fret % 12 ? [height / 2] : [height * .29, height * .71];
                ys.forEach(y => {
                    ctx.beginPath();
                    ctx.fillStyle = 'rgba(181,181,198,.28)';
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
                ctx.strokeStyle = note ? '#dacaef' : row < totalStrings / 2 ? '#a4a4af' : '#8c8c96';
                ctx.lineWidth = .55 + row * .16 + (note ? .35 : 0);
                if (note) {
                    ctx.shadowColor = 'rgba(147,85,229,.5)';
                    ctx.shadowBlur = ringing ? 3 + amplitude : 0;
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
            if (view === 'fretboard') {
                const notes = notesAt(model.music, tick);
                drawGrid(notes, playing);
                drawStrings(notes, time, tick, playing);
            }
            if (selected) updateLoop();
        }

        clear();
        return { part, frame, clear, focus, setView, destroy() { rail.remove(); board.remove(); detail.remove(); } };
    }

    global.PracticeScore = { create, readNotes, notesAt, fretStart, fretboardPlan };
})(typeof window !== 'undefined' ? window : this);
