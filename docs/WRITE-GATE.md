# First native persistence milestone — draft pages

Status: the single licensed alpha.9 draft creation passed exact creation-time storage verification. The grant was removed and hosted staging is read-only. Native save changed column serialization and page metadata; the differences are explained but styling/layout caveats remain. Hosted existing-page editing remains closed. The [Beta 2 local companion](../lab/licensed/README.md) requires an independent loopback scope.

The alpha.5 licensed report proved that native discovery and positive previews work. It did not prove that all native mapping callbacks are storage-side-effect free, or that native save hooks, editor reopening and rollback work. Matching MCP snapshots are not a database-wide audit.

## Existing draft preparation

Run the [diagnostic](HOSTED-PREFLIGHT.md) only through an approved read-only context. Review [the licensed single-use approval results and remaining limits](testing/HOSTED-EDIT-REHEARSAL.md). The loopback rehearsal and the first-page creation grant are separate. Neither authorizes existing-page writes on a hosted site.

## Prerequisites (read-only)

- Use the same licensed staging environment, installed Avada/Builder/Core versions and current tested MCP build. Verify a usable staging backup and documented restore route without restoring over existing data. Never use production.
- Locate an existing authorized read-only database or staging SSH/WP-CLI connection in the local Codex environment. Do not create a new user, expose credentials, elevate privileges or disable authentication to obtain it. If unavailable, record this as a blocker.
- Through a genuinely read-only storage path, capture bounded, private checksums/counts of the selected fixture page's post row, its revisions, _fusion and fusion_builder_status metadata, relevant global option rows and relevant specialized object metadata. Compare before and after approved preview and receipt calls. Do not commit raw metadata, form records, URLs, personal data, credentials or database dumps. Distinguish expected authentication bookkeeping/cache activity from content or configuration changes. Scope and limitations must be explicit; checksums do not prove absence of transient writes.
- Compare the actual editor's schema for one styled Title/Text, responsive container/column, table, Post Cards and conditional control against the MCP projection. Document mismatches without exporting proprietary source or user data.
- Test with a separate authorized non-admin identity if one already exists. If none, request explicit authorization for a disposable limited test identity in the later write-test stage.

## Implement in this order

1. Generate a deterministic, validated draft-page plan from structured containers, rows, columns and reviewed native title/text elements. No arbitrary shortcode, executable HTML, publishing, external URLs or site-wide settings. Validate current registry/render handlers, WordPress identity/capabilities, page hierarchy, size/limits and lossless output.
2. Add a separate, explicit, non-read-only create-draft ability gated by a staging/local environment check and operator-controlled opt-in. Disabled by default. Recompute the plan from the signed preview under the same site/user and current schema; check expiry, authorization, an idempotency record and concurrent requests. No existing page ID can be supplied. Force post_type=page and post_status=draft.
3. Review native Builder save behavior (Builder 3.17.3 inc/class-fusion-builder.php: content filters around line 529 and Builder status persistence around line 2132) before implementing wp_insert_post and active Builder metadata. Do not simulate a POST editor form or bypass WordPress capability checks. Verify the exact stored shortcode bytes and Builder status. If creation fails, handle only the newly created owned draft and report residual state rather than silently losing an ID.
4. Exercise actual draft create, duplicate-request refusal, verification, and controlled undo/cleanup in disposable WordPress CI first. Then test on a disposable licensed staging fixture with owner authorization. Open the page in backend Builder, confirm all elements are recognized and responsive rendering, save/reopen and inspect the stored content.
5. Only then expand to editing an existing draft with signed previews, restorable original content/metadata, a race-safe commit strategy that respects simultaneous WordPress editor saves, revision and conflict checks, targeted native cache invalidation, post-save verification and rollback. Existing published content and global settings require separate capability and recovery gates.

Keep the current MCP endpoint read-only until the above prerequisites and staging consent are verified. The next milestone is deliberately draft creation before modifying existing pages.

## Alpha.7 source review

Builder 3.17.3 inc/class-fusion-builder.php around line 529 applies a native content-save filter, with slashing expectations and capability-dependent filtering. Its metabox_settings_save_details() around line 2099 requires the editor screen and nonce, and sets/deletes fusion_builder_status based on submitted data. Do not fake that request or suppress native sanitization. A later explicit draft creator must use the ordinary WordPress save pipeline, independently set and verify the reviewed builder status for its own newly created draft, compare actual post_content with the approved generated bytes, and implement safe idempotency and recovery. The current plan's native handler and schema evidence is not a substitute for editor/save testing. The alpha.6 report still lacks authorized independent storage access, confirmed backup/recovery, live editor comparison and a limited identity. Keep the write gate closed.


