# Video Studio P0/P1 technical audit · 2026-12-14

## Status

This records the branch and asset audit and the inspection of Claude's Iron Man Patreon v2 reference. Production now starts when Mike assigns a new riff. Use the [Riff DNA Video Studio skill](../../.agents/skills/riff-dna-video-studio/SKILL.md). The reference recreation commands document what to try if explicitly requested.

## Source inventory

| Ref | Audited revision | Entry points and assets |
| --- | --- | --- |
| `reels` | `c839344328e0e956b675e75ecd3ad3cab80bf20b` | `tools/reels/{README.md,reels.py,strings.py,patreon.py,requirements.txt,series.json}`. Blues Licks 01 ASCII tab, timings and lick metadata. Two Paranoid phrase fixtures. |
| `claude/patreon-video` | `50128a53ebee19eb9d974035ac1d18d6429e5fdd` | `tools/patreon-video/{build.sh,rebuild-v2.sh,render-youtube.sh,youtube.sh,comp.html,comp.js,render.cjs,render2.cjs}`. Bundled Inter and separate PDF renderer. |
| `claude/promo-motion` | `c2df8581d0c7aa9affe3d393aa827ac3e17b9ea3` | `tools/promo` separates Playwright capture, HTML motion, FFmpeg assembly, teaser and voice workflows. The README documents the 15–26 FPS screen capture problem and direct footage substitution. |
| `share` | `47ac79a1b97df48af4e73348368789d70ff5dae6` | Left/right edits, both v2 MP4s, cover and tab PDF. Git log distinguishes prior mixes and the v2 loop counter. |

