# Riff Check — shared context and handoff protocol

This folder is the single place where **any agent (Claude, Codex, …) or person** picks up Riff Check work and leaves it.
The owner (Mike) may hand the task from one agent to another at any moment. Whoever continues must start exactly
where the previous one stopped, and must leave the same trail for the next one.

## Start of every session — read in this order

1. `context/STATE.md` — where the product is right now, what is in progress, the next action.
2. `context/DEVLOG.md` — the latest 3–5 entries (newest on top).
3. `riffcheck/AGENTS.md` (Codex) or `riffcheck/CLAUDE.md` (Claude) — rules for code.
4. Only what the task needs from `riffcheck/docs/`:
   `PRODUCT.md` (owner's full spec, Russian), `BUSINESS_RULES.md`, `ORDER_LIFECYCLE.md`, `DECISIONS.md`,
   `DEPLOYMENT.md`, `SECURITY.md`, `PAYMENT_RESEARCH.md`, `DESIGN_DIRECTION.md`.
5. Check reality before trusting the files: `git log --oneline -15 origin/main`, open branches `claude/*` and `codex/*`,
   the live site (https://riffcheck.riffkiller.fun, `/api/config.php`). If a file here disagrees with the code or the
   live site, the code/live site wins — fix the file.

## While working

- Claim the task: add a line under **In progress** in `STATE.md` (who, branch, what, since when) and push that change
  to `main` first (small docs-only commit). This is how two agents avoid working on the same thing.
- Work in your own branch: `codex/<topic>` or `claude/<topic>`, from fresh `main`. Never rewrite pushed history
  (no force-push, no amend after push).
- Don't touch files another agent has claimed in **In progress** without the owner's say-so.
- After checks pass, merge the PR to `main` to deploy immediately unless the owner asks to hold. Verify the live site.

## End of every session (also when you stop half-way or the owner interrupts)

1. Commit your work to your branch and push it, even if unfinished (say so in the message).
2. Update `STATE.md`: what changed, remove/adjust your **In progress** line, set the **Next action** (one per open task,
   with who does it: owner / any agent).
3. Add an entry on top of `DEVLOG.md` (format below).
4. Push the `STATE.md` + `DEVLOG.md` change to `main` (docs only, safe to deploy) so the next agent sees it even if
   your code branch is not merged yet.
5. If you deployed: write which commit is live and what you verified on the live site.

### DEVLOG entry format

```
## YYYY-MM-DD HH:MM UTC — <agent> — <short title>
- Did: …
- Branch / commits: … (merged to main? deployed?)
- Verified: tests run, live checks …
- Stopped at: … (exact point, what is half-done)
- Next: … (one concrete step, who)
- Owner needs to: … (if anything)
```

## What is NOT in the repo (ask the owner, never commit)

- Secrets: server `.env` (`/var/lib/riffcheck/.env`), admin password (owner has it; only a bcrypt hash is in `deploy/`),
  lava.top / Resend / Telegram keys. Never put secrets into code, docs, commit messages or logs.
- Customer data and videos (server only, `/var/lib/riffcheck`).
- Owner's Notion and Claude project notes mirror this folder for the owner; the repo is the source of truth for agents.
