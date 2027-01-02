# Alpha.8 experimental local-only draft writer (baseline)

## Scope

Default: 27 read-only MCP abilities. No changes to the licensed Cloudways installation. The 28th ability is an engineering fixture for explicitly opted-in disposable WordPress environments, not a hosted staging release.

The gate requires WordPress environment type local; single site; matching stored loopback home and site URLs (localhost, 127.0.0.1 or IPv6 loopback); exact blog ID; and an explicit PHP configuration constant CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE specifying home, siteurl, blog_id and user_id. Only the designated authenticated administrator with manage_options, edit_pages and page creation capability can execute it. No remote request can set the gate. Neither a valid signed receipt nor an admin login alone opens it. The test opt-in fixture is excluded from the packaged plugin. Do not change the Cloudways environment type or URLs to circumvent the boundary.

## Contract

1. Preview a structured native draft with preview-draft-page. This is non-persistent and its receipt is not write authorization.
2. In an authorized local disposable environment only, create-draft-page receives the original plan, policy_snapshot, plan_hash, receipt, and explicit confirm_create=true. It recompiles and verifies the signed plan and rechecks local scope and identity.
3. Before attempting a save, atomically reserve a non-autoloaded namespaced option row keyed by site and plan hash. The actual database's unique option_name index is checked. The ledger uses a single insert and compare-and-set outcome update, not a cache lock or a non-atomic upsert. It stores a plan hash, owner, operation ID, state and bounded outcome, not content or credentials. The same plan cannot create another page simply by reissuing a receipt. Pending and completed reservations are retained; no automatic expiry, release or retry.
4. Use wp_insert_post with the normal slashing and sanitization pipeline. The operation is forced to new page, draft, designated author, no parent/password, and only the reviewed Builder status and namespaced operation marker metadata. There is no input for existing IDs, arbitrary metadata, publishing or raw shortcodes. No fake editor nonce, screen or suppressed native save hooks.
5. Verify the actual database row, original title/source bytes, author, status, parent, password and single exact metadata values. Only then complete the reservation and return created. The post ID and generated source hash are returned; the writer does not return the complete page.
6. Duplicate requests return duplicate_refused without a new save. A mismatched or interrupted operation returns needs_review, with the known ID if available, and does not retry or delete anything. If a hook throws before the marker is saved, the ID may be unavailable and residual state is possible. A reservation is a stop signal, not proof that no page exists. An operator must inspect the intended local site before further action.

## Evidence and limitations

At functional commit da5bb3a, [Foundation checks](https://github.com/bgbs/classic-avada-mcp/actions/runs/50984851116) and [WordPress MCP integration](https://github.com/bgbs/classic-avada-mcp/actions/runs/50984851098) passed. The latter exercises real WordPress 6.9 and 7.2, pinned official MCP Adapter and MySQL storage with synthetic Avada definitions and non-rendering handlers. The default writer is absent, even from direct invocation without opt-in. Tests create a draft via HTTP, compare its bytes, inspect the result, reject replay and fresh-receipt duplication, reject a limited editor and tampered/unconfirmed input, and run two separate PHP processes against the same plan. Exactly one reserves and creates. A simulated save-filter rewrite produces needs_review and a residual draft; only fixture code trashes known new test drafts. The existing page and metadata are unchanged. Separate tests cover hosted and production scope refusal. These do not constitute licensed native editor parity, actual cloud saving, database-wide isolation or proven recovery.

The ledger relies on the normal WordPress database connection and durable unique option rows. It is not a general transactional guarantee across arbitrary save hooks or third-party database transactions. Postconditions are point-in-time checks; hooks can have additional side effects. A crash or unexpected save result may require manual investigation, and permanent reservations need future operator-managed retention/reconciliation. No public rollback or delete tool is implemented. Native role-policy and save/cache behavior on the licensed runtime, concurrency with the real editor, and recovery must be verified separately before enabling hosted creation.

The next hosted milestone requires the [write gate](WRITE-GATE.md) and explicit owner authorization for a narrowly scoped fixture creation. Keep all existing published content and global/specialized writes disabled.


The alpha.8 local contract above remains available for disposable loopback tests. Alpha.9 adds a separate, default-closed staging grant for a single exact signed proof. See [STAGING-DRAFT-GRANT.md](STAGING-DRAFT-GRANT.md); the local scope must never be used to bypass that gate. Both scopes simultaneously defined cause refusal. No live grant is configured.
