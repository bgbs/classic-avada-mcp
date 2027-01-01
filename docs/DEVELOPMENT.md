# Development notes

For the 0.4.0-beta.2 package, use the [current installation guide](../README.md) and [licensed test report](testing/LICENSED-EDITOR-BETA2.md). The [local editor](../lab/licensed/README.md) is a separate build. The standard ZIP excludes it.

## Historical alpha.8 notes on local draft creation

This branch is an experimental development preview, not a production release. The original MIT-licensed v0.3.0 implementation is retained in Git history and its existing source files, but the old REST server and its bearer-token authentication are deliberately not bootstrapped. Existing write tools, page/media tools and third-party legacy registration hooks are not available in this alpha.

## Dependencies

- WordPress 6.9+; PHP 8.1+ (proposed minimum for this branch).
- Official WordPress MCP Adapter installed separately.
- Initial targets: Classic Avada 7.17.2, Builder 3.17.2, Core 5.17.2. These exact versions are not yet runtime-certified.
- Licensed staging installation; never commit vendor code, purchase codes, application passwords or site content.

## Installation for development testing only

Install the branch as a WordPress plugin alongside the official adapter and activate both on a disposable site. The proposed custom endpoint is /wp-json/mcp/classic-avada, registered via the adapter's mcp_adapter_init hook. These abilities opt out of default-server and direct REST discovery; the dedicated server explicitly registers the four tools. All four executions require an authenticated administrator with manage_options. Application Passwords over HTTPS are appropriate for compatible clients; OAuth integration for ChatGPT web is not part of this alpha.

Check context first. List tools and exercise both permission layers with an administrator, editor and anonymous request. Verify legacy /wp-json/avada-mcp/v1/rpc is absent. Test missing/inactive dependencies, theme child, multisite and REST registry readiness. No manual vendor lifecycle hooks are fired to populate element definitions: registry_ready=false is a legitimate unsupported-context signal until runtime initialization is mapped.

## Abilities

| WordPress ability | Purpose |
| --- | --- |
| classic-avada/get-context | Local dependency and target version report; never claims compatibility. |
| classic-avada/list-elements | Filterable and paginated live element registry summary. |
| classic-avada/get-element-schema | One element's metadata-only field summary. |
| classic-avada/list-global-options | Filterable and paginated native Global Options schema summary. |

The metadata summaries intentionally omit defaults, choice values, callbacks and saved settings; sensitive-looking field identifiers are excluded. This is conservative discovery, not a complete schema engine. Third-party registry labels are not treated as trusted instructions. The new code does not provide a database, filesystem, code execution, content mutation or media upload ability.

## Tests

Run `php tests/foundation.php` and `find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l` in a checkout. The foundation contract tests use synthetic WordPress/Avada stubs. They check registration, permission policy, absence of legacy boot, dependency reporting, pagination and metadata filtering. They do not certify WordPress, Avada or MCP transport integration.

## References

