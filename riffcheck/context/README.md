# Riff Check — shared context and handoff protocol

This folder is the single place where **any agent (Claude Code, Codex, ChatGPT, …) or person** picks up Riff Check work
and leaves it. The owner (Mike) may switch agents at any moment and just say "Продолжи работу над Riff Check".
Whoever continues must work out on their own what we are doing and why, what is decided, done, verified, unfinished,
and the next step — from this folder and GitHub only, never from a previous chat.

- **Owner's protocol (source, Russian):** `context/PROTOCOL.md`. This README is the working summary; if they disagree, PROTOCOL.md wins.
- **Source of truth:** GitHub `mike-sabadash/riffkiller-site`, branch `main`, folder `riffcheck/`. Production: https://riffcheck.riffkiller.fun.
- No agent keeps a private memory of this project that others can't read (no Claude-only or Codex-only notes). Anything worth remembering goes here.

## Files

| File | What it is |
|---|---|
| `context/STATE.md` | Current state: live commit, what works, **In progress** claims, **Known issues**, open tasks with the next action and who. |
| `context/DEVLOG.md` | Session log, newest on top, never deleted. |
| `context/PROTOCOL.md` | The owner's rules for agents (verbatim). |
| `context/CODEX_PROMPT.md` | Ready-to-paste prompt to hand the project to any agent. |
| `riffcheck/AGENTS.md` = `riffcheck/CLAUDE.md` | Code rules. Root `AGENTS.md` / `CLAUDE.md` point here for Riff Check work. |
| `riffcheck/docs/` | `PRODUCT.md` (owner's spec), `BUSINESS_RULES.md`, `ORDER_LIFECYCLE.md`, `DECISIONS.md`, `DESIGN_DIRECTION.md`, `BANNERS.md`, `DEPLOYMENT.md`, `SECURITY.md`, `PAYMENT_RESEARCH.md`. |
| `riffcheck/README.md` | Technical commands: local run, tests, deploy, promo on/off. |

## 1. Start of every session

1. `git fetch` and read fresh `origin/main` (not a stale local copy).
2. Read `context/STATE.md`, the top 3–5 entries of `context/DEVLOG.md`, `riffcheck/AGENTS.md`; read `context/PROTOCOL.md` once.
3. Read only the `riffcheck/docs/` files your task needs.
4. Check reality: last 15–20 commits on `main`, **open PRs** (`gh api "repos/mike-sabadash/riffkiller-site/pulls?state=open"`),
   active `claude/*` / `codex/*` / `chatgpt/*` branches, latest CI runs (Verify / Deploy RiffKiller), and the live site
   (`/api/config.php`, `/api/promo.php`, landing equals `riffcheck/public/index.html` on main).
5. Look for unfinished work of other agents (In progress claims, open PRs, Known issues).
6. If a file here disagrees with code or production, code/production wins — fix the file with the confirmed fact.
   Don't restore old behaviour just because a doc describes it.

## 2. While working

- **Claim first:** add a line under **In progress** in `STATE.md`: agent, task, branch, start time (UTC), files/modules
  touched, status. Push that docs-only change to `main` (commit message may carry `[skip ci]`).
- Don't overwrite another agent's unfinished work. If tasks conflict, study that work first; ask the owner if unclear.
- Own branch from fresh `main`: `claude/<task>`, `codex/<task>`, `chatgpt/<task>`. No force-push, no rewriting published
  history, no unrequested refactoring, no business-logic changes without agreement, don't touch other projects in the repo.
- Open a PR with a clear description. Run the relevant tests; check CI before merging.
- **Production deploy (= merge to `main`) only with the owner's permission** for that change. Paid operations, data
  deletion, product decisions and destructive changes need the owner's OK first. Docs-only updates of `context/` are fine.
- Write every session as if the next agent has no access to your chat.

## 3. End of every session — also when stopping half-way or interrupted

1. Commit and push your branch, even unfinished (say so in the commit message).
2. Update `STATE.md`: product state, what's done, In progress (remove/adjust your claim), what's left, Known issues,
   last confirmed production commit, PR / CI / deploy status, next concrete action. Never drop an open task unless it is
   done or the owner cancelled it.
3. Add an entry on top of `DEVLOG.md` (format below).
4. If agreed product behaviour changed, update the matching doc (`PRODUCT.md`, `BUSINESS_RULES.md`, `DECISIONS.md`,
   `DESIGN_DIRECTION.md`, `BANNERS.md`, `DEPLOYMENT.md`, `README.md`) with the reason, linking instead of duplicating.
5. Publish `STATE.md` + `DEVLOG.md` to `main` (docs only) so the next agent sees them even if your code PR is not merged.
6. For unfinished work also record: last successful step, unresolved errors and hypotheses already checked,
   commands to continue, the next concrete step.

**Be exact about levels** — never call a task done unless the result is confirmed:
code written → commit pushed → PR merged → deployed (workflow green) → verified on production.

### DEVLOG entry format

```
## YYYY-MM-DD HH:MM UTC — <agent> — <task title>

- Task:
- Did:
- Files changed:
- Branch:
- Commits:
- Pull Request:
- CI status:
- Deployment status:
- Verified:
- Not verified:
- Decisions:
- Known issues:
- Stopped at:
- Next:
- Owner needs to:
```

## 4. Never in this folder or anywhere in the repo

Passwords, API keys, SSH keys, tokens, contents of `.env`, customers' personal data, customer videos.
Allowed: config paths, environment variable names, safe connection instructions. Server secrets live in
`/var/lib/riffcheck/.env`; the admin password is with the owner (only a bcrypt hash is in `riffcheck/deploy/`).
Owner's Notion and Claude project notes may mirror this folder for the owner; agents treat GitHub as the truth.