The stacked base is `docs/video-studio-context` at `17cd56e5befd9f46df025f6e78a3beaba3556fcd` ([PR #147](https://github.com/mike-sabadash/riffkiller-site/pull/147)). The base tree contains no tracked AGENTS.md. Keep its existing README, CLAUDE.md and shared context.

- GitHub and both supplied Notion pages were read with authenticated connectors. The Claude Docs copy was readable, including the project entry point, reels, Patreon and promo sections. [Video Studio](https://app.notion.com/p/436cd8b5343f81018831fb468cee5e12) · [Project memory](https://app.notion.com/p/3b2cd8b5343f81bc9a54d61196fd8bcb) · [Claude instructions](https://docs.google.com/document/d/1Twj_Hv7GZgCm9CMlnmNJ0_pAPajejTU6EJqS9Df0CZk/edit)
- Drive listed Iron Man sources, including the documented 4K `Iron man-for app.MOV`, and streamed a different take as an authenticated file reference. Exact transfer of the v2 build intermediates is pending. The inspected Iron Man output folders were empty while the outputs were present on GitHub. [Iron Man Drive folder](https://drive.google.com/drive/folders/1w5XBnxMq3v5rConQLETVAa9677dPodc2)
- Drive listed three Blues tab/card documents and only the experimental `bourbon slide.MOV` under sources. The finished folder was empty and the inspected share history did not identify a Blues export. Keep the 01 fixture paired only with matching footage. Search alternate approved archive/handoff locations before closing the asset search. [Blues Drive folder](https://drive.google.com/drive/folders/1aZIzsGhkF6ssUM1DpG87iIdr6luRxWKQ)

## Repeatable start

For Reels use an isolated Python environment and `python -m pip install -r tools/reels/requirements.txt`. The unpinned requirements include librosa, NumPy, Pillow, OpenCV headless, SciPy, fonttools and Brotli. FFmpeg and ffprobe must be on PATH. The engine converts repository WOFF2 assets with fonttools. Record interpreter, installed package versions, FFmpeg build, font hashes and OS before approving a lock. Existing flags for the approved variant are shown below.

```bash
python tools/reels/reels.py \
  --video "$MEDIA/blues-lick-01.mov" \
  --tab tools/reels/examples/blues-lick-01.tab.txt \
  --title "" --subtitle "" --open-strings slow --open-on 123 --no-chord-strings \
  --out "$OUT/blues-lick-01-auto.mp4"
```

Add `--still 2.5` for composition review. Repeat with a distinct output and `--timings tools/reels/examples/blues-lick-01.timings.json` only after verifying the source matches that fixture. Preserve the auto output and manual timing JSON independently.

For Iron Man, inspect `build.sh` for the legacy source splice and crop, and recover the recorded `riff.json` from the documented `riff-media/iron-man` lineage. Restore Playwright/Chromium, alphaTab, Inter, FFmpeg, Node and Python in a private workspace. Read `rebuild-v2.sh` before execution. It changes into `/home/claude/im/comp`, expects pre-existing `base4k.mov`, full PNG sequence, intro and packshot intermediates, and `fix/yt_audio.wav` and `fix/pat2_audio.wav`. The full-frame rendering line is commented out. Reconstruct the intermediates from `build.sh`, `render-youtube.sh`, and `youtube.sh` with verified inputs. Reuse the exact libx264 parameters and 30 FPS cadence for comparison. Record any path-only staging adaptation outside the original engine. Preserve variant-specific output and avoid passing the existing reference off as a new render.

## Iron Man Patreon reference QA

The local reference matched Git blob `657aefe015e1fd4f3efdf2009b9fef8e002272ec` byte for byte. The pinned YouTube reference is blob `e66a3531667df2fec2531400a080d552d938b68e`. Local YouTube copies had different hashes. Use the pinned export for comparison. [Patreon v2](https://github.com/mike-sabadash/riffkiller-site/blob/47ac79a1b97df48af4e73348368789d70ff5dae6/iron-man-patreon.mp4) · [YouTube v2](https://github.com/mike-sabadash/riffkiller-site/blob/47ac79a1b97df48af4e73348368789d70ff5dae6/iron-man-youtube-1440p.mp4)

- ffprobe found H.264 at 2560×1440, 30 FPS, 4717 frames and 157.233333 s. AAC stereo at 44.1 kHz has 157.232993 s duration, a difference of 0.34 ms. Duration agreement only confirms output lengths. Musical sync requires independent note and attack pairing.
- FFmpeg `ebur128=peak=true,volumedetect` measured −7.5 LUFS integrated, 5.4 LU range, +0.1 dBTP and 0.0 dBFS maximum sample volume. The true peak overshoot warrants inspection during reproduction. Audible clipping and splice continuity remain unverified.
- Contact sheet timestamps in seconds, left-to-right and top-to-bottom, are 1, 4, 12, 39, 83, 87, 90, 94, 105, 117, 127, 148 and 154. The samples show the B&W intro, synced-tab layout with both hands, main riff and verse cards, 1/2 and 2/2 labels, DNA/Mutate and Patreon packshot. The picking hand enters at the left edge in gameplay frames. Check its full boundary on consecutive frames before approving the crop. Motion cadence, player-safe margins at full scale, note timing, and source-to-output visual/audio parity remain unverified.

## Validation on assignment

1. Match the new performance and tab, verify the dependencies for the selected renderer, and record source and output hashes and exact commands. If assigned a reference recreation, recover that fixture's matching footage and compare the requested cuts.
2. Transcribe the sequence of performed attacks independently. Mark pitch, legato/chord boundaries, confidence and clock/frame position. Pair tab events with anchors in each take or section and record missing/extra events, signed timing errors, median absolute error, p95 and worst errors. Proposed thresholds are one source frame for median and two for p95. Review piecewise drift and sections with loops, cuts or explicit retiming independently.
3. At native resolution review both hands, scale/crop, overlay collisions and cursor/color policy. Check PTS intervals and duplicated/dropped frames with original FPS/VFR context. Inspect audio at entrances, splices and outro, report LUFS/dBTP and listen for distortions. Save MP4s, timings, anchor CSV, probe output, control frames and per-variant QA in private storage or the authorized Cloud task.

## Improvement candidates for future assignments

- `reels.py` hardcodes a 30 FPS filter and timestamp math. Preserve source PTS during composition and define an explicit retiming preset. Add regression fixtures for 60 FPS and VFR, matching frames outside the overlay to the input.
- The alignment uses fixed standard tuning, pYIN 70–1000 Hz, and a 35 ms minimum DP interval. Quantify low/drop tuning, fast repetitions, bends, slides, muted notes, chords and quiet legato. Use explicit tuning metadata and expose unresolved event spans when there are too few candidates. Add calibration on independently annotated takes.
- Put shot position, musical time and artwork parameters in per-job manifests. Measure fretboard and picking-hand coverage and fall back to reviewed crop/keyframes when the tracker loses finger/string masks.
- Replace Iron Man's implicit prior-run files with versioned intermediate contracts and a provenance manifest. Generate cuts and audio from one frame-indexed segment plan. Preserve the visual and musical baseline while adding cold-start checks and resume support.
