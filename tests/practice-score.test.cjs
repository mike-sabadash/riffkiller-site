const assert = require('node:assert/strict');
const { test } = require('node:test');
const { PracticeScore } = require('../js/practice-score.js');

test('the fretboard follows score voices, rests, chords and upcoming notes', () => {
    const beat = (playbackStart, playbackDuration, ...positions) => ({
        playbackStart, playbackDuration,
        notes: positions.map(([string, fret]) => ({ string, fret }))
    });
    const music = PracticeScore.readNotes({ bars: [
        { voices: [
            { beats: [beat(0, 480, [6, 12], [5, 12]), beat(480, 480), beat(960, 960, [5, 14])] },
            { beats: [beat(0, 960, [2, 0])] }
        ] },
        { voices: [{ beats: [beat(0, 960, [3, 5])] }] }
    ] }, { from: 1, to: 2 }, { startOf: [0, 1920] }, 6);

    const pitches = notes => notes.map(note => [note.string, note.fret]);
    const at = tick => {
        const { current, next } = PracticeScore.notesAt(music, tick);
        return [pitches(current), pitches(next)];
    };

    assert.deepEqual(at(0), [[[6, 12], [5, 12], [2, 0]], [[5, 14]]]);
    assert.deepEqual(at(480), [[[2, 0]], [[5, 14]]]);
    assert.deepEqual(at(960), [[[5, 14]], [[3, 5]]]);
    assert.deepEqual(at(1920), [[[3, 5]], []]);
    assert.deepEqual(at(1920 - 1e-9), [[[3, 5]], []]);
});

test('the visible frets stay in position while the phrase fits and ignore open strings', () => {
    const notes = (...frets) => frets.map(fret => ({ fret }));
    assert.equal(PracticeScore.fretStart(notes(0, 12), notes(14), 0), 11);
    assert.equal(PracticeScore.fretStart(notes(14), notes(15), 11), 11);
    assert.equal(PracticeScore.fretStart(notes(14), notes(3), 11), 13);
    assert.equal(PracticeScore.fretStart(notes(3), notes(5), 13), 2);
    assert.equal(PracticeScore.fretStart(notes(0), [], 11), 11);
});
