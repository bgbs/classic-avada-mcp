# Classic Avada MCP

**0.4.0-beta.5 · Disposable development sites only**

Classic Avada MCP connects an MCP client to WordPress through the official WordPress MCP Adapter. The standard plugin exposes **27 read-only tools by default**. You can inspect the installed Builder registry, preview targeted changes and verify signed plans before deciding whether to proceed.

The beta ZIP excludes the existing-draft writer, licensed editor adapter, legacy REST server, media import tools, tests and commercial source. Installing it does not authorize edits to existing pages, publication or site-wide settings changes.

### Beta 5 native Flex layouts

- **New layout** — Set `layout` to `responsive` in `classic-avada-preview-draft-page`. Each container can set `widths.large`, `widths.medium` and `widths.small`. Supply one fraction per column in source order. Desktop fills one row. Tablet and phone may wrap onto complete rows. Omitted desktop widths are equal, tablet widths inherit, and phone columns stack. Choose from `1_1`, `1_2`, `1_3`, `2_3`, `1_4` and `3_4`. Use `classic-avada-verify-draft-plan` with the exact original plan and returned proof.
- **Existing column** — Find `accepts_native_insert` and `native_insert_elements` in `classic-avada-inspect-page`. Use `insert_element` with the original `column` offset and a `node` in `classic-avada-preview-page`. Supply `before` to insert before a direct child, or omit it to append. The same node format works in responsive plans.
- **Elements** — Choose Title, Text Block, Button, Alert or Separator. Buttons require a same-page anchor such as `#details`. A new plan must contain a matching container ID. For an existing page, verify that target in the rendered page. Separators have no content. Only Text Blocks accept the supported rich text subset.
- **Design** — Use a `design` list of up to 20 attribute and value pairs per container, column or element. For ordinary Title, Text Block and Button typography, the preview accepts a font size of 6–256 px, unitless line height of 0.5–4, letter spacing of −10 to 25 px, and native text transforms. Keep Button size presets separate from custom font size, line height and padding. Typography applies across breakpoints.
- **Limits** — Responsive layouts and native element insertion are previews only. The existing draft writer accepts its original layout grammar. Inline expressions containing braces are rejected in element content. No additional plugin or site-wide settings change is required.

