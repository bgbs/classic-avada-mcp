# Alpha.9 staging draft test

**22 December 2026 UTC · Stopped during plugin installation.** The staging classification is corrected and verified. The update failed before alpha.9 became active. The pre-existing alpha.7 plugin remains in place. No grant was opened, no draft was created and there is no editor URL.

## Candidate and original preflight

| Check | Result |
| --- | --- |
| Candidate | [Commit 6e05616](https://github.com/bgbs/classic-avada-mcp/tree/6e0561629c10b4e9349f212f7e4a989fc6a70a2b) was the development branch tip when retrieved. GitHub Foundation checks and WordPress MCP integration both passed for that commit. |
| Package | Retrieved the staging preview artifact from Foundation checks run `51137154823`. Its SHA-256 matched the GitHub artifact digest. The outer archive contained the single installable plugin ZIP. All 64 packaged files matched the commit byte for byte, and the plugin declared `0.4.0-alpha.9`. This verifies the downloaded build only. |
| Application | Authenticated WordPress REST returned HTTP 200 with matching home and site URLs. Strictly pinned SSH and a read-only database transaction confirmed the designated installation and both stored URL rows. The loaded WordPress options also matched. The site was single-site. |
| Installed baseline | WordPress 7.2, Avada 7.17.3, Builder 3.17.3 and Core 5.17.3 matched the reviewed runtime. Staging still ran MCP `0.4.0-alpha.7` with `write_tools_enabled=false`. Neither the local draft scope nor the hosted grant constant was defined. |
| Initial stop | WordPress originally returned `production` with neither an environment constant nor an environment variable set in the CLI process. The [write gate](../../src/Foundation/DraftWriteGate.php) excludes that classification. The owner separately authorized correction only after independent staging verification. |

## Staging identification

The designated application is a standalone prelaunch preview. Two deployment guides identify the exact provider URL as the preview and distinguish it from the public domain. Cloudways listed that hostname as the sole primary domain with no added aliases. Staging Management offered to launch a separate staging copy. The console did not identify this application as a managed staging clone.

Nginx and Apache routed only the provider hostname and its automatic `www` variant. The authoritative nameserver returned no A, AAAA or CNAME records for the intended public web domain. Its `www` and staging names returned `NXDOMAIN`. The preview returned HTTP 200 with its own canonical URL and `noindex` in the response header and HTML, although the WordPress search visibility option allowed indexing.

The deployment records and current routing support staging-only use. A bounded check of 538 parsed access records found no business-domain or search referrals among successful responses and redirects. This sample cannot identify every visitor or rule out direct visits. The preview is publicly reachable. No DNS, website URL or visibility setting changed.

## Recovery and configuration

- The refreshed Cloudways application panel showed **22 December 2026 at 18:20:52 UTC** as both Latest and Last Backup Date for files and database. It was within the [24-hour limit](../STAGING-DRAFT-GRANT.md), so no extra Cloudways backup was started. Restore success was not tested.
- A private copy of the original application configuration was saved outside the web root in an owner-only directory. Byte comparison and PHP syntax checks passed. The recovery copy and a separate archive of the previous plugin remain private.
- A new full UpdraftPlus backup started at 18:51 UTC and reported success at **18:52:34 UTC**. Database, plugins, themes, uploads and other files were present. The four ZIPs passed integrity checks. The database gzip stream read through to the end and contained the posts and options table definitions.
- The sole configuration change was setting `WP_ENVIRONMENT_TYPE` to `staging` before WordPress loaded. PHP lint passed. Loaded WordPress returned `staging`, confirmed both original URLs, single-site mode, the expected licensed versions and neither grant constant defined. The homepage returned HTTP 200. The existing administrator authenticated and a fresh MCP session exposed the expected 27 tools with writes disabled.

## Installation stop

After transfer to the private application directory, the installable ZIP matched the GitHub build by SHA-256 and passed its archive check. One WP-CLI installation attempt for the existing Classic Avada MCP plugin reported the following warning and final error. These are excerpts. Private paths are omitted.

```text
Warning: The update cannot be installed because some files could not be copied.
Error: No plugins installed.
```

Read-only checks found that all 54 installed files belonged to a different owner and none were writable by the SSH identity. The plugin directory and ten subdirectories were also unwritable. The plugins parent and upgrade directory were writable. All 54 files matched the pre-update archive byte for byte, with zero missing, extra or changed files. There was no maintenance marker. The only configuration difference remained the approved classification. Neither write scope was configured. A fresh post-attempt check again returned HTTP 200 for the homepage and confirmed authenticated MCP alpha.7 with exactly the 27 expected tools and `write_tools_enabled=false`.

## Next steps

No installation retry, permission change, restoration, page edit or publication followed the failure. On authorization to resume, use the application’s normal WordPress plugin replacement flow under the existing file owner, or a provider-supported application-specific deployment. Keep unrelated applications and shared permissions untouched. Verify every installed file against the candidate, then recheck the default read-only inventory, Table margin, Post Cards and Unicode behavior.

The signed preview, database baseline, one-plan grant, creation attempt, independent draft and Builder checks, native save/reopen and desktop/mobile inspection are still pending. Recheck recovery freshness and obtain approval of the exact signed plan before opening the [single-use grant](../STAGING-DRAFT-GRANT.md). Close it immediately after one attempt or interruption. Never automatically retry an ambiguous save. Leave any successfully verified test draft unpublished.
