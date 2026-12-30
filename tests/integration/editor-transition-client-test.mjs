import assert from "node:assert/strict";
import { createHash } from "node:crypto";
import { BuilderTransition } from "./editor-transition-client.mjs";
const old = { token: { version: 7, snapshot: "old", generation: "fixture" }, content: "Original" };
const latest = { token: { version: 8, snapshot: "new", generation: "fixture" }, content: "Updated" };
const form = { content: "My unsaved transition", pageOptions: { layout: "boxed" }, template: "100-width.php" };
const open = () => { const model = new BuilderTransition(old); model.setWork(form); return model; };
const success = (request) => ({
  request_id: request.request_id, status: "saved", compound_verified: true,
  parent_updated: true, navigation_allowed: true, version: request.token.version + 1,
  source_hash: createHash("sha256").update(request.form.content, "utf8").digest("hex"),
});
for (const patch of [
  { status: "conflict" }, { status: "rolled_back" }, { status: "needs_review" },
  { status: "revision_only", parent_updated: false }, { status: "refused" },
  { compound_verified: false }, { navigation_allowed: false },
  { version: 7 }, { source_hash: "wrong" }, { compound_verified: undefined },
]) {
  const model = open(); const request = model.transitionRequest();
  assert.equal(model.transitionResult({ ...success(request), ...patch }), false);
  assert.equal(model.navigationAllowed, false);
  assert.deepEqual(JSON.parse(model.exportWork()), form);
  assert.throws(() => model.transitionRequest());
}
const model = open(); const request = model.transitionRequest();
assert.throws(() => model.transitionRequest());
assert.equal(model.transitionResult({ ...success(request), request_id: "unrelated" }), false);
assert.equal(model.navigationAllowed, false);
model.heartbeat({ status: "lock_refreshed", token: latest.token });
assert.equal(model.transitionResult(success(request)), true);
assert.equal(model.navigationAllowed, true);
assert.equal(model.transitionResult(success(request)), false);
const changed = open(); const changedRequest = changed.transitionRequest();
const typed = { ...form, content: "Typed while saving" };
changed.setWork(typed);
assert.equal(changed.transitionResult(success(changedRequest)), false);
assert.deepEqual(JSON.parse(changed.exportWork()), typed);
const interrupted = open(); const pending = interrupted.transitionRequest();
interrupted.transitionInterrupted();
assert.equal(interrupted.transitionResult(success(pending)), false);
assert.deepEqual(JSON.parse(interrupted.exportWork()), form);
assert.throws(() => interrupted.transitionRequest());
assert.deepEqual(interrupted.reloadForReview(latest), { latest: latest.content, unsaved: form });
interrupted.reconcile({ ...form, content: "Explicitly reconciled" });
const next = interrupted.transitionRequest();
assert.notEqual(next.request_id, pending.request_id);
assert.deepEqual(next.token, latest.token);
assert.equal(interrupted.transitionResult(success(pending)), false);
assert.equal(interrupted.transitionResult(success(next)), true);
const staleHeartbeat = open(); const inFlight = staleHeartbeat.transitionRequest();
staleHeartbeat.heartbeat({ status: "conflict" });
assert.equal(staleHeartbeat.transitionResult(success(inFlight)), false);
assert.deepEqual(JSON.parse(staleHeartbeat.exportWork()), form);
console.log("Compound navigation model refuses conflict, partial/unknown outcomes, revision-only saves, mismatched/late responses and new local edits; requires explicit reconciliation.");
