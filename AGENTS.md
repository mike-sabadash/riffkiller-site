# Agents — read first

This repository holds two products:

- **Riff Killer** (riffkiller.fun) — the root of the repo. Rules: `CLAUDE.md` in the root (Russian), `.cursorrules`, `docs/`.
- **Riff Check** (riffcheck.riffkiller.fun) — the `riffcheck/` folder, a separate product.

**Any Riff Check work** (including "Продолжи работу над Riff Check"): start with `riffcheck/context/README.md`
(handoff protocol) and `riffcheck/context/STATE.md`, follow `riffcheck/AGENTS.md`, and finish by updating
`riffcheck/context/STATE.md` and `riffcheck/context/DEVLOG.md` on `main`. The owner's rules: `riffcheck/context/PROTOCOL.md`.
GitHub is the shared memory for Claude Code, Codex and ChatGPT — don't rely on a previous chat.

Don't change one product while working on the other unless the owner asks.

**Riff Killer content ingestion** (new riff from Mike's video): read `docs/RIFF_INGEST_CODEX.md` and `docs/TAB_AGENT.md` before doing anything. Reuse the existing Riff media workflow; no changes to published riffs or production writes without Mike's approval. `riff-media/**` branch pushes write directly to production; docs/engineering work uses a separate ordinary branch and PR.
