# Encrypted recovery in the local editor

Use only the [disposable licensed lab](README.md). The standard plugin ZIP does not include this feature. By default the adapter keeps work in the open tab. Recovery is optional for each new editing session.

## Keep a private copy

1. Use a private, persistent browser profile for the isolated site. Disable tracing, credential logging and extensions. Private browsing and disposable Playwright contexts can lose storage when closed.
2. After the editor is ready, open **Encrypted recovery → Generate private key**. Store the key separately in a secure place and associate it with this tab. Never put a key or recovery export into a report, repository, chat or test log.
3. Choose **I kept the key. Start recovery**. The key disappears from the panel. Wait until the panel reports a saved encrypted copy. Record the short copy identifier alongside the key to distinguish multiple tabs.
4. Keep the tab open while the panel says it is updating. Checkpoints capture editor changes periodically. Abrupt closure can lose changes since the last completed checkpoint. The editor still warns about unsaved changes.

The browser uses a new random 256-bit key and a separate record for each enrollment. The adapter imports a non-extractable AES-GCM key and uses a fresh random 96-bit IV per write. IndexedDB contains ciphertext, the IV, an opaque scope for this site, user and draft, a random record ID, timestamps and a counter. The authenticated record binds those identifiers and the expiry. The encrypted payload contains the editor surface, version, generation and the projected work. It excludes transport fields, receipts and the key.

While enrolled, the editor waits for a strict IndexedDB transaction to commit the submitted work with an unresolved outcome before sending the save. It checks the live form again after that wait. A crash between checkpoint and dispatch can therefore appear unresolved even when no request left the browser. Only a verified response allows the adapter to record a verified submission. If that later checkpoint fails, the earlier copy remains uncertain. Never infer server persistence from a local checkpoint.

## Review without submitting

1. Reopen the same draft, as the same user, on the exact original site and port in the same browser profile. Open **Encrypted recovery**. Use **Find copies** to refresh the list.
2. Select the dated copy, enter its key and choose **Review copy**. A wrong key, altered record or expired copy will fail. Changes to the generation or page version trigger a warning. Even a matching version requires independent review.
3. Compare the recovered current form, original baseline and any submitted or verified copy with the independently checked stored draft and revisions. For an unknown outcome, preserve both copies and reconcile the storage evidence before any further save. **Select for export** selects the plaintext JSON for manual copying to private storage. Closing the panel clears the displayed key and review. Nothing is automatically applied or replayed. Recovery cannot issue an editor proof.
4. **Stop checkpoints** turns off recording in this tab and retains the last checkpoint. When finished, review the inactive copy and explicitly confirm **Discard reviewed copy**. A changed record requires another review. Avoid discarding a copy another tab is still using. Deletion interrupts further checkpoints for that record.

Each copy expires 24 hours after enrollment according to the browser clock. Expiry blocks new checkpoints and review. Listing copies removes expired entries for this scope. Encrypted bytes can remain on disk until cleanup. Browser storage can be cleared or evicted earlier, and losing the key makes recovery impossible. A trusted browser and page are required because scripts with access to the editor can see plaintext during use. This feature cannot protect a compromised browser, guarantee storage retention or control the native editor's own storage. Clear the isolated profile and remove private exports and keys after verification.

Run `node tests/licensed/recovery.cjs` for the Web Crypto contracts with an in-memory ciphertext repository. Real browser verification additionally needs the licensed editor, strict IndexedDB completion, a fresh tab or persistent-profile restart, and independent storage evidence for any authorized save.
