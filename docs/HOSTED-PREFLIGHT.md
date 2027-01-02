# Hosted draft editing preflight

This diagnostic checks a private operator’s assumptions against one already bootstrapped WordPress CLI process. It always reports `authorized=false`. It does not install a plugin, create a fixture, change a grant, open an editor, issue a proof or call a hosted service. Nothing here authorizes a hosted write.

## Run privately

First verify the dedicated test application and existing authorized CLI identity independently. Use a trusted checkout outside the document root. Never supply a login, password, connection string, page text or signed plan to this tool. Keep the target file and any CLI output private.

The tool takes one JSON object of at most 1,024 bytes on standard input. Supply exactly these four fields.

| Field | Required value |
| --- | --- |
| `origin` | Independently confirmed lowercase HTTPS root origin with no trailing slash, credentials, port, path, query or fragment. It must exactly match both stored origins. |
| `blog_id` | Positive integer for the intended single site. |
| `user_id` | Positive integer for the existing operator. The CLI identity must already match and have administrator and page editing capabilities. |
| `page_id` | Positive integer for one explicitly selected, previously authorized disposable draft. Use JSON `null` for site-only checks when no eligible fixture exists. |

A separate local rehearsal accepts only HTTP on IPv4 loopback at a port from 1024 through 65535, with WordPress environment `local`. It reports `local_rehearsal_only`. The HTTPS path requires `staging`. Never change the environment or copy site data to satisfy the diagnostic.

For an already authorized WP-CLI context, point `PREFLIGHT_TOOL` at the absolute path to [tools/hosted-preflight.php](../tools/hosted-preflight.php) and `PRIVATE_TARGET` at the private JSON file. Use the intended installation’s existing WP-CLI profile and administrator context. Keep both PHP tool files together in the checkout beside the reviewed manifest. The command uses the current site and identity without switching either.

```sh
export PREFLIGHT_TOOL
wp eval 'require getenv("PREFLIGHT_TOOL");' < "$PRIVATE_TARGET"
```

WP-CLI bootstraps WordPress **before** loading the diagnostic. Only use this invocation where that bootstrap is already approved and isolated. Site startup, shutdown, plugins, logging and caches can have their own effects. If a strictly read-only bootstrap cannot be guaranteed, use an existing audited read-only execution environment or leave the check unverified. Do not create an account, change permissions or substitute credentials from another site.

## Interpret the report

- `blocked` means at least one measured requirement failed. The script exits with code 1. If a prerequisite fails, dependent checks may be absent. Treat missing checks as unverified. An incomplete audit returns a generic failure without exception details.
- `unverified` means the measured CLI checks found no blocker. The command can exit 0, but external prerequisites remain open. In particular, site-only mode never verifies a draft.
- The report emits fixed labels only. It excludes site origins, paths, identities, plugin inventories, SQL, stored values and content hashes. Ignore any unrelated command output as evidence of a pass.

The tool checks the operator and configured origins before inspecting storage. It uses the existing native database connection with autocommit enabled. A repeatable-read, read-only transaction with a consistent snapshot encloses bounded SELECTs and ends in rollback. There are no locking reads, application mutations or vendor metadata getters. A stored origin mismatch stops the audit before post queries.

The candidate expects WordPress 7.2, PHP CLI 8.1–8.4, Classic Avada MCP 0.4.0-beta.4, MCP Adapter 0.7.4, Avada 7.17.3, Builder 3.17.3 and Core 5.17.3. It checks the parent theme, exactly four expected active plugins, the [41 reviewed runtime files](../lab/licensed/reviewed.json), known write scope definitions, additional must-use loaders, drop-ins and external caching. An extra loader or plugin requires review even when it serves a legitimate purpose. Leave it in place. The hash checks cover selected files only.

Storage checks include the three participating InnoDB tables and the unique option-name index. A selected draft must be an owned, unpublished, top-level page with bounded content, no password or editor lock, active Builder, full-width template, serialized Page Options, verified creation reservation, monotonic version row and an ordinary matching latest revision. There must be room under the 32-revision count limit for an edit and inverse. The diagnostic cannot establish actual retention filters, version history, full snapshot size, supported shortcode operations or the safety of arbitrary hooks. Never manufacture an ownership record, initialize a version on an unrelated page or delete a lock to resolve a failure.

Before any separately approved rehearsal, independently verify the exact web runtime, effective origins, actual authentication and capability checks, editor session handling, complete package and callback inventory, external generation and a current files-and-database recovery point. Follow the [write gate](WRITE-GATE.md). The local companion remains restricted to loopback. A clean CLI report cannot enable it on a hosted application.

Run `php tests/hosted/preflight.php` for offline target, query bounds, refusal and output checks. These checks use synthetic row sets and do not connect to WordPress or a database.

## Investigate differences

Use the [full licensed inventory](LICENSED-INVENTORY.md) to compare all three component trees and the [static extension inventory](EXTENSION-HOOKS.md) to prioritize additional plugins. Neither check changes the preflight decision. The [shared-cache experiment](testing/CLONE-COMPATIBILITY.md) explains why an independently verified storage view remains necessary even for signed previews.

The [extension compatibility tests](testing/EXTENSION-COMPATIBILITY.md) also found stale CSS option values after a local rollback. The [local diagnostics](EXTENSION-HOOKS.md#observe-a-local-request) compare selected shared option entries without flushing them. Keep the external-cache blocker in place.