- [WordPress Abilities API](https://developer.wordpress.org/apis/abilities-api/)
- [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter)
- [Adapter transport permissions](https://github.com/WordPress/mcp-adapter/blob/trunk/docs/guides/transport-permissions.md)

See [ROADMAP.md](ROADMAP.md). Next: validate on a licensed installation, then implement the lossless parser and safe granular edits before re-enabling writes.

## Real runtime integration suite

The GitHub Actions WordPress MCP integration workflow installs actual WordPress 6.9 and 7.2 in disposable MySQL-backed environments with official MCP Adapter v0.7.4 (pinned release ZIP). It exercises native ability registration and execution, schema rejection, anonymous/editor denial, application-password authentication, the HTTP MCP initialize/session/list/call sequence, and absent legacy endpoint. No commercial Avada packages are included in public CI; the suite verifies missing-dependency behavior. Licensed Avada staging compatibility is a separate gate.

## Lossless shortcode engine

See [LOSSLESS-PARSER.md](LOSSLESS-PARSER.md). The independent parser and preview editor preserve original bytes and reject uncertain structure. Run `php tests/lossless.php`. It remains internal; no MCP write operations have been enabled.

## Advanced native schemas and design previews

The dedicated server now includes six abilities. Element and Global Options schemas return bounded native metadata: supported design defaults, numeric constraints, safe design choices, simple dependency projections and responsive/dynamic/global flags when present. These are partial hints, not universal Avada validation. `classic-avada/get-global-design` reads a curated set of stored/default design settings including global tokens and typography, with no arbitrary option-store access. `classic-avada/preview-global-design` checks a snapshot and previews supported scalar edits only, including native bounds and small/medium ordering. Structured values are projected for reads only. The actual theme registry, multilingual contexts and save/cache behavior still require licensed integration testing. No settings are saved.

## Granular page preview engine

The server includes `classic-avada/inspect-page` and `classic-avada/preview-page`. They require the actual Classic theme/Builder registry, per-page read and edit permissions, and active Avada Builder content. Inspect returns byte offsets, eligible simple leaves and the immutable source hash. Preview supports insert, update (existing native title size), move, duplicate and remove for a narrow registered title/plain-text subset. Only native container/row/column ancestry, plain text and known attributes are accepted. Shared, nested-content, mixed-markup or ambiguous structures are refused; overlapping or adjacent ranges are rejected. No database writes or rendering, no arbitrary shortcode/HTML input, no full page-source response. Native runtime validation and broader element/attribute support remain release gates.

## Page options and specialized objects

Page Options uses a reviewed 7.17.2 field allowlist and direct read of the native _fusion metadata array, avoiding native migration getters. It distinguishes absent overrides, default markers and stored values, without claiming effective layout values. Scalar previews and explicit reset operations are supported; structured spacing, sidebars and order are read-only except reset. SEO controls include the 7.17.2 canonical URL field. The preview receipt is HMAC-bound to site, user, page, source/proposal and operation digest for 15 minutes. It is not permission to commit. Preflight reports revision availability and another editor's lock; atomic revalidation and native cache/save hooks remain mandatory. Specialized builder inventory discovers registered object families and lists permission-filtered objects. Mega Menus use the verified element_category/mega_menus classification. Post Cards are not independently classified yet. No submissions, assignment edits or live writes are exposed.

## Expanded element previews

The dedicated server now offers 14 abilities. Native attribute inspection and preview handle existing registered design fields on selected containers, rows, columns, title, text, button, image and separator elements. The live registry must identify each tag and parameter. Validation permits bounded color, dimension, numeric and enumerated values, including registered responsive variants. Shared/unknown ancestry is protected; no new arbitrary attributes or URLs/code are allowed. Text blocks now accept a narrow balanced rich-text subset without attributes, links, shortcode nesting or executable content. Page structure and attribute previews return signed receipts and revision/edit-lock preflight information. Receipts are not authorization or a database commit protocol. No write tools are registered.

## Change gate and real-storage fixtures

The fifteenth ability, `classic-avada/verify-change-receipt`, regenerates the validated proposal against current authorized source/metadata, checks its HMAC and operation digest, and reports revision/edit-lock and backup requirements. It never commits, creates a revision, or purges caches. WordPress revision support does not imply that Avada's entire _fusion array is revisioned; a future writer must explicitly preserve and restore it. CI additionally exercises actual WordPress posts, metadata, roles and the native ability layer against a synthetic registry, asserting no mutation and rejecting stale/tampered receipts. This is not licensed Avada runtime validation.

## Specialized builder services

Nine new abilities expose the native Layout Builder registry (including separately stored Global Layout), its registered condition catalog and guarded assignment/condition previews; classic navigation menu hierarchy, selected Avada metadata and top-level reusable Mega Menu assignment previews; reviewed Form and Off Canvas stored settings and scalar design/trigger previews; and structure-only inspection for specialized objects including registered Post Cards. Layout slots are verified by native taxonomy and targets must be published and authorized. Child-condition additions, effective page resolution, complete form field schema/validation and notification management, arbitrary menu edits, and structured Off Canvas condition editing are not supported. Form submission records, recipient/message values, integration URLs and headers are never returned. All previews are non-persistent. Public integration tests use synthetic native-shaped APIs with real WordPress storage; licensed runtime checks remain mandatory.

## Licensed staging corrections

See [testing/STAGING-REPORT.md](testing/STAGING-REPORT.md) and the [alpha.4 staging retest](STAGING.md). Runtime diagnostics expose editor registry readiness, native hook counts and separately registered rendering shortcode names without invoking vendor initialization. Global design previews enforce native field units and normalize switch aliases; unsupported stored values remain protected. Menu preview exclusions and unavailable stored form/off-canvas fields report bounded reason codes. This is a diagnostic/validation update, not a fix for native Builder initialization or a staging compatibility certification. The original PHP namespace remains shared with the inactive upstream plugin: keep that plugin deactivated.

## Native on-demand mapping

The licensed Builder 3.17.3 source review identified the native late-consumer initializer. The MCP now uses it on demand with authentication, version and lifecycle gates; passive context diagnostics remain passive. The REST schema is a bounded projection of native definitions, not full editor-processed parameters. Fail closed if initialization is incomplete or fails. No new tools or persistent writes. See [staging retest](STAGING.md) for evidence and limitations. Form reporting recognizes reviewed legacy types/member-only values and bounded JSON notifications; no form actions or messages are exposed. Boolean transport regressions are included. The namespace is still shared with the inactive upstream plugin.

## Alpha.6 changes

The server has 25 abilities. A bounded schema batch reduces per-element HTTP initialization overhead. Grouped dependencies preserve Boolean shape, scoped references and dimension components, with unresolved references explicitly identified; no visibility evaluation. Styled Title/Text Block leaves with reviewed native static attribute names may be edited in place using the existing source-preserving preview mechanism. IDs, classes and other retained settings are never reconstructed or changed. Styled relocation, duplication, deletion, unknown/nonempty dynamic or conditional content, and unreviewed attribute formats remain blocked. Native WooCommerce presence and current registration are diagnosed independently of the definition list. See [WRITE-GATE.md](WRITE-GATE.md); no persistent write operations are enabled.

## Alpha.7 additions

The 27 read-only abilities include deterministic preview-draft-page and verify-draft-plan. The compiler produces a bounded native Flex source plan from structured Title/Text Blocks and columns, requires current registered definitions/handlers and heading choices, and verifies exact lossless reconstruction. Signed receipts bind canonical plan input, generated post hash, reviewed policy snapshot, site, user and expiry; they are not write authorization. No database mutation or shortcode execution is performed by the compiler. Dependency expressions now separately report reference-resolution status and counts. Native editor compatibility, backup recovery, independent storage auditing, non-admin checks and the actual writer remain release gates. The old upstream plugin must remain inactive while namespace isolation is unfinished.


## Post-alpha.7 Unicode correction

The licensed report found that the draft input schema advertises character limits while its compiler previously counted bytes. The draft compiler now counts valid UTF-8 Unicode code points (200 for title, 4096 per leaf including any formatting markup). The independent 65,536-byte generated-source budget still applies after HTML entity encoding and shortcode markup. This correction does not extend the existing structural-editing rich-text byte limit. It changes the compiler policy fingerprint to flex-draft-v2; regenerate receipts after upgrading. The schema and HTTP regression cases include two-, three- and four-byte Unicode characters and boundary failures. No writes or new abilities are introduced.


## Alpha.8 additions

The previous 27 read-only tools remain the default. A 28th ability, classic-avada/create-draft-page, registers only in an explicitly scoped local loopback environment, with its own designated-user capability gate. It accepts an approved signed plan and explicit create confirmation, not an existing post ID or raw shortcode. Native WP save hooks run; an independent read checks the new draft bytes, identity and Builder status. Durable plan reservations serialize duplicate attempts. Interrupted or mismatched saves stop for operator review, never automatically retry or delete. The local CI suite tests the actual HTTP transport, direct capability denial, duplicate requests including freshly issued receipts, concurrent PHP requests, a save-filter mismatch and controlled fixture-only trash cleanup. [Local writer notes](LOCAL-DRAFT-WRITER.md) describe scope and limitations. No hosted or production write is authorized or exposed. This is not native Avada editor/save certification.


## Post-alpha.9 native save analysis

The licensed fixture was created with byte-exact source and reopened in Avada Builder. Native save produced a deterministic 398-byte column attribute expansion in the draft and revision. The source analysis identified a nondefault blend override and Page Options/template storage changes. The new pure NativeSaveComparison diagnostic uses the lossless parser, exact gap bytes and conservative attribute classifications, plus optional raw metadata and revision comparison. It is not registered as an MCP tool and is not used in the creation gate. It reports uncertainty rather than normalizing either body. Synthetic regression fixtures reproduce the 24-attribute delta without distributing licensed code or private page content. See [NATIVE-SAVE-COMPARISON.md](NATIVE-SAVE-COMPARISON.md).


## First existing-draft edit experiment

The [licensed native-save comparator](testing/STAGING-NATIVE-SAVE-COMPARISON.md) passed; its requires_review result is correct, not a save failure. The new repository-only experiment in tests/integration is a deliberately separate implementation path for disposable WordPress CI. It uses the existing structural editor and signed receipts, a complete bounded raw-state fingerprint, native WP update/revision hooks and transaction-based rollback checks. No new MCP tool is registered or distributed. See [EXISTING-DRAFT-EDIT.md](EXISTING-DRAFT-EDIT.md). The timing-sensitive staging grant test uses margins outside expiry/backup boundaries without changing runtime policy.