## Alpha.7 licensed checkpoint

The [alpha.7 staging report](testing/STAGING-ALPHA7.md) verified the deterministic draft compiler, native render-handler prerequisites, signed plans and dependency diagnostics on Avada 7.17.3. All 16 selected MCP state comparisons matched. The configured SSH identity was missing during this historical run; the subsequent audit below supersedes that blocker. Do not substitute credentials from other applications, bypass host-key pinning or grant extra privileges.

See [STAGING-ACCESS.md](STAGING-ACCESS.md) for the next operator handoff. Do not require another full MCP retest simply to repeat the same missing-identity finding. Restore authorized hosting access first; then independently verify storage, recovery and editor/limited-account prerequisites. No hosted writer is registered.


## Independent storage checkpoint (21 December Mountain time / 22 December UTC)

[STAGING-ACCESS-REPORT.md](testing/STAGING-ACCESS-REPORT.md), commit e2ec787, supersedes the missing-identity blocker. The MacBook-local connection and exact staging application, WP-CLI, and the read-only SQL transaction scope were independently verified. All 15 comparisons matched across 51 rows per snapshot (including 36 revisions); the proposed draft title was absent at both boundaries. The scope is selected stored state, not database-wide or transient-write proof.

Remaining gates: a current complete recovery point and verified recovery route (the 17 December local five-component backup passed structural checks only; 18 December was database-only; provider restore date unverified), an authorized native editor comparison, and authenticated live limited-account denial. No restore has been tested, and none should be attempted over the current staging site merely to test recovery. Obtain separate owner approval for account creation, editor-lock-producing operations, and actual fixture writes.

## Alpha.8: local-only writer

[LOCAL-DRAFT-WRITER.md](LOCAL-DRAFT-WRITER.md) describes the experimental first persistence service. At functional commit da5bb3a, the PHP 8.1–8.4 and real WordPress 6.9/7.2 integration jobs passed. CI used synthetic Avada definitions; it did not perform a licensed native save. Default registration remains 27 read-only abilities. Only an explicitly opted-in, single-site, local environment with matching loopback home/site URLs and a designated administrator can expose and execute the 28th ability. The public Cloudways hostname is ineligible even if someone mislabels its environment as local.

The local test creates a new page via the ordinary WordPress save pipeline, verifies exact stored bytes and reviewed metadata, refuses duplicate plans using a durable atomic reservation, and reports ambiguous/mismatched saves without auto-deleting content. Existing-page writes, publication, and a general recovery/rollback endpoint are not implemented. Test-only trash operations exercise controlled cleanup of known fixtures. Native hooks, cross-plugin side effects and crash recovery are not yet certified. Do not change the gate to allow hosted access until the remaining prerequisites and explicit consent are documented.


## Licensed editor and permission checkpoint

[Recovery report](testing/STAGING-RECOVERY-AND-PERMISSIONS.md), commit 7f133d4, confirmed a complete provider recovery option at 2026-12-21 00:01:19 UTC. Actual restoration and backup integrity remain untested. [Editor and permission report](testing/STAGING-EDITOR-AND-PERMISSIONS.md), commit a88182b, confirmed authenticated Editor HTTP 200 and MCP 403, followed by credential and account cleanup; native editor comparison covered Text, Container, Column, Table and Post Cards. The observed page bodies and publication states matched their pre-test hashes/status. Editor locks, autosaves and metadata were not included in that comparison. Unexercised conditional states remain open. Both reports supersede the corresponding earlier pending findings.

## Alpha.9: first licensed fixture candidate

See [STAGING-DRAFT-GRANT.md](STAGING-DRAFT-GRANT.md). The candidate adds a separate server-side exact-proof grant, not a general hosted-write toggle. The first attempt requires separate owner consent, actual staging environment identification, matching HTTPS home/siteurl (including raw stored options), the reviewed Avada/Builder/Core versions, one designated administrator, the native role-manager checks, a complete recovery point no older than 24 hours, and the exact signed preview proof before expiry. The 24-hour maximum is a conservative project policy; the runtime validates the operator-attested timestamp, not the provider backup itself. Never fake environment identity, create a grant without approval, publish, edit existing pages, or restore merely to test. Actual licensed save and reopen, rendered output, native cache/role behavior, and recovery remain to be tested.


## Licensed native-save checkpoint and diagnostic

