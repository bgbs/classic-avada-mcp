# Staging access report — connection handoff

**Status: partial / awaiting MacBook execution. Write gate remains closed.**

## Connection and scope

On 21 December 2026, the owner reported successful authentication to BevyWeb Cloudways using the MacBook-local SSH alias `bevyweb-macbook` and authorized its use for the designated Classic Avada staging application. This supersedes the previously missing SSH identity described in [the alpha.7 report](STAGING-ALPHA7.md). The existing application URL and credentials remain in the owner's local hosting configuration.

The shared [staging access runbook](../STAGING-ACCESS.md) now records the replacement alias. The checked Git development tree contains no operational SSH launcher or hosting connection configuration. The current GitHub-connected execution environment is isolated from the MacBook: it is Linux, has no local SSH configuration or SSH client, and does not mount the MacBook hosting project. No callable Cloudways/SSH connector was available. Consequently the actual local hosting configuration was **not** changed, and no authenticated server probe was attempted from this environment. The owner's successful authentication report is not an independently observed server result.

## Verification status

| Check | Result |
| --- | --- |
| Replacement SSH alias | Owner-reported authenticated on MacBook; documented in runbook |
| Local operational hosting configuration | Pending update and verification on MacBook |
| Exact staging application and WordPress home/site URLs | Pending independent server confirmation |
| WP-CLI installation and read-only access | Not tested |
| Application-scoped recent recoverable backup | Not verified |
| Target-specific recovery procedure | Not verified; no restore attempted |
| Independent database checks before/after MCP previews | Not performed |
| Native editor comparison and separate limited identity | Still unverified |
| Persistent MCP writes | Remain disabled; no authorization to create a draft |

The last licensed alpha.7 report verified 27 read-only abilities and 16/16 matching MCP-visible saved-state comparisons. Those observations do not constitute independent database checks or confirm current backup availability.

## Pending local execution

Run the [access procedure](../STAGING-ACCESS.md) using the authorized MacBook session:

1. Update the existing target-specific hosting launcher/configuration to select the owner-provided alias, keeping all identity and host-key verification controls. Record only the sanitized outcome of the authenticated probe.
2. Identify the designated application using authorized hosting metadata. Match the exact requested staging URL against the installed WordPress home/site URL before any database access. Report WP-CLI availability and versions; do not browse other application contents or enumerate their databases.
3. Verify a recent application-scoped backup and the documented restore workflow in the authorized Cloudways interface. Record only availability, timestamp, scope, limitations and recovery steps. Do not initiate backup creation or restoration, and distinguish reported availability from proven restore usability.
4. Perform independent, bounded read-only SQL checks against the identified staging database. Use a read-only transaction for each snapshot; privately compare row counts and deterministic hashes of the selected page, revisions, relevant Builder metadata, relevant Global/Builder Options and selected specialized metadata before and after existing preview/receipt calls. Keep raw rows, credentials, private paths, secrets and digests out of the public report. Do not use writes, schema changes, privileged operations or unbounded dumps. Report scope, equality and limitations; identify expected authentication/cache bookkeeping separately. Do not claim absence of transient writes or database-wide proof.
5. Verify limited-account denial and native editor comparison only where existing authorized access permits non-mutating checks. Record unavailable checks rather than creating accounts or opening a lock-producing edit session without approval.

Update this report on the development branch with actual observed results and exact sanitized errors, retaining the distinction between the owner's initial report and the independently verified outcome.

## Safety

Only repository documentation was changed in this handoff. No staging content, metadata, database, credentials, host trust, server settings or other applications were modified. No MCP writer was enabled. The prerequisites in [WRITE-GATE.md](../WRITE-GATE.md) remain unsatisfied.
