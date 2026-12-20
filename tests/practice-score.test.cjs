const assert = require('node:assert/strict');
const { test } = require('node:test');
const { PracticeScore } = require('../js/practice-score.js');

const beat = (playbackStart, playbackDuration, ...positions) => ({
    playbackStart, playbackDuration,
    notes: positions.map(([string, fret, isDead]) => ({ string, fret, isDead }))
});
const score = (...voices) => PracticeScore.readNotes({
    bars: [{ voices: voices.map(beats => ({ beats })) }]
}, { from: 1, to: 1 }, { startOf: [0] }, 6);
const pitches = notes => notes.map(note => [note.string, note.fret]);

test('the fretboard shows sounding notes across voices, rests and open strings', () => {
    const music = score([beat(0, 480, [6, 12], [5, 12]), beat(480, 480), beat(960, 960, [5, 14])],
        [beat(0, 960, [2, 0])]);
    assert.deepEqual(pitches(PracticeScore.notesAt(music, 0)), [[6, 12], [5, 12], [2, 0]]);
    assert.deepEqual(pitches(PracticeScore.notesAt(music, 480)), [[2, 0]]);
    assert.deepEqual(pitches(PracticeScore.notesAt(music, 960 - 1e-9)), [[5, 14]]);
    assert.deepEqual(PracticeScore.notesAt(music, 1920), []);
});

test('three chord shapes share a fixed window and have no melodic map', () => {
    const music = score([beat(0, 480, [6, 3], [5, 5], [4, 5]),
        beat(480, 480, [6, 5], [5, 7], [4, 7]), beat(960, 480, [5, 8], [4, 10], [3, 10])]);
    const plan = PracticeScore.fretboardPlan(music);
    assert.equal(plan.fixed, true);
    assert.equal(plan.start, 3);
    assert.equal(plan.positions.size, 0);
    assert.deepEqual(pitches(PracticeScore.notesAt(music, 479)), [[6, 3], [5, 5], [4, 5]]);
    assert.deepEqual(pitches(PracticeScore.notesAt(music, 480)), [[6, 5], [5, 7], [4, 7]]);
    assert.deepEqual(pitches(PracticeScore.notesAt(music, 960)), [[5, 8], [4, 10], [3, 10]]);
});

test('a melody has a stable map of actual pitched positions and excludes dead notes', () => {
    const music = score([beat(0, 480, [6, 0]), beat(480, 480, [5, 12]),
        beat(960, 480, [5, 14]), beat(1440, 480, [4, 13, true])]);
    const plan = PracticeScore.fretboardPlan(music, 10);
    assert.equal(plan.fixed, true);
    assert.equal(plan.start, 10);
    assert.deepEqual([...plan.positions], ['6:0', '5:12', '5:14']);
});

test('wide phrases move the window when the sounding note moves out of it', () => {
    const music = score([beat(0, 480, [6, 3]), beat(480, 480, [5, 16])]);
    const plan = PracticeScore.fretboardPlan(music);
    assert.equal(plan.fixed, false);
    assert.equal(plan.start, 2);
    assert.equal(plan.positions.size, 0);
    assert.equal(PracticeScore.fretStart(PracticeScore.notesAt(music, 479), plan.start), 2);
    assert.equal(PracticeScore.fretStart(PracticeScore.notesAt(music, 480), plan.start), 15);
});
