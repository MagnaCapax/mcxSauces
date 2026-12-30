# ADR-0019: Hook and script output goes outside every web-served directory

## Metadata
- Author: Väinämöinen
- Date: 2026-12-30
- Status: Accepted

## Context
`whmcs/hooks/antifraud_fakercity_checkout.php` wrote one audit row per checkout into `<dir>/YYYYMMDD.jsonl`. Its default
`<dir>` was `__DIR__ . '/../../log/antifraud-checkout'`, a path that is outside the web root in a checkout of this
repository but resolves under the WHMCS web root once the hook sits in `<whmcs_root>/includes/hooks/`, where the web server
hands out any file it finds by URL. The rule in AGENTS.md ("runtime output goes under an ignored path such as `log/`") was
written to keep logs out of git, and said nothing about the place a deployed copy writes to.

## Options Considered
- **Keep the default and tell operators to set `PM_ANTIFRAUD_LOG_DIR`.** The safe value would then depend on a step every
  installer has to remember. Rejected: the default has to be the safe value.
- **Add an `.htaccess` file next to the log.** Works for Apache only, and only while the file stays there. Kept as a
  site-side layer, not as the fix.
- **Default to a directory outside the web root and refuse to write inside it** (chosen). The default follows
  `payer_blocklist.php`: `pm-private` two levels above `ROOTDIR`. Before writing, the hook resolves the directory with
  `realpath` (the nearest existing parent when it does not exist yet, so symlinks and `..` cannot hide it) and compares it
  with `ROOTDIR` and with the server's `DOCUMENT_ROOT`. A directory inside either is refused: nothing is created or written,
  the PHP error log says why, and the checkout goes on (the hook never blocks an order because of its own log).

## Decision
- The antifraud hook's default log directory is `<two levels above ROOTDIR>/pm-private/antifraud-checkout`.
- The hook writes no row and creates no directory when the resolved log directory is inside `ROOTDIR` or `DOCUMENT_ROOT`.
  The check fails closed: a `..` that cannot be resolved counts as inside.
- Contributors name, for every file a hook or script writes on a web host, the URL its path would map to. A path with a URL
  is not a place for logs, state or data.
- `whmcs/hooks/tests/antifraudLogLocationTest.php` runs the handler in a fake WHMCS tree (document root reached through a
  symlink) and checks where rows land and where they do not.

## Consequences
- A new install writes outside the web root without any setting; an old install keeps writing where its constant points
  until it is changed, and is refused (with a log line) when that place is inside the web root.
- An operator who really wants logs inside a served tree has no switch for it. That is intended.
- Other hooks in this repository that take a log or state path should follow the same default; this ADR covers the antifraud hook.

## References
- `AGENTS.md`, rule "Runtime output".
- Sibling hook `payer_blocklist.php` (its private directory default, `pm-private` two levels above `ROOTDIR`).
