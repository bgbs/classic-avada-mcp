import assert from "node:assert/strict";
import { createHash, webcrypto } from "node:crypto";
import { BuilderTransition, metadataHash, metadataOf } from "./editor-transition-client.mjs";
globalThis.crypto ??= webcrypto;

const metadata = { template: "100-width.php", builderStatus: "active",
  pageOptions: { layout: "wide", unrelated_fixture: "preserve" } };
const opened = (session = "1", version = 7, content = "Original", meta = metadata) => ({
  token: { page_id: 123, version, session_id: session.repeat(32), generation: "a".repeat(64),
    snapshot: "b".repeat(64), receipt: { signature: "c".repeat(64), expires_at: 1234567890 } },
  content, metadata: meta,
});
const old = opened();
const latest = opened("2", 8, "Updated");
const form = { content: "My unsaved transition", ...metadata };
const open = (state = old, work = form) => { const m = new BuilderTransition(state); m.setWork(work); return m; };
const success = (req) => ({
  protocol: "ci-compound-ack-v2", mode: req.mode, request_id: req.request_id,
  page_id: req.token.page_id, session_id: req.token.session_id, generation: req.token.generation,
  base_snapshot: req.token.snapshot, base_version: req.token.version,
  status: "saved", compound_verified: true, parent_updated: true, revision_id: null,
  version: req.token.version + 1, source_hash: createHash("sha256").update(req.form.content, "utf8").digest("hex"),
  metadata: metadataOf(req.form), metadata_hash: req.metadata_hash,
  ...(req.mode === "live_transition" ? { navigation_allowed: true } : {}),
});
for (const patch of [
  { status: "conflict" }, { status: "rolled_back" }, { status: "needs_review" },
  { status: "revision_only", parent_updated: false }, { status: "refused" },
  { compound_verified: false }, { navigation_allowed: false }, { version: 7 },
  { source_hash: "wrong" }, { compound_verified: undefined }, { metadata_hash: "0".repeat(64) },
  { metadata: { ...metadata, template: "default" } },
  { metadata: { ...metadata, pageOptions: { ...metadata.pageOptions, layout: "boxed" } } },
  { metadata: undefined }, { session_id: "2".repeat(32) }, { page_id: 124 },
  { generation: "e".repeat(64) }, { base_snapshot: "e".repeat(64) },
  { data: { failure: ["Nested metadata write failed"] }, success: true },
]) {
  const model = open(); const req = await model.transitionRequest();
  assert.equal(model.settle(req.request_id, 200, { ...success(req), ...patch }), false);
  assert.equal(model.navigationAllowed, false);
  assert.equal(model.dirty, true);
  assert.deepEqual(JSON.parse(model.exportWork()), form);
  await assert.rejects(model.transitionRequest());
}
const mismatched = open(old, { ...form, template: "default",
  pageOptions: { ...metadata.pageOptions, layout: "boxed" } });
const mismatchReq = await mismatched.transitionRequest();
// Even a content-identical acknowledgment must not clear different metadata.
const actual = { ...success(mismatchReq), metadata,
  metadata_hash: await metadataHash(metadata) };
assert.equal(mismatched.settle(mismatchReq.request_id, 200, actual), false);
assert.equal(mismatched.dirty, true);

const a = open(); const b = open(opened("3"), { ...form, template: "default" });
const ar = await a.transitionRequest(); const br = await b.transitionRequest();
assert.notEqual(ar.request_id, br.request_id);
assert.notEqual(ar.token.session_id, br.token.session_id);
assert.equal(b.settle(br.request_id, 200, success(ar)), false);
assert.equal(b.dirty, true);
assert.equal(a.settle(ar.request_id, 200, success(ar)), true);
assert.equal(a.consumeNavigation(), true);
assert.equal(a.consumeNavigation(), false);
// Even cloned tabs that hold the same signed server load get independent ops.
const clonedA = open(); const clonedB = open();
assert.notEqual((await clonedA.transitionRequest()).request_id, (await clonedB.transitionRequest()).request_id);

