// Test-only UI state model, no browser event hooks or navigation side effects.
// A transition is a single correlated compound request. Navigation is
// permitted only after the matching verified parent commit, and never after
// later local edits, a lost response, a revision-only save or a conflict.
import { createHash } from "node:crypto";
import { ConflictWork } from "./editor-conflict-client.mjs";

const clone = (value) => JSON.parse(JSON.stringify(value));
const digest = (body) => createHash("sha256").update(body, "utf8").digest("hex");

export class BuilderTransition extends ConflictWork {
  constructor(opened) {
    super(opened);
    this.nextRequest = 0;
    this.pendingTransition = null;
    this.navigationAllowed = false;
  }
  transitionRequest() {
    if (this.pendingTransition !== null) throw Error("Transition already pending");
    const request = this.request();
    const requestId = "transition-" + (++this.nextRequest);
    this.pendingTransition = {
      id: requestId, version: request.token.version,
      bodyHash: digest(request.form.content),
      work: clone(request.form),
    };
    this.navigationAllowed = false;
    return { ...request, request_id: requestId };
  }
  transitionResult(response) {
    const pending = this.pendingTransition;
    if (pending === null) return false;
    // A late/out-of-order callback cannot acknowledge another operation.
    if (response?.request_id !== pending.id) return false;
    this.pendingTransition = null;
    const valid = !this.conflicted &&
      response.status === "saved" && response.compound_verified === true &&
      response.parent_updated === true && response.navigation_allowed === true &&
      response.version === pending.version + 1 &&
      response.source_hash === pending.bodyHash &&
      JSON.stringify(this.work) === JSON.stringify(pending.work);
    this.navigationAllowed = valid;
    // Keep complete work and the old proof on every non-navigating outcome;
    // explicit fresh load/reconciliation is required, even if the server
    // might have committed. Never retry by manufacturing a fresh token.
    this.conflicted = true;
    this.submitted = null;
    if (valid) this.work = null;
    return valid;
  }
  transitionInterrupted() {
    this.pendingTransition = null;
    this.navigationAllowed = false;
    this.conflicted = true;
    this.submitted = null;
  }
  heartbeat(response) {
    super.heartbeat(response);
    if (this.conflicted) this.navigationAllowed = false;
  }
  reconcile(form) {
    if (this.pendingTransition !== null) throw Error("Wait for known outcome or mark interrupted");
    super.reconcile(form);
    this.navigationAllowed = false;
  }
}
