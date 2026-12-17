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
