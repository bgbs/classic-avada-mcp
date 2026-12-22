# Staging access and independent storage audit

**22 December 2026 UTC · [Development baseline](https://github.com/bgbs/classic-avada-mcp/tree/dee1ad4175f23d99bd99cd8c4b93d4a132f63044) · [Access procedure](../STAGING-ACCESS.md) · [Write gate](../WRITE-GATE.md)**

**SSH, WP-CLI and scoped storage checks passed. Keep persistent writes disabled.** All 15 comparisons matched across 51 stored rows per snapshot, including 36 revisions. No page matched the proposed draft title at either boundary. Native editor parity, a live limited-account denial and proven recovery remain open.

## Access and application identity

On 21 December the owner reported successful MacBook access. This run independently confirmed it on the local Apple silicon MacBook Pro. The old identity issue in the [alpha.7 report](STAGING-ALPHA7.md) no longer blocks this route.

- The owner-provided alias resolved to the intended server. Its single configured identity was present, owned by the local user and mode `0600`. The host key matched the hosting project's existing pin. A dedicated local profile and staging check select the alias, enforce strict host verification and identity isolation, and disable forwarding and host-key updates. The shared launcher and other applications were left alone.
- Initially SSH reported `Permission denied (publickey,password).` The server accepted the public key, but the local agent had no loaded identities and the client reported `Passphrase not found in the keychain.` After the owner confirmed the temporary unlock command succeeded, noninteractive SSH and the new staging check both succeeded. Future sessions may require another local unlock. No credential or host-trust change was needed.
- The Cloudways application link and **Primary** domain matched the designated HTTPS origin. Hosting routing metadata identified exactly one WordPress root. The public REST index returned HTTP 401. Before using WP-CLI or SQL, the existing authenticated connection returned HTTP 200 and matching WordPress home and site URLs. Both stored URL rows subsequently matched after normalizing a trailing slash.
- WP-CLI **3.0.1** reported WordPress **7.2**. The authenticated MCP context agreed and reported **0.4.0-alpha.7**, PHP **8.4.29**, Avada **7.17.3**, Builder **3.17.3** and Core **5.17.3**. PHP was 8.4.28 in the earlier run. `write_tools_enabled=false`.

## Independent storage comparison

Two snapshots bracketed targeted MCP checks from **05:37:39 to 05:38:54 UTC** on the database clock. Each used a separate WP-CLI database connection to MariaDB 10.11.20. All three selected tables used InnoDB. The audit used repeatable read, a session-local read-only setting, `START TRANSACTION READ ONLY` and an explicit rollback. No transaction stayed open across the previews.

During setup a combined aggregate check returned a read-only flag of `0`. That result was discarded. Both accepted snapshots independently reported `@@SESSION.tx_read_only=1` and `@@in_transaction=1` before and after the reads, both origin rows matched and the transaction flag returned to zero after rollback. The individual queries also required both active flags.

For each group the database hashed the selected standard row columns with SHA-256 using byte encoding and a distinct null marker. It hashed the row digests in primary-key order. The comparison checked counts, digest lengths and equality privately, rejecting groups over 500 rows or truncated digest lists. Empty groups were counted explicitly.

| Selected storage | Before | After | Digest comparison |
| --- | ---: | ---: | --- |
| Published front page | 1 | 1 | Equal |
| Revisions of that page | 36 | 36 | Equal |
| Pages matching the synthetic plan title | 0 | 0 | Empty at both boundaries |
| Page `_fusion` | 1 | 1 | Equal |
| Page `fusion_builder_status` | 1 | 1 | Equal |
| Page `_wp_page_template` | 1 | 1 | Equal |
| Page `_edit_lock` bookkeeping | 1 | 1 | Equal |
| `fusion_options` including matching locale variants | 1 | 1 | Equal |
| `fusion_builder_settings` | 1 | 1 | Equal |
| `fusion_tb_layout_default` | 1 | 1 | Equal |
| Front page, posts page and display mode options | 3 | 3 | Equal |
| Selected published Form and its `_fusion` row | 1 + 1 | 1 + 1 | Both equal |
| Selected published Off Canvas object and its `_fusion` row | 1 + 1 | 1 + 1 | Both equal |

The last two lines cover four comparisons. No submissions, authentication records, sessions, cache or transient rows were inspected. Authentication and cache bookkeeping can occur independently of content changes. This evidence covers the selected committed state at two instants. It cannot rule out transient writes, intervening changes that were reversed, or changes elsewhere in the database.

### Calls inside the comparison window

| Read-only operation | Observed result |
| --- | --- |
| [Guide example](../STAGING.md#alpha7-deterministic-native-draft-planning) and signed plan verification | 645 bytes, matching source hash on verification, `verified=true`, `persisted=false`, `write_supported=false` |
| Styled Title text replacement | 13 preserved attribute names on the target, distinct proposed hash and verified structure receipt |
| Container `border_style` | Existing supported attribute, distinct proposed hash and verified attribute receipt |
| Page Options `display_header` | One proposed change, distinct hash and verified options receipt. No active editor lock blocked the check |
| Global Design `site_width`, Form `label_position`, Off Canvas `close_on_esc` | One proposed change per preview, each with `persisted=false` |

The run also read the context, page index, attribute details, relevant setting snapshots and six native schema projections. It did not repeat the full alpha.7 suite or exercise any save path.

## Backup availability and recovery

The verified application's Cloudways **Backup and Restore** panel described file and database coverage. Its controls were initially disabled, and the panel went into the background before a dated restore point could be confirmed. Provider restore-point availability and freshness remain unverified.

The latest local UpdraftPlus set with all five observed components had a last file modification time of **17 December 2026 21:44 UTC**. It included database, plugins, themes, uploads and other files. A second such set was present from **17 December 06:08 UTC**. The newer **18 December 15:09 UTC** set was database-only. These are file timestamps. ZIP directory metadata, gzip headers and trailers, nonzero sizes and part numbering passed structural checks. No archive was extracted. The checks did not inspect database contents inside the backup, validate every archive member or test restoration. The local sets alone do not establish current full application coverage.

**Recovery procedure for a separately authorized incident**

1. In Cloudways Flexible, select the designated staging application. Reconfirm the server, application and primary domain against the private hosting profile. Stop on any mismatch.
2. Open **Application Management → Backup and Restore**. Check the available UTC restore points and choose the last known-good point before the change. Confirm coverage of both web files and database and account for any work since that time.
3. Only with separate recovery approval, choose **Restore Application Now → Complete Restore** for a coordinated files-and-database recovery. Review the target and scope again before **Proceed**. [Cloudways documents the restore and rollback controls](https://support.cloudways.com/en/articles/5123320-how-to-do-a-point-in-time-restore-of-your-application).
4. After completion, recheck the application URLs, versions, front page, Builder metadata and relevant options against the known-good baseline. If verification fails, stop and assess the provider's rollback option with the owner before taking further action.

No backup, restore or rollback was initiated. Recheck a fresh, usable recovery point before any future fixture write.

## Remaining access prerequisites

**Native editor.** Each requested schema reported `rest_native_definition_projection` and `full_editor_processing_verified=false`. The following counts provide a baseline for an authorized comparison.

| Element | Projected fields | Marked responsive |
| --- | ---: | ---: |
| Title | 48 | 4 |
| Text Block | 20 | 6 |
| Container | 64 | 15 |
| Column | 51 | 20 |
| Table | 26 | 2 |
| Post Cards | 107 | 6 |

Container `border_color` and Post Cards `autoplay_pause_button` reported `local_references_resolved`. Column `align_self` reported `requires_editor_context`. Post Cards `out_of_stock` remains `incomplete`. No approved native editor capture was available. Opening an edit screen can create a lock, so no editor was opened. Compare the styled Title or Text Block, container and column breakpoints, Table, Post Cards and conditional visibility against an approved same-build capture or a separately authorized disposable editor session.

**Limited account.** Only one staging MCP profile was configured. No separately authorized non-admin profile was available. The plugin requires a signed-in user with `manage_options`. Local `registry-init.php` Editor and anonymous fixtures passed their denial checks. The public HTTP 401 and those fixtures do not establish live authenticated denial. In a separately approved session, confirm an existing limited identity is valid and lacks that capability, then check denial at MCP initialization or context discovery. If none is provided, obtain explicit approval for a disposable test identity before provisioning one.

No account was created or impersonated. The operator made no changes to website content, credentials, server settings or other applications. Persistent MCP writes remain disabled. The remaining [write prerequisites](../WRITE-GATE.md) and explicit fixture authorization still apply.
