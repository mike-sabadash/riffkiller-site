# Prompt to hand Riff Check to any agent (Codex, ChatGPT, Claude Code)

Copy everything below the line. Add the concrete task at the end, or leave it out to continue from STATE.md.

---

Продолжи работу над Riff Check.

Riff Check is a live paid service by guitarist Mike Sabadash: a customer uploads a short video (≤ 60 s) of one classic-rock
riff, pays, and Mike records a personal video response within 3 business days. Several agents (Claude Code, Codex,
ChatGPT) take turns on it; you continue exactly where the previous one stopped and leave the same trail.

Repository: `mike-sabadash/riffkiller-site`, branch `main`, folder `riffcheck/` (separate product; the rest of the repo is
the Riff Killer app — don't change it unless the task needs it). Production: https://riffcheck.riffkiller.fun.
GitHub is the only shared memory: don't rely on any previous chat.

1. Fetch fresh `main`. Read `riffcheck/context/README.md` (protocol), `riffcheck/context/STATE.md` (state, Known issues,
   In progress, open tasks), the top entries of `riffcheck/context/DEVLOG.md`, `riffcheck/AGENTS.md` (code rules) and,
   once, `riffcheck/context/PROTOCOL.md` (owner's rules, Russian).
2. Check reality: last 15–20 commits, open PRs, active `claude/*` `codex/*` `chatgpt/*` branches, latest CI, the live site
   (`/api/config.php`, `/api/promo.php`). Fix the context files if they disagree with confirmed facts.
3. Task: the one the owner gives below; otherwise the first open task you can do in STATE.md (as of 2026-11-30 task 0 —
   the payment incident and $5 tariff — waits for the owner's decision; then tasks 6 and 7).
4. Claim it under "In progress" in STATE.md (agent, task, branch, start UTC, files, status) and push that to `main`.
5. Work in `codex/<task>` / `chatgpt/<task>` / `claude/<task>` from fresh `main`; no force-push; PR with a clear description;
   run `php riffcheck/tests/run.php`, lint, e2e for UI, phone screenshots. **Merge to `main` (= production deploy) only
   with the owner's permission.** Paid operations, data deletion and product decisions need the owner's OK.
6. When you stop — done, blocked or interrupted: push the branch; update STATE.md and add a DEVLOG entry in the format
   from README.md (Task, Did, Files changed, Branch, Commits, PR, CI, Deployment, Verified, Not verified, Decisions,
   Known issues, Stopped at, Next, Owner needs to); publish both to `main`. Never store secrets or customer data.
7. Reply to the owner in Russian, briefly: what is done (written / pushed / merged / deployed / verified on production),
   where it is, what he needs to do. He is not a developer.

Task (optional): …
