# Agents — read first

This repository holds two products:

- **Riff Killer** (riffkiller.fun) — the root of the repo. Rules: `CLAUDE.md` in the root (Russian), `.cursorrules`, `docs/`.
- **Riff Check** (riffcheck.riffkiller.fun) — the `riffcheck/` folder, a separate product.

**Any Riff Check work** (including "Продолжи работу над Riff Check"): start with `riffcheck/context/README.md`
(handoff protocol) and `riffcheck/context/STATE.md`, follow `riffcheck/AGENTS.md`, and finish by updating
`riffcheck/context/STATE.md` and `riffcheck/context/DEVLOG.md` on `main`. The owner's rules: `riffcheck/context/PROTOCOL.md`.
GitHub is the shared memory for Claude Code, Codex and ChatGPT — don't rely on a previous chat.

Don't change one product while working on the other unless the owner asks.

## VPS migration handoff

For this repository’s VPS migration and recovery, read the [private VPS recovery journal](https://github.com/mike-sabadash/ghostriff-deploy/issues/6) before changing deployment settings. Check the latest entry for ownership, approved scope, and verification results. Coordinate shared infrastructure changes in the journal and record the PR, checks, and outstanding work after each stage.