The [licensed alpha.9 test](testing/STAGING-ALPHA9.md) and [native save analysis](testing/STAGING-NATIVE-SAVE-ANALYSIS.md) supersede the earlier pending creation and inspection steps. The approved 843-byte body was stored exactly at creation; its native-save draft and revision both contain 1,241 bytes and are identical. All 398 added bytes come from 24 column attributes. The observed hierarchy, HTML/text and widths are unchanged. The added nondefault blend override and explicit Page Options/template values must not be treated as harmless normalization or proof of identical rendered design. The installed Builder PHP file discrepancy also remains unclassified as to origin.

A separate [offline native save comparison](NATIVE-SAVE-COMPARISON.md) detects these differences without altering either source or metadata. It does not weaken byte verification at creation, replace receipt/hash concurrency checks or authorize writes. Use private, independently verified stored snapshots and preserve the fixture and revision. Validate the diagnostic against the existing saved evidence before implementing existing-page persistence. For later write tests require current recovery evidence and separate approval. A safe existing-page writer still needs stale-source and simultaneous-editor protection, revision/rollback and cache behavior tests. Exact Avada 7.17.2 and actual restore usability remain unverified.


## Validated native diagnostic and existing-draft experiment

The [licensed comparator report](testing/STAGING-NATIVE-SAVE-COMPARISON.md), commit b133cd2, confirmed all 24 additions, three blend caveats, both metadata additions, unchanged text/hierarchy and identical revision bytes. The installed PHP difference is strongly consistent with Patcher activity on 26 December, after the 22 December save. Exact vendor attribution and the PHP bytes at save time remain unverified. Preserve both source copies and do not disable native content filtering.

The next experiment is [repository-only existing-draft editing](EXISTING-DRAFT-EDIT.md) using an explicit disposable local fixture, signed raw-state snapshot, native WordPress update and revision behavior, locking reads and scoped rollback verification. It does not add a registered ability or change the plugin's creation gate. Do not run it against licensed staging. It cannot exclude a later stale native editor submission or arbitrary third-party side effects. Hosted existing-page writes remain blocked pending a concurrency strategy, durable recovery and licensed native cache/hook validation.


## Next concurrency checkpoint

Acceptance now requires a monotonically increasing version in addition to the parent-state fingerprint, atomic validation before native metadata or post persistence, and independent coverage of parent-writing and revision-only autosaves. A CI-only entry wrapper and version row extend the [existing-draft experiment](EXISTING-DRAFT-EDIT.md). The version is monotonic for participating paths in the disposable database, not a promise about unwrapped editor routes or restored backups. No new tool, production hook or live grant is authorized. The desired conflict response is: "This page has changed since you opened it. Your changes have not been saved. Reload the page to review the latest version before continuing." The actual browser UI and Avada editor flow must still be validated before hosted persistent editing.


## Editor-session integrity checkpoint (repository only)

The next gate adds an external recovery generation and a version-checked native lock refresh, and tests mixed native/MCP save ordering. Keep the existing-page writer excluded from the packaged plugin. A lock timestamp is not an editing snapshot or permission to overwrite; refreshing a heartbeat must not refresh the signed baseline. Preserve unsaved work on conflict and require explicit reload/reconciliation. Production recovery must coordinate generation rotation outside all restored data; rotating in the synthetic test is not evidence of successful provider restoration. Actual route and browser integration and licensed save/cache behavior still require verification and separate consent.


## Compound editor transitions

The [native save-route inventory](AVADA-SAVE-ROUTES.md) records the reviewed vendor paths and the distinct metadata and navigation risks. Test-only compound transitions and Live Builder-shaped saves exercise rollback and explicit acknowledgment without distributing a writer or changing licensed sources. Actual browser, native callback inventory, UI reconciliation, Preview/combined Heartbeat coverage, external effects and licensed tests remain release gates.


## Complete acknowledgment and real synthetic browser checkpoint

The [Avada save-route notes](AVADA-SAVE-ROUTES.md) document the complete fixture metadata acknowledgment, signed unique per-load identity, operation correlation, combined Heartbeat handling, dirty-state tracking and real Chromium synthetic form checks. This is a repository-only protocol and browser fixture, excluded from packages. Do not install on hosted staging or declare licensed callback coverage from synthetic browser success. Existing-page writes remain closed until a separately scoped licensed adapter and browser verification, complete runtime save-hook and route inventory, and durable recovery/caching requirements are satisfied.


## Local work recovery regression checkpoint

The browser fixture must retain over-limit work independently of the server submission limit and protect navigation on an unverified save outcome even after local undo. The scoped correction and regressions are documented in AVADA-SAVE-ROUTES.md. Existing-page writes remain undistributed. Proceed with the [licensed editor integration handoff](LICENSED-EDITOR-INTEGRATION.md) on a separate disposable licensed environment only; do not use the hosted fixture as the integration workspace.
