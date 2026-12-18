# First native persistence milestone — draft pages

Status: design and acceptance gates, not implemented. Do not enable any write operation until the licensed staging audit is completed and the owner authorizes fixture writes.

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
