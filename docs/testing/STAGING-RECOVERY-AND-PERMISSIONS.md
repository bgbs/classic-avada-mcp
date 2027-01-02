# Staging recovery and permission checks

**22 December 2026 UTC** · [Development branch at dbef154](https://github.com/bgbs/classic-avada-mcp/tree/dbef1540f43beb8b58b6539571369e32440c10bb) · [Write gate](../WRITE-GATE.md) · [Local draft writer](../LOCAL-DRAFT-WRITER.md)

**The latest Cloudways restore point was 21 December 2026 at 00:01:19 UTC.** The application panel described complete recovery of files and database. No recovery was attempted. The licensed editor comparison and authenticated limited-account denial are still open. Keep hosted writes disabled.

This follows the [independent storage audit at e2ec787](https://github.com/bgbs/classic-avada-mcp/blob/e2ec787c0bdec45a66e211b7a707140ac9239e8b/docs/testing/STAGING-ACCESS-REPORT.md). Its 15 comparisons across 51 rows per snapshot stand as previously recorded. No database audit or full alpha.7 retest was repeated.

## Cloudways evidence

In the authenticated Cloudways Flexible console, the application ID and **Domain Management → Primary** domain matched the designated staging application. Its **Backup and Restore** selector listed four UTC points. The newest was marked **Latest** and matched **Last Backup Date**. Reopening the panel after the domain check confirmed the same time. The next available point was 15 December at 18:20:38 UTC.

At approximately 06:00 UTC on 22 December the point was about 30 hours old and predated the storage audit. The selector showed dates without a per-file integrity report. Complete recovery is the provider’s documented option for these points. Restore success remains untested. Recheck the newest suitable point and the intervening changes before any approved fixture work. The local archives described in the previous report are separate evidence.

### Recovery procedure for a separately authorized incident

1. In Cloudways Flexible, match the server, application and primary domain to the private staging profile. Stop on a mismatch. Under **Application Management → Backup and Restore**, choose a known-good UTC point from before the incident. Identify which subsequent changes would be lost.
2. Only after separate recovery approval, use **Restore Application Now**, select **Complete Restore** for both web files and database, reconfirm the target and time, then use **Proceed**. A files-only or database-only restore would leave the other component at its current state. These steps follow the [Cloudways point-in-time recovery guide](https://support.cloudways.com/en/articles/5123320-how-to-do-a-point-in-time-restore-of-your-application).
3. Monitor completion, then verify the WordPress URLs, front page, active versions, Builder status, relevant settings and read-only MCP behavior against the expected baseline. Stop on discrepancies and review the provider's rollback option with the owner. It covers only the components restored.

The inspection stopped at the restore-point selector. No backup, restore or rollback action was started.

## Licensed editor comparison

**Pending native evidence.** Live staging reported MCP **0.4.0-alpha.7**, WordPress **7.2**, Avada **7.17.3**, Builder **3.17.3** and Core **5.17.3**. The six targeted MCP schemas matched the earlier field counts. All reported `rest_native_definition_projection` with `full_editor_processing_verified=false`. None establishes which controls the licensed editor actually shows.

| Element | Fields / responsive flags | Check in the native editor |
| --- | ---: | --- |
| Styled Title or Text Block | 48 / 4 and 20 / 6 | Compare Title `size` and `content_align`, or Text Block `text_color` and `content_alignment`, with the existing styling. |
| Container | 64 / 15 | Compare `min_height` and `padding_dimensions` at each breakpoint. Check conditional `border_color` visibility. |
| Column | 51 / 20 | Check responsive width (`type`) and `align_self` in its actual parent. Both require editor context. |
| Table | 26 / 2 | Compare the native table control, responsive mode, stacking breakpoint and cell padding. The projection reports an unknown type for `margin`. |
| Post Cards | 107 / 6 | Compare responsive columns and conditional controls. `autoplay_pause_button` resolves locally. `out_of_stock` remains incomplete and WooCommerce was absent. Record whether the editor hides or omits it. |

Use an approved capture from the same licensed build or obtain approval to open a designated disposable page. Match control identifiers, input types, defaults, choices, breakpoint overrides and conditional visibility. Record discrepancies and unavailable states without exporting content or proprietary code. A native control comparison does not establish save or reopen behavior.

No approved native editor capture or designated disposable page was available. No edit screen was opened, avoiding possible edit locks and autosaves.

## Authenticated limited-account denial

**Pending a separate identity.** Only one staging connection was configured. The [transport and read abilities](../../src/Foundation/AbilityRegistrar.php) require a logged-in user with `manage_options`. A valid Editor without that capability is the intended negative control.

1. Use a separately authorized limited profile. If one is unavailable, obtain approval for a temporary staging-only Editor, its application password and cleanup. Never reuse an administrator session.
2. On the same HTTPS origin, make a [WordPress self query](https://developer.wordpress.org/rest-api/reference/users/) with `GET /wp-json/wp/v2/users/me?context=edit&_fields=capabilities`. Require an authenticated HTTP 200 response with a capabilities object and confirm `manage_options` is absent or false. If the object is unavailable, the test is inconclusive. Retain only the outcome.
3. With the same credentials and a fresh session, send only MCP `initialize`. The [integration test](../../tests/integration/mcp_http_test.py) expects HTTP 401 or 403. Verify that the denial came from the application permission check. An expired password, an upstream challenge or an anonymous refusal is inconclusive. If initialization succeeds, flag the unexpected access and stop before calling tools.
4. For an approved temporary identity, revoke its application password and remove only that test account under the agreed cleanup scope. Verify cleanup.

No separately authorized limited profile was available. No account or application password was created. The live denial remains untested.

## Alpha.8 boundary

The connected staging inventory exposed 27 read-only tools, with no `create-draft-page`. Live context reported `write_tools_enabled=false`. The development branch contains alpha.8. Staging stayed on alpha.7, so the optional hosted alpha.8 Unicode boundary checks did not apply.

The [local writer gate](../../src/Foundation/DraftWriteGate.php) requires an explicit fixed site and user scope, a single local installation, matching loopback home and site URLs, and the designated administrator with page creation rights. Five local gate fixtures passed for absent opt-in, a hosted URL, staging, production and a limited Editor. Those are synthetic checks. The hosted hostname remains ineligible. A verified preview receipt cannot authorize a save, and there is no general rollback tool. Any future hosted fixture creation requires separate implementation and owner approval.
