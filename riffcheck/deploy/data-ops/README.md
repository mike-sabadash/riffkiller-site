# One-time data changes

Each `NNNN-short-name.php` here runs once on the next deploy (`cli.php data-ops`), inside a transaction, and is recorded in the `data_ops` table. Return a short result string. Use the `rc_*` functions and `rc_transition()` for status changes; never put customer personal data in these files.

## How agents work with production data (owner 30.11.2026)
- **Change anything** (cancel / mark paid / remind / fix a field / settings): add a data-op file here in a PR; merging deploys it and it runs once. Its result line appears in the deploy log — keep it to order numbers and counts (the repo and its logs are public).
- **Read the state**: every deploy prints "Riff Check orders (no personal data)" (`cli.php agent-status`). To refresh without a change, re-run the latest "Deploy RiffKiller" run.
- Names, emails and messages are only in the admin and in the owner's email report — agents don't need them for routine work.
