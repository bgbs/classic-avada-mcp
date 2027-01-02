# Licensed Classic Avada staging validation

The source reference alone is insufficient: the release gate requires an actual, licensed Classic installation with the standalone Builder and Core active. Do not use a production website for this alpha.

## Environment

- Disposable staging WordPress 6.9+ / PHP 8.1+; preferably match the intended production versions.
- Avada Classic 7.17.2, matching Avada Builder and Core, active. Keep the theme and purchased packages private.
- Install the official WordPress MCP Adapter (CI pins v0.7.4) and activate the Classic Avada MCP development ZIP. Keep the original standalone MCP endpoint disabled.
- Use a site backup and synthetic content. Include an ordinary page, layout + header/footer/content sections, top-level menu item and Mega Menu, Off Canvas, form with a few fields, and Post Card. Do not import real form entries or customer records.
- Use HTTPS and a dedicated temporary authorized WordPress test identity. The alpha currently requires an authenticated administrator. Create an Application Password only if the intended MCP client supports it; store credentials in the client's protected configuration, never in chat, source code, CI logs or the public repository. Revoke when finished. OAuth for remote web clients is a separate integration task.

## First validation

The endpoint is /wp-json/mcp/classic-avada. Call the tools in this order, using actual returned IDs and hashes:

1. get-context: record active theme, Builder/Core and WordPress versions; ensure write_tools_enabled remains false.
2. list-elements and get-element-schema: verify registered containers, rows, columns, titles, buttons, tables, forms and new 7.17.2 parameters; if registry_ready is false, map native REST-context initialization rather than forcing arbitrary admin lifecycle hooks.
3. list-global-options and get-global-design: verify native registered schema and stored/global-token semantics; compare with Avada's editor.
4. inspect-page, get-page-options and inspect-element-attributes: compare with actual shortcode structure and saved overrides. Preview a small design change; revalidate the receipt, ensure no write occurred.
5. list-builder-families and list-builder-objects: compare actual types and classifications. Read Global Layout and an existing layout, catalog conditions, inspect a menu, read form/off-canvas settings and inspect reusable asset structures.
6. Exercise the restricted previews on fixture objects. Verify correct section typing, condition context, published targets, form configuration redaction, and stale snapshot rejection.

Run each read/preview using an admin and verify denied access with a non-admin and anonymous request. Compare the relevant WordPress source/metadata before and after. Record unexpected schemas or unsupported native formats without exporting vendor code, private content, secrets, or full database dumps.

## Separate later write gate

No write tool is registered by this development version. Before enabling writes, implement a native save and rollback strategy, verify concurrency and edit locks, snapshot all necessary metadata (not just WordPress revisions), test editor save/reopen and responsive rendering, and invalidate only required caches. A successful read-only connection or synthetic CI run does not certify write compatibility.


## Alpha.4 retest: licensed staging findings

Baseline report: [STAGING-REPORT.md](testing/STAGING-REPORT.md), commit 212b394. The tested installation actually ran Avada 7.17.3, Builder 3.17.3 and Core 5.17.3. The original target 7.17.2 remains a separate test target; neither patch set is certified.

Alpha.4 diagnoses the empty REST-context editor registry rather than forcing vendor hooks. Before any proposed initialization fix, run get-context and list-elements and record registry_diagnostics (including type/count, native hook firing/callback presence and rendering shortcode count). Compare with the actual editor context if authorized read-only source/diagnostic access is available. Trace the installed Builder's mapping function, native registry initialization and any supported read-only accessor; identify precisely which context gate prevents the registry from populating. Do not artificially dispatch vendor lifecycle hooks, modify globals, expose proprietary source, change credentials or disable authentication. If only MCP is available, report that native source tracing remains blocked.

Retest site_width (80em must fail if native units are px and %; 80% must succeed); responsive and mobile_zoom (false, 0, "0", "off" and "no" normalize to disabled); read preview_constraints and preview_reason for protected color values; inspect menu preview_blockers and form stored_value_type/value_reason. A normalized Boolean preview is not a verified persistence encoding. Inspect specialized content: registered=null indicates unknown editor registration, independently of render_shortcode_registered. Do not treat a zero or unknown count as proof elements are absent from Avada.

