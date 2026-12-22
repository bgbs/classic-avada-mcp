# First native persistence milestone — draft pages

Status: draft-plan compiler, signed verification and a local-only experimental draft creator implemented. Hosted staging writes remain disabled. Do not enable hosted fixture writes until recovery, editor and limited-account gates are verified and the owner explicitly authorizes the test.

The alpha.5 licensed report proved that native discovery and positive previews work. It did not prove that all native mapping callbacks are storage-side-effect free, or that native save hooks, editor reopening and rollback work. Matching MCP snapshots are not a database-wide audit.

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
