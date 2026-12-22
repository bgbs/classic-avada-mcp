# Alpha.9 staging draft test

**22 December 2026 UTC · Native save requires review.** Alpha.9 replaced alpha.7 in place. The single authorized draft matched the approved bytes at creation. The editor reopened correctly and both layouts rendered, but the final stored content hash differed after the native save and preview. Staging work stopped. The draft remains unpublished and MCP is back to 27 read-only tools.

## Candidate and original preflight

| Check | Result |
| --- | --- |
| Candidate | [Commit 6e05616](https://github.com/bgbs/classic-avada-mcp/tree/6e0561629c10b4e9349f212f7e4a989fc6a70a2b) was the development branch tip when retrieved. GitHub Foundation checks and WordPress MCP integration both passed for that commit. |
| Package | Retrieved the staging preview artifact from Foundation checks run `51137154823`. Its SHA-256 matched the GitHub artifact digest. The outer archive contained the single installable plugin ZIP. All 64 packaged files matched the commit byte for byte, and the plugin declared `0.4.0-alpha.9`. |
| Application | Authenticated WordPress REST returned HTTP 200 with matching home and site URLs. Strictly pinned SSH and a read-only database transaction confirmed the designated installation and both stored URL rows. The loaded WordPress options also matched. The site was single-site. |
| Installed baseline | WordPress 7.2, Avada 7.17.3, Builder 3.17.3 and Core 5.17.3 matched the reviewed runtime. Staging initially ran MCP `0.4.0-alpha.7` with `write_tools_enabled=false`. Neither the local draft scope nor the hosted grant constant was defined. |
| Initial stop | WordPress originally returned `production` with neither an environment constant nor an environment variable set in the CLI process. The [write gate](../../src/Foundation/DraftWriteGate.php) excludes that classification. The owner separately authorized correction only after independent staging verification. |

## Staging identification

The designated application is a standalone prelaunch preview. Two deployment guides identify the exact provider URL as the preview and distinguish it from the public domain. Cloudways listed that hostname as the sole primary domain with no added aliases. Staging Management offered to launch a separate staging copy. The console did not identify this application as a managed staging clone.

Nginx and Apache routed only the provider hostname and its automatic `www` variant. The authoritative nameserver returned no A, AAAA or CNAME records for the intended public web domain. Its `www` and staging names returned `NXDOMAIN`. The preview returned HTTP 200 with its own canonical URL and `noindex` in the response header and HTML, although the WordPress search visibility option allowed indexing.

The deployment records and current routing support staging-only use. A bounded check of 538 parsed access records found no business-domain or search referrals among successful responses and redirects. This sample cannot identify every visitor or rule out direct visits. The preview is publicly reachable. No DNS, website URL or visibility setting changed.

## Recovery and configuration

- The refreshed Cloudways application panel showed **22 December 2026 at 18:20:52 UTC** as both Latest and Last Backup Date for files and database. It was within the [24-hour limit](../STAGING-DRAFT-GRANT.md), so no extra Cloudways backup was started. Restore success was not tested.
- A private copy of the original application configuration was saved outside the web root in an owner-only directory. Byte comparison and PHP syntax checks passed. The recovery copy and a separate archive of the previous plugin remain private.
- A new full UpdraftPlus backup started at 18:51 UTC and reported success at **18:52:34 UTC**. Database, plugins, themes, uploads and other files were present. The four ZIPs passed integrity checks. The database gzip stream read through to the end and contained the posts and options table definitions.
- The lasting configuration change was setting `WP_ENVIRONMENT_TYPE` to `staging` before WordPress loaded. PHP lint passed. Loaded WordPress returned `staging`, confirmed both original URLs, single-site mode, the expected licensed versions and neither grant constant defined. The homepage returned HTTP 200. The existing administrator authenticated and a fresh MCP session exposed the expected 27 tools with writes disabled.

## Initial WP-CLI stop

After transfer to the private application directory, the installable ZIP matched the GitHub build by SHA-256 and passed its archive check. One WP-CLI installation attempt for the existing Classic Avada MCP plugin reported the following warning and final error. These are excerpts. Private paths are omitted.

```text
Warning: The update cannot be installed because some files could not be copied.
Error: No plugins installed.
```

Read-only checks found that all 54 installed files belonged to a different owner and none were writable by the SSH identity. The plugin directory and ten subdirectories were also unwritable. The plugins parent and upgrade directory were writable. All 54 files matched the pre-update archive byte for byte, with zero missing, extra or changed files. There was no maintenance marker. The only configuration difference remained the approved classification. Neither write scope was configured. A fresh post-attempt check again returned HTTP 200 for the homepage and confirmed authenticated MCP alpha.7 with exactly the 27 expected tools and `write_tools_enabled=false`.

## Authenticated WordPress replacement

The owner authorized the native WordPress replacement after the CLI stop. WordPress identified the same plugin and destination, with alpha.7 installed and alpha.9 uploaded. Selecting **Replace current with uploaded** once returned `Plugin updated successfully.` No duplicate installation, separate activation, legacy activation, ownership change or permissions workaround was used.

An independent comparison found exactly the same 64 paths and file contents as the approved ZIP, with zero missing, extra or changed files. WordPress loaded `0.4.0-alpha.9` in staging. The homepage returned HTTP 200. A fresh authenticated MCP session exposed exactly the 27 expected read-only tools. The scope was `closed`, with `write_tools_enabled=false` and neither grant configured.

## Licensed schema and Unicode checks

| Live check | Result |
| --- | --- |
| Table | 26 fields. The margin dimension identified all four sides, flagged the reviewed placeholder and required editor expansion. Compound writes remained unsupported. |
| Post Cards | 107 fields. `post_type` appeared as an editor-generated select hint with no choices or evaluation support. `out_of_stock` reported `requires_editor_context` with four local dependencies, one editor dependency and none unresolved or unknown. |
| Post Cards widths | Columns reported −1 to 6 in 0.5 steps. For medium and small screens, 0 selected automatic breaking and −1 inherited the larger state. The schema described fractional columns for carousel, marquee and coverflow and rounding down for other layouts. Effective rendered counts remained unverified. |
| Unicode | Cyrillic, CJK and emoji each passed 200-character titles and 4,096-character plain text. The generated sources were 8,400, 12,496 and 16,592 UTF-8 bytes respectively. Exact source, hashes and signed verification passed. All three rich-text previews passed at 4,096 characters including markup. All nine over-limit inputs were rejected at 201 title characters or 4,097 plain or rich characters. |

## Controlled draft preflight

The existing administrator passed `manage_options`, `edit_pages`, native creation and Avada dashboard, backend Builder and page options checks. Independent SQL used repeatable-read, read-only transactions with explicit rollback. The three tables used InnoDB and the option name had a full unique index. Baseline digests covered 31 original pages, 80 Builder and template metadata rows and 11 selected settings. There were no matching pages, operation markers or reservations.

An initial read-only title comparison returned `ERROR 1267 (HY000) at line 22: Illegal mix of collations (utf8mb4_unicode_520_ci,IMPLICIT) and (utf8mb4_general_ci,IMPLICIT) for operation '='`. Applying the existing column collation to the comparison literal resolved the diagnostic. This query adjustment changed no database schema or setting.

The [single-use procedure](../STAGING-DRAFT-GRANT.md) used a synthetic draft with two Flex containers, two rows, three columns, three headings and three Text Blocks. The full-width row was followed by two equal columns, with full widths on small screens. Independently derived source bytes, source hash and canonical plan hash matched the preview. The verification endpoint confirmed the receipt, policy snapshot and plan without persistence. Approval details, proof material, page content and identifiers stay private.

## One authorized creation

After the owner approved the exact signed preview, the original SQL baseline still matched. The receipt, plan, source and policy were verified again before opening the grant. The complete Cloudways recovery point was less than an hour old.

| Phase | Authenticated MCP observation |
| --- | --- |
| Before | 27 tools, scope `closed`, writes disabled. |
| Temporarily open | Scope `one_plan_staging_fixture`, 28 tools. The only addition was `classic-avada-create-draft-page`. The server grant was limited to the approved site, administrator, proof and expiry. |
| Create | Submitted the original proof once with `confirm_create=true`. The response reported `created`, `draft`, Builder `active`, `persisted=true`, `storage_verified=true` and `requires_operator_review=false`. |
| Immediately after | Removed the grant before inspecting the result. Host cleanup succeeded. A fresh authenticated session returned the exact original 27 tools, scope `closed` and `write_tools_enabled=false`. |

Before opening the editor, independent SQL confirmed one matching draft, the intended author, no parent or password, the exact title and the approved 843-byte source by SHA-256. The only two metadata rows were the active Builder status and the matching operation marker. There was one non-autoloaded reservation, completed and verified for this plan, owner and post. The original page, metadata and settings digests matched.

## Native editor and rendering

Only the new draft was opened in the licensed backend Builder. It showed two containers, widths of `1/1`, `1/2` and `1/2`, and all six elements in order. With no manual content edits, **Save Draft** was clicked once. WordPress confirmed `Page draft updated.` Reopening the same editor URL showed Draft status, the same three widths and all six original text values.

The authenticated WordPress preview showed the introduction above two equal columns on desktop. At phone width both columns stacked in order and the text fit without visible clipping. This was a browser reflow check at 90% and 400% zoom (approximately 1,920 and 432 CSS pixels wide). No physical phone was tested. The original zoom was restored and the unpublished draft was left open for inspection.

## Independent storage comparison and stop

| Check | Immediately after creation | After native save, reopen and preview |
| --- | --- | --- |
| Matching page, title bytes and draft identity | One, exact | One, exact |
| Stored content SHA-256 vs approved source | Match | **Mismatch** (`content_bytes=false`) |
| Active Builder row, operation marker, completed reservation | One each, verified | One each, verified |
| Draft metadata rows | 2 | 6, including one edit lock and one last-editor row. Two additional rows were not classified. |
| Child revisions | 0 | 1 |
| 31 original pages, 80 selected metadata rows and 11 selected settings | All digests matched | All digests matched |

The final read-only check stopped on the content mismatch. The original creation was independently verified. The later comparison cannot isolate which part of the native editor and preview sequence changed the stored bytes. The visible result alone cannot establish whether this was harmless serialization or a substantive change. The comparison covered only the listed rows.

No second creation, repeat save, cleanup, publication or restoration followed. The draft and reservation remain available for review. Keep hosted writes closed. The next diagnostic is a private read-only comparison of the approved source, the saved draft and its revision, including shortcode structure, text, attributes and responsive widths. Classify the difference before considering another write test. This run does not certify production use or the original Avada 7.17.2 target.
