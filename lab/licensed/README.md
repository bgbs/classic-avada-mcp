# Disposable licensed editor lab

This directory contains the optional **repository-only** integration for one synthetic draft. The [beta ZIP](../../README.md) excludes the entire lab. Use the ZIP by itself for read-only inspection and previews. See the [measured results and limits](../../docs/testing/LICENSED-EDITOR-BETA.md) before running the experiment.

## Isolation

Use a private checkout outside the document root. Create an empty disposable WordPress 7.2 site with a fresh database, its own salts, local users, InnoDB tables and no external object cache. Bind PHP's development server to `127.0.0.1` on an unused high port. Keep both origin constants and the stored origins identical, including that port. No proxy, port sharing, public listeners, production credentials, domain clones, SMTP, external HTTP, scheduled jobs or third-party extensions. Deny outbound requests from the test browser as well.

Use unmodified licensed Avada 7.17.3 as the active parent theme, Builder 3.17.3, Core 5.17.3, the official MCP Adapter 0.7.4 and the Classic Avada MCP beta ZIP. Only these four regular plugins should be active. Confirm the 41 entries in [reviewed.json](reviewed.json) match the actual runtime. `T/`, `B/` and `C/` refer to the commercial theme, Builder and Core roots. The other paths are relative to WordPress. A mismatch closes the gate. Review a different runtime separately before changing the manifest.

## Provision one page

1. First verify the standard endpoint with both write scopes absent. Expect 27 read-only tools, `draft_write_scope=closed` and no lab server.
2. Configure only the [explicit local scope](../../docs/LOCAL-DRAFT-WRITER.md) for the designated administrator. Use WordPress environment type `local`. Define `WP_HOME` and `WP_SITEURL` as the exact loopback origin. The four local scope entries are `home`, `siteurl`, integer `blog_id` and integer `user_id`. This temporarily makes the standard creation tool available as well. Never define a staging grant.
3. Use an approved signed draft plan with one Flex container, two equal columns that stack on small screens and a plain Title and Text Block in each. Verify its new ID, status, author, active Builder metadata and completed creation record from storage. Use only a newly created page. Leave the separate sentinel page untouched.
4. Before loading the adapter, use the native backend on that disposable draft to establish the initial serialized form. Check its revision, `_fusion` options, `fusion_builder_status=active` and `_wp_page_template=100-width.php`. Stop on any unreviewed difference. The guard never initializes or repairs an arbitrary existing page.
5. For this new fixture only, use WordPress `add_option('_classic_avada_ci_edit_version_' . $id, '1', '', 'no')` once in the private provisioning script. Require success. Never reset or overwrite an existing version.
6. In a private directory outside the web root run `python3 -I tests/integration/editor-generation.py init /absolute/private/generation` from the repository. Use a new file owned by the server user with mode 0600. Set the PHP process environment variable `MCP_CI_GENERATION_FILE` to its canonical path. Exclude it from every restore. Quiesce writes and rotate the same locked file before resuming after any simulated restore.
7. Set `CLASSIC_AVADA_MCP_LICENSED_LAB` to the new positive integer ID in the disposable server's private configuration. A private MU loader may now require the absolute path to `lab/licensed/bootstrap.php`. Do not copy this checkout to the web root, load the synthetic CI plugin or modify a vendor script. These hooks deliberately restrict normal editing on this dedicated installation.

## Exercise and recover

Open the canonical admin edit URL or `/?page_id=ID&fb-edit=1` as the designated owner. Use the **Local draft** panel only after it reports readiness. Test a text change, Save Draft, saved Preview, Save & open Live, Live Save and Save & exit. Backend Page Options are fixed. Live supports the layout field only. A verified save consumes the session. Reopen to get a new baseline. Other forms, publishing, independent template changes and autosaves are outside the supported paths.

Use the [local Playwright client](../../tests/licensed/README.md) for the separate `/?rest_route=/mcp/classic-avada-lab` endpoint. It provides signed structural preview, explicit apply and exact signed revert on that fixture. The 15-minute proof is bound to the actual version, content, metadata, revisions, user, site and external generation. Any lock row blocks MCP, including the owner's or an expired one. Only proceed after an ordinary native exit and an independent check that the lock is gone. Do not delete or bypass a lock.

On a conflict or unknown outcome, **keep the tab open**. Use **Export**, copy the recovery JSON to a private location and open **Review stored draft** in a separate tab. Compare the database and revisions before deciding which edits remain. Never resubmit an ambiguous request. The adapter provides no automatic merge, durable storage or replay. Exported text may be private.

Finish by disabling the loader and removing both local opt-ins. Recheck the default tool inventory and compare independent storage snapshots. Close the browser, stop the isolated services and delete their private data, signed proofs and any temporary licensed copies. Keep only sanitized results.
