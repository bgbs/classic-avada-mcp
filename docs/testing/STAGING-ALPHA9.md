# Alpha.9 staging draft test

**22 December 2026 UTC · Stopped before installation.** The designated application matched, but WordPress classified it as `production`. The [staging grant procedure](../STAGING-DRAFT-GRANT.md) requires `staging`. No grant was opened, no creation or save was attempted, and there is no draft or editor URL.

## Evidence

| Check | Result |
| --- | --- |
| Candidate | [Commit 6e05616](https://github.com/bgbs/classic-avada-mcp/tree/6e0561629c10b4e9349f212f7e4a989fc6a70a2b) was the development branch tip when retrieved. GitHub Foundation checks and WordPress MCP integration both passed for that commit. |
| Package | Retrieved the staging preview artifact from Foundation checks run `51137154823`. Its SHA-256 matched the GitHub artifact digest. The outer archive contained the single installable plugin ZIP. All 64 packaged files matched the commit byte for byte, and the plugin declared `0.4.0-alpha.9`. This verifies the downloaded build only. |
| Application | Authenticated WordPress REST returned HTTP 200 with matching home and site URLs. Strictly pinned SSH and a read-only database transaction confirmed the designated installation and both stored URL rows. The loaded WordPress options also matched. The site was single-site. |
| Installed baseline | WordPress 7.2, Avada 7.17.3, Builder 3.17.3 and Core 5.17.3 matched the reviewed runtime. Staging still ran MCP `0.4.0-alpha.7` with `write_tools_enabled=false`. Neither the local draft scope nor the hosted grant constant was defined. |
| **Stop condition** | With WordPress, plugins and the theme loaded, WP-CLI returned `wp_get_environment_type() = production`. Both `defined("WP_ENVIRONMENT_TYPE")` and `getenv("WP_ENVIRONMENT_TYPE")` returned `false` in that process. The [write gate](../../src/Foundation/DraftWriteGate.php) excludes this environment. No classification or URL was changed. |

## Operations left unperformed

The operator stopped at the first failed staging prerequisite. The plugin was not installed or updated. The alpha.9 live 27-tool inventory, closed scope, Table margin, Post Cards and Unicode previews remain untested. No current recovery point was checked or created. The [previous recovery evidence](STAGING-RECOVERY-AND-PERMISSIONS.md) is older than the 24-hour limit and cannot support a grant.

No signed plan was issued or submitted, no reservation was requested and no page was opened, edited or published. There was no ambiguous save or retry. Independent draft and Builder metadata verification, native save/reopen and desktop/mobile checks remain pending. No restoration was initiated.

## Conditions for resuming

First confirm independently that this application serves only staging traffic. If it is genuinely staging, obtain separate owner approval for an application-specific environment correction. Never relabel production to satisfy the gate. Recheck the effective classification in WordPress and the target URLs before proceeding.

On an eligible installation, follow the [single-plan procedure](../STAGING-DRAFT-GRANT.md). Verify the installed build and read-only checks, confirm a complete recovery point within 24 hours, and obtain private approval for the exact verified signed plan before opening a grant. Close it immediately after the single attempt, including on interruption. Preserve any ambiguous result for review. Leave a verified test draft unpublished for owner inspection.
