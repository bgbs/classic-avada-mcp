# Classic Avada MCP roadmap

**Current milestone — 0.4.0-beta.2** · [Installation and beta limits](../README.md) · [Licensed local results](testing/LICENSED-EDITOR-BETA2.md)

The [hosted edit rehearsal](testing/HOSTED-EDIT-REHEARSAL.md) and [read-only preflight](HOSTED-PREFLIGHT.md) are repository tools. Hosted editing remains closed.

The versioned stages below describe the larger project. Some later-stage previews are already available in this beta. Existing-page editing is available only in the separate local companion on selected disposable drafts.

## Baseline

Upstream is gerardaskes2/avada-mcp v0.3.0, commit 424cc624af4f223ce56ff8a7b95fc8073060d708 (June 10, 2026), MIT license. Retain attribution and history. Existing tools discover elements and schemas, list/read/create/update pages, and list/import media. Existing transport is a standalone Streamable HTTP server.

The initial target was Avada Classic 7.17.2, Builder 3.17.2 and Core 5.17.2. The licensed local beta test used 7.17.3, 3.17.3 and 5.17.3. Keep commercial packages and private engineering reference out of public Git and CI.

## Architecture

Separate domain services from transport; expose curated operations through the native WordPress Abilities API and official MCP Adapter on WordPress 6.9+. Keep legacy contracts where safe; do not enable two write-capable endpoints by default. Require authenticated WordPress identities, per-tool and per-object permissions, Avada role checks, opt-in writes, explicit publishing, bounded validated arguments, and redacted audit events. Disable unrestricted filesystem imports and arbitrary code execution.

## Candidate integration points

These are initial static observations, not stable public API guarantees.

| Area | Candidate native interface |
| --- | --- |
| Global option schemas | Avada_Options::get_option_fields() |
| Global settings | Fusion_Settings and Avada option name/language context |
| Page options | Avada metabox definitions, context-specific tabs |
| Metadata | Fusion_Data_PostMeta; preserve unrelated values and inheritance |
| Global colors and type | AWB_Global_Colors, AWB_Global_Typography |
| Responsive | Native small/medium/large controls and configurable breakpoints |
| Menu options | Avada mega menu field definitions and native save behavior |
| Form, off canvas, layout sections | Context-specific metaboxes; standalone plugin review needed |
| Cache | Fusion_Cache; investigate targeted invalidation |
| Version | Avada::get_theme_version() |

Check initialization order, REST context, third-party registries, multilingual support, defaults and overrides. Some native metadata reads can migrate old data; truly read-only tools must avoid incidental writes.

## Recent compatibility targets

- 7.16: categories/recent activity, pricing tables, tabs, testimonials, ACF dynamic data.
- 7.17: native lightbox, structured tables with merged cells and responsive modes, rich text form field, revised FAQ/toggles, nested row conditions and styling, taxonomy-driven form choices, layout custom code fields.
- 7.17.2: background effects, edge bleed, fractional Post Card columns, table links, review schema, decorative images, accessibility controls, canonical URLs and archive indexing.
- Dynamic discovery may already expose simple fields; editor-only and structured data behavior must be tested individually. Preserve unknown settings and legacy fields.

## Release stages

### 0.4 — Secure foundation
- [x] Add test harness, lint, dependency detection, read-only context and adapter integration.
- [x] Replace the old bearer endpoint with the official adapter and identity-based permissions.
- [ ] Review a separate safe import workflow before enabling any media tools.
- [ ] Validate schema, private content access, role boundaries, disabled writes and errors.
- [ ] Document transport migration and remote authentication requirements.

### 0.5 — Lossless parsing and live schemas
- [ ] Preserve text, HTML, unknown tags, escaped/self-closing tags, nested elements, quoting and raw spans.
- [ ] Require byte-identical no-op round trips; reject ambiguous edits safely.
- [ ] Expose option dependencies, structured defaults, responsive variants, dynamic sources, allowed children and contextual elements.
- [ ] Test recent elements against licensed Builder and Core.

### 0.6 — Granular page editing
- [ ] Find, insert, patch, move and remove elements with batch operations.
- [ ] Validate hierarchy and values; support dry runs, revisions, rollback and stale-content detection.
- [ ] Confirm backend and live editor reopen/save without unintended changes.

### 0.7 — Global design and page options
- [ ] Scoped schema/read/patch tools for global settings, page overrides, colors, typography and native responsive options.
- [ ] Protect credentials and sensitive fields; preserve inheritance, unknown values and language context.
- [ ] Test native save hooks, rollback and CSS/cache refresh.

### 0.8 — Specialized builders
- [ ] Layouts and assignments, layout sections, Mega Menus, Off Canvas, Forms, Post Cards and library/global elements.
- [ ] Separate instance edits from shared definitions and form definition access from submission access.
- [ ] Recognize custom code but prohibit ordinary design tools from writing executable code.

### 0.9 — Integrations and diagnostics
- [ ] ACF, dynamic content, conditions, scoped cache controls and safe diagnostics.
- [ ] Runtime schema diff reports after updates; unsupported mutations remain disabled.

### 1.0 — Distribution
- [ ] Licensed staging integration tests across supported PHP, WordPress and Classic versions.
- [ ] Verify MCP handshake, discovery, no-op round trips, editor interoperability, rendering, permission failures and rollback.
- [ ] Document supported/partial/unsupported features, installation, authentication and migration.
- [x] Package an installable plugin ZIP with the MIT notice. Exclude commercial packages, secrets, lab tooling and production data.

## Release gates

Public CI uses synthetic fixtures; licensed runtime tests use a private test environment. Do not deploy the upstream fork or development changes to production merely because smoke tests pass. Do not commit Avada commercial files or customer data to this public repository.

## After the local preview beta

1. Repeat the guarded workflow across supported licensed versions and with multiple PHP workers. Inspect the native revision, cache and autosave paths, including other users and reconnects.
2. Verify durable private recovery, explicit reconciliation, restore-generation handling and recovery capacity before considering a hosted editing gate.
3. Expand native element, design and specialized builder coverage with measured storage and rendering evidence.
4. Keep hosted editing, publishing, media imports, shared definitions and global settings changes closed pending separate review and authorization. See [the write gate](WRITE-GATE.md).
