# Staging access recovery — operator handoff

## Current operator-provided connection (21 December 2026)

The owner reports that the MacBook's existing BevyWeb Cloudways SSH connection now authenticates via the local OpenSSH alias `bevyweb-macbook`. Use this alias for the authorized staging audit instead of the earlier missing identity. This is a local alias, not a portable connection or a credential; no private key, hostname/IP mapping, username or authentication material belongs in this public repository.

The actual hosting launcher/configuration resides in the local hosting project, not this Git repository. On the MacBook, update only the target project's SSH alias selection to `bevyweb-macbook`, preserving existing host-key verification, identity isolation and application scoping. Do not change unrelated applications, global hosting defaults or WordPress/MCP settings. Inspect the effective SSH configuration without printing authentication details, then verify a non-interactive authenticated read-only probe. Confirm the exact WordPress application's home and site URLs before using WP-CLI or querying its database. Abort on an application mismatch.

The owner-reported authentication is not yet independent evidence of WP-CLI access, backup availability, recovery or database integrity. See [the access report](testing/STAGING-ACCESS-REPORT.md) for the current verified/pending status. Continue with the checks below in the local Codex session that actually owns the SSH connection.

## Recovery and audit procedure

The licensed alpha.7 report identified a missing local SSH identity, not proof that the server rejected the approved public key. The MCP Application Password connection is working and is separate from SSH. Keep existing MCP authentication and host trust intact.

1. Open the already-authorized hosting project on the machine where its SSH access was successfully configured. Ask local Codex to inspect the existing launcher/alias and effective SSH configuration offline. Confirm the intended staging application and the configured identity file's existence, ownership and permissions without printing key contents, credentials or connection secrets. Do not assume another application or machine uses the same key.
2. If the configured key exists there, use that environment and the existing pinned host verification. Do not copy keys into chat, GitHub, project files, logs or another machine. If the key is missing everywhere, ask the owner to approve provisioning a new dedicated **application-scoped** SSH identity via Cloudways; install only its public key through the authorized Cloudways interface. Do not try unrelated identities or weaken host checks.
3. After authentication, identify the exact staging WordPress installation using read-only application metadata and confirm its home/site URL against the existing staging MCP endpoint. Do not modify other applications. Do not change server settings or install anything.
4. Verify a recent recoverable staging backup and the exact recovery procedure in the hosting console. Record availability/scope, not credentials or backup data. Do not restore over the site as a test.
5. With authorized read-only database access, compare scoped private row counts and hashes around preview calls using a read-only transaction; include the selected post, revisions, relevant _fusion and fusion_builder_status metadata, applicable Global/Builder Options and selected specialized object metadata. Do not dump raw rows, form data or options into logs. Report equality, scope, limitations and any unexpected changes. Authentication/cache activity is separate from content/configuration. A checksum comparison does not rule out transient writes.
6. Verify existing authorized non-admin denial and compare native editor controls where available. If a dedicated limited identity or editor-lock-producing operation is required, obtain explicit approval first. Do not create accounts or content during this recovery task.

Commit only sanitized findings to the development branch (docs/testing/STAGING-ACCESS-REPORT.md). Do not commit credentials, paths containing secrets, private keys or database dumps. Keep writes disabled until the remaining WRITE-GATE.md prerequisites and fixture-write consent are satisfied.
