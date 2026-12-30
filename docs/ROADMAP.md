# Classic Avada MCP roadmap

Status: engineering plan; no new runtime compatibility claims yet.

## Baseline

Upstream is gerardaskes2/avada-mcp v0.3.0, commit 424cc624af4f223ce56ff8a7b95fc8073060d708 (June 10, 2026), MIT license. Retain attribution and history. Existing tools discover elements and schemas, list/read/create/update pages, and list/import media. Existing transport is a standalone Streamable HTTP server.

Target Avada Classic 7.17.2, Builder 3.17.2, Core 5.17.2. Theme version and changelog reviewed; standalone Builder/Core and a licensed runtime are still required. Keep commercial packages and private engineering reference out of public Git and CI.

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
- [ ] Add test harness, lint, dependency detection, read-only context and adapter integration.
- [ ] Replace coarse bearer authorization with identity-based permissions and safe media imports.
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
- [ ] Package an installable plugin ZIP; retain MIT notice and exclude vendor packages, secrets and production data.

## Release gates

Public CI uses synthetic fixtures; licensed runtime tests use a private test environment. Do not deploy the upstream fork or development changes to production merely because smoke tests pass. Do not commit Avada commercial files or customer data to this public repository.

## Next tasks

1. Obtain matching Builder/Core source through authorized channels.
2. Map element registration, specialized post types, settings, persistence and native validation.
3. Start test harness and read-only runtime context, then adapter integration.
4. Repair parser and serializer before enabling broader write capabilities.

## Current development checkpoint

The development branch implements read-only native MCP transport, lossless tokenization, constrained schema discovery, global design and Page Options previews, guarded element attributes and simple structural/rich-text previews, specialized object discovery, signed receipts and revalidation. The pending release gates remain licensed Avada runtime validation, broader native field/element coverage, specialized builder settings and assignments, and actual race-safe persistence with backup/rollback and native cache hooks. No production write support is enabled.


The first licensed draft creation, native reopen/save and read-only comparison have now passed their scoped checks. The existing-draft editing experiment starts with one in-place Title/Text replacement in disposable WordPress CI, not unrestricted page rewriting. See [EXISTING-DRAFT-EDIT.md](EXISTING-DRAFT-EDIT.md). Published pages, shared elements, site-wide configuration and hosted existing-page writes remain out of scope.