Repeat the exact positive page/attribute previews and their receipt checks only after the native registry is available. Keep all writes disabled until independently verified.


## Alpha.4 retest follow-up

[STAGING-RETEST.md](testing/STAGING-RETEST.md) confirms both native Builder actions are registered but unfired in REST, the editor definition global is absent, and 120 rendering shortcodes are registered. Do not treat rendering callbacks as editor schemas. The exact Builder 3.17.3 source gate is still unknown.

The next source audit needs the installed licensed fusion-builder package (and preferably fusion-core) or an authorized read-only editor/SSH trace of the exact version. Obtain it only through the owner's existing licensed files or authorized staging access. Keep any commercial source in the private engineering reference repository, never this public MCP fork. Trace the mapping function, action dispatch sites, context guards, and any supported accessor; record only symbol names, filenames, line references and sanitized behavioral findings here. Do not dispatch vendor hooks or fabricate editor state to guess at the fix.

The numeric Boolean regression is addressed by accepting exact floating-point zero and one as well as the existing strict aliases. The new CI tests exercise actual WP ability execution and HTTP sanitization with synthetic schema data. Fractional values and other numbers remain rejected. Menu Boolean assignments and unreadable stored form/color values remain protected pending native semantics. No licensed retest or persistence claim is made by this change.


## Alpha.5: native on-demand element definitions

The private engineering source at reference commit 154dc21 confirms Builder 3.17.3 deliberately initializes element maps automatically only in relevant admin contexts. The documented native late-consumer helper is available from 3.15.6. The source-reviewed implementation is in inc/helpers.php around line 251; the automatic gate is in inc/class-fusion-builder.php around lines 354 and 1075; inc/shortcodes.php around line 32 distinguishes map registration from editor-context parameter enrichment. No proprietary source is bundled.

This alpha calls the vendor helper only on demand after authorization, only on the reviewed Builder version 3.17.3, after wp_loaded, and only when needed. It does not forge admin state, manually dispatch hooks, create a persistent schema cache or intentionally write site content/options. Vendor/third-party mapping callbacks are not proven side-effect-free; retain before/after checks and independent storage auditing as a release gate. If initialization fails or is incomplete, partial registry data is not eligible for previews. Other versions without an already populated registry remain diagnostic-only until the helper path is reviewed for them.

### Retest sequence

1. Upgrade only Classic Avada MCP to 0.4.0-alpha.5; leave the old MCP deactivated and official adapter active. Verify version, then run get-context. It is intentionally passive: registry_global_absent in this call can still be normal. native_helper_available and native_helper_reviewed_for_version should be true for Builder 3.17.3.
2. Call list-elements. Expected (not yet licensed-verified): registry_ready=true, native_initialization_result=native_helper_ready, both native mapping hooks fired, initialization_forced=false, admin_request=false. Record count and latency; if blocked report the actual bounded diagnostic. Do not manually fire hooks or change request globals.
3. Call get-element-schema for container, row, column, nested column, title, text, button, form and recent elements. Compare with actual editor; REST-native projection does not imply the full editor-expanded parameters, state variants or dynamic descriptions are available. Probe dependencies using native element references.
4. Repeat positive page and attribute inspections/previews with valid original offsets/hashes, and verify both receipt types. Select supported fixtures/attributes; report unsupported complex structures rather than relaxing validation. Check the same original content hash and Page Options after each batch.
5. Repeat exact Boolean aliases, including numeric 0, 1, 0.0 and 1.0; reject 0.5 and 2. Check legacy form settings and JSON notification summaries without disclosing recipients, messages or raw data. Inspect specialized content again and distinguish native definitions from render handlers.
6. Commit a sanitized report at docs/testing/STAGING-ALPHA5.md on the development branch. Include failures/timeouts, counts, exact bounded errors, and what could not be checked. Do not change site data, expose secrets or commit vendor code. No writes or compatibility-certified flag until separate licensed validation and rollback tests pass.

Public CI uses synthetic native-shaped lifecycle fixtures to exercise the real WordPress transport and ability layer. It cannot certify the proprietary implementation.


