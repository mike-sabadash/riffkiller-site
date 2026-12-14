# Video production agent instructions

Scope covers `tools/reels/`. Use the linked branch-specific README when work moves to the horizontal or promo tools.

1. For a new video assignment, load the [Riff DNA Video Studio skill](../../.agents/skills/riff-dna-video-studio/SKILL.md). Read [shared context](VIDEO_STUDIO_CONTEXT.md), [P0/P1 audit and resume instructions](VIDEO_STUDIO_P0_P1.md), and [Reels README](README.md) at the start. Read applicable repository instructions and the linked Claude workflow. Git is the technical record, Notion records product decisions, and Drive holds production media.
2. Treat each reference as a job with pinned source and engine revisions, variant, commands, dependency versions and timing provenance. Use the existing engine and validate the footage for the assigned riff. Reproduce an old example when that is the assigned work. Validate the output MP4, note timing, both hands, motion, audio and design against the appropriate variant.
3. Use a separate branch and draft PR. Keep media, voice assets and secrets in authorized private storage. Significant product changes, paid services and production deploys require Mike's agreement.
4. Save the validation result, remaining blocker and next action in the audit and update the shared context after significant work. Link any externally stored artifacts that the next agent is authorized to open. Distinguish an existing reference, a smoke run, a reproduction and approved parity.