See the [example plan and licensed Beta 5 results](https://github.com/bgbs/classic-avada-mcp/blob/development/avada-7.17.2/docs/testing/LICENSED-AVADA-BETA5.md).

### Design previews

Use `classic-avada-inspect-page` to find an element’s original byte offset and source hash. Pass the page ID and offset to `classic-avada-inspect-element-attributes`. Its `controls` list shows which design attributes can be added or replaced for that element. Use `classic-avada-preview-element-attributes` for up to 20 edits, then submit the original edits and receipt to `classic-avada-verify-change-receipt`.

- Omit `op` to replace an existing attribute. Specify `op: add` for an absent control. Responsive fields must be evidenced by the installed registry. Conditional controls may have no visible effect until their native conditions apply.
- Check `render_warning` on the control and `preflight.render_warnings` on the preview and receipt check. Builder 3.17.3 can capture a zero-width media query for responsive alignment. Verify the layout in a browser even when no warning appears.
- On eligible plain Title and Text Block bodies, use `op: bind` with `attribute: element_content` and `value: post_title`. Keep this the only edit on that element. The preview preserves the body and does not resolve the title.
- Existing bindings are protected. Selected native post title and ACF text references can be recognized without reading their values or returning field names. ACF is optional. Custom field editing and arbitrary dynamic expressions are excluded.

See the [licensed Beta 4 results](https://github.com/bgbs/classic-avada-mcp/blob/development/avada-7.17.2/docs/testing/LICENSED-AVADA-BETA4.md) for tested elements and limits. These previews do not save the page.

### Page verification

The standard plugin checks successful page and element inspections, their previews, Page Options reads and previews, and change receipt verification against a separate SQL read. On a mismatch it withholds the result and returns `classic_avada_unverified_page_read`. Stop and reconcile against independent storage. Do not reuse the preview or retry a save.

These checks require the normal WordPress MySQLi connection, native table names and a consistent view of the site database. Page Options verification accepts up to 1 MiB of serialized settings. No cache is flushed. A verified read describes one moment and grants no permission to edit. See the [licensed cache tests and limits](https://github.com/bgbs/classic-avada-mcp/blob/development/avada-7.17.2/docs/testing/LICENSED-CACHE-BETA3.md).

## What you can try

| Task | Starting tools | Limits |
| --- | --- | --- |
| Check dependencies | `classic-avada-get-context` | Reports detected versions and registry diagnostics. Version detection alone does not establish compatibility. |
| Discover elements | `classic-avada-list-elements`, `classic-avada-get-element-schema`, `classic-avada-get-element-schemas` | Schemas expose supported controls and hints. A missing registry or omitted parameter needs review. |
| Preview a page edit | `classic-avada-inspect-page`, `classic-avada-preview-page` | Uses the original document hash and byte offsets. Supported Title and Text Block operations include insert, replace, update, move, duplicate and remove. Styled elements and ambiguous markup have stricter limits. |
| Review design and metadata | `classic-avada-get-global-design`, `classic-avada-get-page-options`, `classic-avada-list-builder-families` | Selected settings, layouts, menus and specialized objects are inspectable. Available previews do not save settings or prove rendered output. |
| Plan a new draft | `classic-avada-preview-draft-page`, `classic-avada-verify-draft-plan` | Flex layouts with responsive columns and five native element types. A signed preview does not grant permission to write. |

Use the MCP client's tool list for the full inventory. The server requires a logged-in WordPress user with `manage_options`. Individual tools can require additional page or Builder capabilities.

## Install on an isolated site

1. Prepare a disposable single-site WordPress installation with WordPress 6.9 or later and PHP 8.1 or later. For the licensed editor workflow, install your own Avada Classic theme, Avada Builder and Avada Core. The observed reference versions are 7.17.3, 3.17.3 and 5.17.3 respectively.
2. Install and activate the [official WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter). Integration CI uses v0.7.4. The beta includes its own PHP class loader and needs no Composer installation at runtime.
3. Download the **classic-avada-mcp-plugin** artifact from the intended Foundation checks run. Extract the artifact once. Verify the enclosed ZIP using the accompanying SHA-256 file. In WordPress, open **Plugins → Add Plugin → Upload Plugin**, select **classic-avada-mcp-0.4.0-beta.5.zip** and activate it. The outer GitHub artifact is only a download container.
4. Connect your MCP client to the dedicated endpoint `/wp-json/mcp/classic-avada` at the WordPress site origin. For plain permalinks use `/?rest_route=/mcp/classic-avada`. Use WordPress authentication appropriate for your client, such as an Application Password over HTTPS. Keep credentials out of URLs, prompts, logs and source control.
5. Initialize the session and call `tools/list`. With the default configuration expect 27 tools, all read-only. Call `classic-avada-get-context` with `{}`. Check the actual versions, active dependencies, `write_tools_enabled: false` and `draft_write_scope: closed` before testing previews. Stop and inspect the site's configuration if an unexpected write tool appears.

The old standalone `/wp-json/avada-mcp/v1/rpc` endpoint and its bearer token are disabled.

## Write boundaries and licensed editor work

The standard ZIP retains one **default-closed** experiment for creating a new unpublished page. A separately configured [local disposable scope](https://github.com/bgbs/classic-avada-mcp/blob/development/avada-7.17.2/docs/LOCAL-DRAFT-WRITER.md) or [single-plan staging grant](https://github.com/bgbs/classic-avada-mcp/blob/development/avada-7.17.2/docs/STAGING-DRAFT-GRANT.md) can expose that additional tool. It requires a designated administrator, a verified plan and explicit confirmation. Leave both scopes unset during ordinary preview work. There is no unrestricted write switch. If the outcome of a save is uncertain, inspect stored state before doing anything else.

Beta 5 retains the [separate local companion](https://github.com/bgbs/classic-avada-mcp/tree/development/avada-7.17.2/lab/licensed) for editing explicitly selected, owned test drafts and reviewing encrypted recovery copies. It requires a pinned, disposable loopback site. Build it separately with `python3 -I tools/package.py --local-editor`. The standard CI download contains only the main plugin. Leave the companion off hosted sites. The [licensed editor integration plan](https://github.com/bgbs/classic-avada-mcp/blob/development/avada-7.17.2/docs/LICENSED-EDITOR-INTEGRATION.md) describes the isolation and acceptance criteria. The [native runtime report](https://github.com/bgbs/classic-avada-mcp/blob/development/avada-7.17.2/docs/testing/LICENSED-EDITOR-RUNTIME.md) documents observed editor behavior, including metadata migration on opening a page, parent saves during Preview and delayed clearing of unsaved-change flags. Do not rely on native editor navigation as proof of a successful save.

## Build and check a checkout

Run these commands from the repository root with PHP and Python 3 available.

```sh
php tests/foundation.php
php tests/structural.php
python3 -I tools/package.py
cd dist
shasum -a 256 -c classic-avada-mcp-0.4.0-beta.5.zip.sha256
```

The packaging script uses an explicit list of runtime files and verifies the archive before emitting it. The WordPress integration workflow builds and installs the same package format on disposable WordPress 6.9 and 7.2 sites. Public CI uses synthetic Avada fixtures. Licensed runtime verification runs separately.

## License

MIT. This project retains the upstream [avada-mcp](https://github.com/gerardaskes2/avada-mcp) attribution. See [LICENSE](LICENSE). Commercial Avada components are supplied separately under their own licenses.