const model = open(); const request = await model.transitionRequest();
await assert.rejects(model.transitionRequest());
assert.equal(model.settle("unrelated", 200, success(request)), false);
assert.equal(model.pendingRequest, true);
model.heartbeat(200, { status: "lock_refreshed", token: latest.token });
assert.deepEqual(model.originalToken, old.token);
assert.equal(model.settle(request.request_id, 200, success(request)), true);
assert.equal(model.dirty, false);
assert.equal(model.navigationAllowed, true);
model.setWork({ ...form, content: "New work after acknowledgment" });
assert.equal(model.consumeNavigation(), false);
assert.equal(model.dirty, true);
assert.equal(model.settle(request.request_id, 200, success(request)), false);

const changed = open(); const changedRequest = await changed.saveRequest();
const typed = { ...form, content: "Typed while saving", template: "default" };
changed.setWork(typed);
assert.equal(changed.settle(changedRequest.request_id, 200, success(changedRequest)), true);
assert.equal(changed.dirty, true);
assert.deepEqual(JSON.parse(changed.exportWork()), typed);
const ordinary = open(); const ordinaryReq = await ordinary.saveRequest();
assert.equal(ordinary.settle(ordinaryReq.request_id, 200, success(ordinaryReq)), true);
ordinary.setWork(typed);
await new Promise((resolve) => setTimeout(resolve, 2100));
assert.equal(ordinary.dirty, true, "Delayed reset cleared post-ack edits");
assert.deepEqual(JSON.parse(ordinary.exportWork()), typed);

const interrupted = open(); const pending = await interrupted.transitionRequest();
interrupted.interrupted(pending.request_id);
assert.equal(interrupted.settle(pending.request_id, 200, success(pending)), false);
assert.deepEqual(JSON.parse(interrupted.exportWork()), form);
await assert.rejects(interrupted.transitionRequest());
assert.deepEqual(interrupted.reloadForReview(latest), {
  latest: { content: latest.content, ...latest.metadata }, unsaved: form,
  unresolvedOutcome: true, submittedWithoutVerifiedOutcome: form,
});
interrupted.reconcile({ ...form, content: "Explicitly reconciled" });
const next = await interrupted.transitionRequest();
assert.notEqual(next.request_id, pending.request_id);
assert.deepEqual(next.token, latest.token);
assert.equal(interrupted.settle(pending.request_id, 200, success(pending)), false);
assert.equal(interrupted.settle(next.request_id, 200, success(next)), true);
const staleHeartbeat = open(); const inFlight = await staleHeartbeat.transitionRequest();
staleHeartbeat.heartbeat(409, { status: "conflict" });
assert.equal(staleHeartbeat.settle(inFlight.request_id, 200, success(inFlight)), false);
assert.deepEqual(JSON.parse(staleHeartbeat.exportWork()), form);
for (const status of [409, 500, 0]) {
  const failed = open(); const req = await failed.saveRequest();
  assert.equal(failed.settle(req.request_id, status, success(req)), false);
  assert.deepEqual(JSON.parse(failed.exportWork()), form);
}
const combined = open();
combined.heartbeat(200, { status: "revision_only", parent_updated: false,
  version: 7, token: latest.token }, true);
assert.equal(combined.blocked, false);
assert.deepEqual(combined.originalToken, old.token);
combined.heartbeat(200, { status: "saved", parent_updated: true, version: 8,
  token: latest.token }, true);