## Alpha.6: dependency structure and styled page previews

Baseline: [STAGING-ALPHA5.md](testing/STAGING-ALPHA5.md), commit 406ed5d. Native lazy initialization, 138/138 schema reads, 3,418 fields, three receipt types and all Boolean aliases passed on 7.17.3. Nine selected-state comparisons matched. The full editor parameter expansion and independent storage audit remain unverified.

Alpha.6 adds the bounded get-element-schemas ability (1–8 element IDs, about 180 KB projected item budget). Use it to reduce separate registry loads; honor remaining_ids and per-item errors. Compare each returned schema to a single lookup. Grouped conditions retain native all/any structure and original comparison operator, ancestor and editor-context references, and composite dimension components. The projection reports incompleteness and unresolved references; it does not evaluate editor visibility or render conditions. The old flat dependency hint is not a complete Boolean expression.

Retest:
1. Confirm 25 abilities and native registry readiness. Enumerate all definitions and compare schema batches to individual results. Record transport timings and counts; do not assume fewer requests eliminate per-request initialization cost.
2. Inspect Post Cards out_of_stock and autoplay pause conditions; confirm grouped rules and native equals operator. Inspect column align_self for an ancestor container/type reference and container border_color for OR rules linked to border_sizes components. Confirm unresolved/unsupported rules are marked and protected. Check new native colorpickeralpha defaults. Verify editor behavior separately if an authorized editor trace is available.
3. Inspect the original page that had no directly editable existing title/text leaves. Record supported_operations and preview_blocker counts. Select a newly eligible styled title/text node and preview replacement or an existing heading size change using original offsets/hashes. Confirm the receipt and compare original page hash and Page Options before/after. Do not move, duplicate or delete styled leaves. If no eligible leaf exists, report why; do not relax safeguards.
4. Read integration_context in get-context. WooCommerce layout component loading is conditional on WooCommerce being present (Builder inc/class-fusion-template-builder.php around line 2277). Product condition availability depends on registered public/queryable post types. Missing handler/definition does not prove missing source. Check native shortcode registration and whether the scroll progress element is enabled in the existing builder settings; do not enable WooCommerce or elements to alter the staging environment.
5. Keep unknown form/color/menu values protected. Record only sanitized representation categories, not raw private values. See [WRITE-GATE.md](WRITE-GATE.md) for the separate pre-persistence audit.
6. Commit report at docs/testing/STAGING-ALPHA6.md. Keep all previews non-persistent; do not create or edit actual site content during this retest. If independent authorized storage access exists, capture scoped before/after storage checks described in WRITE-GATE.md; otherwise document access limitation.

The native group semantics were reviewed in Builder 3.17.3 inc/lib/inc/fusion-app/model-dependencies.js (buildPassedArray and buildFlatPassedArray). The projection never executes native comparison code. Reviewed title/text attributes are based on their native rendering-default identifiers and registry hints, not a complete list of all possible saved representations. No proprietary source is included.


## Alpha.7: deterministic native draft planning

The [alpha.6 licensed report](testing/STAGING-ALPHA6.md) confirmed 138 schemas, 3,418 fields, a reduction from 138 to 20 schema requests, 13 of 20 styled nodes eligible, and 17 matching saved-state comparisons. WooCommerce was not loaded, explaining its absent integration-specific definitions in this request context. Independent storage/backup/editor/limited-identity checks remain blocked.

Alpha.7 adds two read-only abilities, preview-draft-page and verify-draft-plan (27 total). They do not create a post, update metadata, render a shortcode, publish a page or grant permission to write. Only the reviewed Builder 3.17.3 context is accepted. The pure compiler takes a structured title and 1–8 Flex containers, each with 1–4 equal-width columns, each containing 1–8 Title/Text Block leaves (48 leaves total). Small columns are explicitly full-width. Plain text is encoded safely; Text Blocks also allow the existing narrow balanced formatting subset. Heading sizes must be present in the live schema. Each of the five required native definitions and render handlers, and the reviewed generated attribute identifiers, must be available. Raw shortcodes, arbitrary attributes, existing page IDs, custom HTML and publishing controls are refused.

