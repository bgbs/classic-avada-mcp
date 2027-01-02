# Classic Avada MCP Local Editor · Beta 3

This optional companion supports a short list of owned, unpublished test drafts on a **dedicated disposable loopback site**. The [standard download](../../README.md) excludes this editor and its storage engine. Neither activating the standard ZIP nor activating both ZIPs grants edit permission. Do not install the companion on a hosted site.

## Isolate the installation

Use a new WordPress 7.2 single site, fresh salts, synthetic users and data, private InnoDB database and no external object cache. Start PHP with `php -d opcache.enable=0 -S 127.0.0.1:PORT -t /absolute/document-root`. Verify that the server runtime has no active OPcache. The CLI setting alone does not disable it on the development server. Use the development server on `127.0.0.1` with an unused port above 1023. Set the WordPress environment to `local`. Set both `WP_HOME` and `WP_SITEURL` and both stored origins to the same exact loopback origin, including the port. Do not share the port or proxy the site. Block outbound browser requests, HTTP and mail. Disable cron. Keep the repository, configuration, generation file, keys and private test controls outside the document root.

Use unmodified Avada 7.17.3 as the parent theme. The only active regular plugins during editing must be Builder 3.17.3, Core 5.17.3, official MCP Adapter 0.7.4, Classic Avada MCP Beta 3 and this same-version companion. The [41 reviewed hashes](reviewed.json) cover selected files under the theme (`T/`), Builder (`B/`), Core (`C/`) and WordPress. Verify the full installation separately. An unknown build needs its own review. Unreviewed MU plugins, database hooks, external services or shared caches can violate the transaction assumptions.

## Build separately and provision

Run from a private checkout. The CI artifact contains only the standard plugin.

```sh
python3 -I tools/package.py
python3 -I tools/package.py --local-editor
(cd dist && shasum -a 256 -c *-0.4.0-beta.3.zip.sha256)
```

1. Install the standard ZIP first. With all scopes absent, verify 27 read-only tools, `draft_write_scope=closed` and no local editor endpoint.
2. For fresh fixtures only, use the [separate creation procedure](../../docs/LOCAL-DRAFT-WRITER.md) with the designated administrator in an isolated provisioning process. Use distinct signed, confirmed plans consisting of one Flex container, two equal responsive columns and plain Title and Text Block elements. Independently verify author, draft status, active Builder, source and completed creation ledger. Close the creation scope before editing. Keep an unrelated sentinel outside the selection.
3. Prime each synthetic draft once using its native backend Save Draft before enabling the companion. Compare the native serialization, revision, `_fusion`, `fusion_builder_status=active` and `_wp_page_template=100-width.php`. Stop on unreviewed differences. Use normal native exit and check for any remaining lock. Never force removal.
4. For each newly provisioned ID only, require success from `add_option('_classic_avada_edit_version_' . $id, '1', '', false)` once via a private local WordPress CLI bootstrap. Never reset an existing row. The engine requires the original creation record, even for an administrator. Do not retrofit markers onto arbitrary pages.
5. Run `python3 -I tests/integration/editor-generation.py init /absolute/private/generation` using a fresh private path outside the web root, database and every backup. Require a single regular file with mode 0600. Quiesce writers and use the same command with `rotate` on the same locked file following a simulated restore, before allowing requests. Restore detection is an operator procedure.
6. Install and activate `classic-avada-mcp-local-editor-0.4.0-beta.3.zip` as a regular plugin. Check the default closed state again. Do not load a CI fixture, an old MU adapter or the repository as a plugin.
7. With all editing sessions closed, add the following definition only in that disposable site's private configuration. Substitute its actual administrator, blog, file and verified draft IDs. Use a strictly increasing list of one to eight positive integers. Leave both draft creation scopes undefined.

```php
define('CLASSIC_AVADA_MCP_LOCAL_EDIT_SCOPE', [
    'home' => WP_HOME,
    'siteurl' => WP_SITEURL,
    'blog_id' => 1,
    'user_id' => 1,
    'page_ids' => [4, 5],
    'generation_file' => '/absolute/private/generation',
]);
```

This control is specific to an unproxied PHP development server. An invalid runtime or scope can refuse requests. To close the companion, quiesce in-flight requests, stop the development server, remove the definition and restart. Check for an absent endpoint before deactivating. While active with the scope removed, the companion refuses old tagged submissions. Close every editor tab before uninstalling or deactivating it. The editor is deliberately restrictive across this isolated installation. Do not use it as an access-control layer for an ordinary website.

## Check the editor

The standard endpoint must still list exactly 27 read-only tools. Use the [private local client](../../tests/licensed/README.md) with the separate `/?rest_route=/mcp/classic-avada-lab` endpoint. Each proof targets a single draft. Preview, compare the actual source and intended result, then explicitly confirm apply or revert. A proof lasts at most 15 minutes and binds the user, site, complete page selection, generation, version and selected storage. Any lock blocks MCP, including an expired or same-user lock. An edit on one selected page does not authorize a different page.

Use the canonical backend URL or `/?page_id=ID&fb-edit=1` on the loopback site. Wait for the Local draft panel. Use one settled text change at a time. The backend holds Page Options fixed. Live allows the reviewed layout field. Save Draft, saved Preview and transitions can persist a draft. A verified save consumes the session. Reopen for another change. Autosaves and independent template writes are blocked. The companion does not support publication, arbitrary attributes, unrelated plugins or direct database writers.

[Optional encrypted recovery](RECOVERY.md) requires a separately retained key. It is off by default. If a response is lost or a conflict occurs, keep the tab open, export privately and compare the stored page, metadata and revisions independently. Never automatically retry. Review recovered work manually. Do not assume the newest visible tab or an exported copy reflects storage.

Finish by closing the local scope and deactivating the companion. Verify default discovery again, compare the protected records, stop all local workers and delete only the disposable installation, database, proofs, private profile, keys and test copies. Preserve licensed originals.