assert.equal(combined.blocked, true);
assert.equal(combined.dirty, true);
assert.deepEqual(combined.originalToken, old.token);
// Local preservation and network validation are deliberately independent.
const cleanForm = { content: old.content, ...old.metadata };
for (const limit of ["x".repeat(131072), "é".repeat(65536)]) {
  const local = new BuilderTransition(old);
  const exact = { ...cleanForm, content: limit };
  local.setWork(exact);
  assert.equal(local.dirty, true);
  assert.equal(local.canSubmit, true);
  assert.equal(local.navigationProtected, true);
  const boundary = await local.saveRequest();
  assert.equal(boundary.form.content, limit);
  local.interrupted(boundary.request_id);
  local.reloadForReview(latest);
  const oversized = { ...exact, content: limit + "x" };
  local.reconcile(oversized);
  assert.equal(local.canSubmit, false);
  assert.match(local.submissionError, /131,072 UTF-8 byte/);
  assert.deepEqual(JSON.parse(local.exportWork()), oversized);
  assert.equal(local.navigationProtected, true);
  assert.equal(local.unresolvedOutcome, false);
  await assert.rejects(local.saveRequest(), /131,072 UTF-8 byte/);
  assert.equal(local.pendingRequest, false);
  assert.equal(local.blocked, false);
  local.setWork({ content: latest.content, ...latest.metadata });
  assert.equal(local.dirty, false);
  assert.equal(local.canSubmit, true);
  assert.equal(local.navigationProtected, false);
}
const overClean = new BuilderTransition(old);
overClean.setWork({ ...cleanForm, content: "é".repeat(65536) + "x" });
assert.equal(overClean.canSubmit, false);
assert.equal(overClean.dirty, true);
assert.equal(overClean.navigationProtected, true);
assert.equal(JSON.parse(overClean.exportWork()).content, "é".repeat(65536) + "x");
await assert.rejects(overClean.transitionRequest(), /131,072 UTF-8 byte/);
assert.equal(overClean.blocked, false);
assert.equal(overClean.unresolvedOutcome, false);
const malformed = new BuilderTransition(old);
malformed.setWork({ ...cleanForm, content: "\ud800" });
assert.equal(JSON.parse(malformed.exportWork()).content, "\ud800");
await assert.rejects(malformed.saveRequest(), /losslessly/);
assert.equal(malformed.navigationProtected, true);
const changedOptions = new BuilderTransition(old);
changedOptions.setWork({ ...cleanForm, template: "not-reviewed" });
assert.equal(changedOptions.dirty, true);
assert.equal(changedOptions.canSubmit, false);
assert.equal(JSON.parse(changedOptions.exportWork()).template, "not-reviewed");

// User undo can make dirty equality false while a save outcome is unknown.
for (const failure of ["lost", "409", "nested", "combined"]) {
  const undone = open();
  if (failure === "combined") {
    const submitted = JSON.parse(undone.exportWork());
    undone.setWork(cleanForm);
    undone.heartbeat(0, null, true, submitted);
  } else {
    const req = await undone.saveRequest();
    undone.setWork(cleanForm);
    assert.equal(undone.dirty, false);
    assert.equal(undone.navigationProtected, true); // pending
    if (failure === "lost") undone.interrupted(req.request_id);
    else undone.settle(req.request_id, failure === "409" ? 409 : 200, { status: "conflict" });
  }
  assert.equal(undone.dirty, false);
  assert.equal(undone.blocked, true);
  assert.equal(undone.unresolvedOutcome, true);
  assert.equal(undone.navigationProtected, true);
  assert.equal(undone.consumeNavigation(), false);
  assert.deepEqual(JSON.parse(undone.exportRecovery()), {
    current: cleanForm, unresolvedOutcome: true, submittedWithoutVerifiedOutcome: form,
  });
  const comparison = undone.reloadForReview(latest);
  assert.deepEqual(comparison.unsaved, cleanForm);
  assert.deepEqual(comparison.submittedWithoutVerifiedOutcome, form);
  assert.equal(undone.navigationProtected, true); // reviewing alone is not reconciliation
  undone.reconcile(cleanForm);
  assert.equal(undone.unresolvedOutcome, false);
  assert.equal(undone.dirty, true); // compared with newer persisted baseline
  assert.equal(undone.navigationProtected, true);
}
const normalClean = open();
const normalRequest = await normalClean.saveRequest();
assert.equal(normalClean.settle(normalRequest.request_id, 200, success(normalRequest)), true);
assert.equal(normalClean.blocked, true); // old proof needs reload, but outcome is known
assert.equal(normalClean.navigationProtected, false);
console.log("Local UTF-8 boundary preservation, submission refusal, undo-during-unknown-save, recovery export and independent navigation protection passed.");
console.log("Verified compound acknowledgments bind complete metadata and unique session/operation IDs; dirty-state, late replies, failures and combined Heartbeat preserve work.");