Example plan:

```json
{
  "title": "MCP staging draft plan",
  "containers": [
    {"columns": [
      {"elements": [{"kind": "title", "content": "Heading", "size": "2"}, {"kind": "text", "content": "<p>Introductory <strong>copy</strong></p>", "format": "rich"}]}
    ]},
    {"columns": [
      {"elements": [{"kind": "text", "content": "Left column"}]},
      {"elements": [{"kind": "text", "content": "Right column"}]}
    ]}
  ]
}
```

Retest:
1. Confirm alpha.7 and 27 read-only abilities. Inspect current native definitions and handler flags for Container, Row, Column, Title and Text Block.
2. Call preview-draft-page with the synthetic example, then verify-draft-plan with the original plan under the plan key and the returned policy_snapshot, plan_hash and receipt. Verify identical source hash and counts (2 containers/rows, 3 columns, 4 leaves), balanced native structure, explicit flex type, two-column widths and small-screen full width. The preview must report post_status=draft, persisted=false, write_supported=false; verification must report verified=true. Do not create or save the proposed page.
3. Test repeated plans for deterministic hashes, altered title/contents or receipt, unavailable heading choices, malformed rich text, raw shortcode, extra page_id and post_status=publish inputs. Confirm refusals and existing saved-state snapshots unchanged. Do not expose user content or raw option metadata.
4. Check dependency_resolution_status and dependency_reference_summary for previously incomplete and unresolved examples. Structural completeness remains distinct from reference resolution and editor evaluation.
5. Continue the read-only WRITE-GATE prerequisites only with existing authorized hosting access. If the SSH identity is unavailable, record the blocker; do not generate accounts or keys, change site configuration or bypass access controls. Verify backup/restore procedure, limited identity denial and editor behavior where authorized and non-mutating.
6. Commit sanitized report at docs/testing/STAGING-ALPHA7.md. No actual write test or publishing. The original Avada 7.17.2 target remains separate from this verified 7.17.3 staging suite.


## Alpha.8 — local-only draft creation development

The licensed [alpha.7](testing/STAGING-ALPHA7.md) and [independent storage audit](testing/STAGING-ACCESS-REPORT.md) passed within their documented scopes. The new alpha includes the Unicode correction and a local-only experimental draft writer. The existing Cloudways URL is not eligible to register the writer. Do not set a write opt-in or change the environment/URLs to work around this boundary.

See [LOCAL-DRAFT-WRITER.md](LOCAL-DRAFT-WRITER.md) and [WRITE-GATE.md](WRITE-GATE.md). Before considering a separately gated hosted fixture write, verify a fresh complete backup and recovery procedure, obtain an authorized native editor comparison, and exercise a separately authorized limited account. Do not create accounts, initiate restore or open an edit screen that would produce a lock without explicit approval. Commit sanitized evidence to a follow-up report. No further full alpha.7 retest is required for the existing storage-audit checkpoint. If alpha.8 is installed for read-only verification, confirm 27 abilities, no create-draft-page tool, write_tools_enabled=false, and the Unicode preview boundaries only. Do not perform a write on the hosted site.


## Alpha.9 — scoped first hosted draft candidate

The [licensed editor/permission report](testing/STAGING-EDITOR-AND-PERMISSIONS.md) completed the requested baseline checks. The editor-only Table margin placeholder is now projected as a four-sided dimension when the reviewed native shape is present. Post Cards Post Type is described separately as editor-generated, not invented as a live REST selector; its dependency remains context-dependent. Column sentinel and fractional-layout hints are descriptive only. Recheck those targeted schema fields without changing existing settings.

The first hosted draft candidate is documented in [STAGING-DRAFT-GRANT.md](STAGING-DRAFT-GRANT.md). Default installation exposes only 27 read-only abilities. Do not create the grant, perform a fixture save or change the hosting configuration until the owner separately approves the exact test and the latest complete recovery point is verified within the 24-hour policy. On read-only deployment confirm version, tool inventory, writer closed, targeted schema changes and Unicode draft previews. Do not repeat full earlier audits without a reason.
