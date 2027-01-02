// Repository-only client-state model. No browser integration or persistence.
// Keep user work in memory and allow explicit export before a page reload.
// The server must independently validate all proofs; this is not a security
// boundary or a substitute for actual Avada UI integration.
const clone = (value) => JSON.parse(JSON.stringify(value));

export class ConflictWork {
  constructor(opened) {
    this.active = clone(opened);
    this.work = null;
    this.conflicted = false;
    this.latest = null;
    this.submitted = null;
  }
  setWork(form) {
    if (this.conflicted) throw Error("Reconcile before changing the submitted form");
    this.work = clone(form);
  }
  request() {
    if (this.conflicted || this.work === null) throw Error("No authorized local submission");
    this.submitted = clone(this.work);
    return { token: clone(this.active.token), form: clone(this.submitted) };
  }
  heartbeat(response) {
    if (response.status !== "lock_refreshed") this.conflicted = true;
    // Never copy a token, snapshot or generation out of heartbeat.
  }
  saveResult(response) {
    // Any failed/ambiguous parent outcome freezes submission and preserves
    // the original local work. Only a verified isolated autosave can keep
    // the same parent token. A parent save requires a fresh load.
    if (response.status !== "revision_only") this.conflicted = true;
    // Do not discard edits entered while the request was in flight.
    if (response.status === "saved" && this.submitted !== null &&
        JSON.stringify(this.work) === JSON.stringify(this.submitted)) this.work = null;
    this.submitted = null;
  }
  exportWork() {
    return JSON.stringify(this.work);
  }
  reloadForReview(opened) {
    if (!this.conflicted) throw Error("Explicit reconciliation not required");
    this.latest = clone(opened);
    return clone({ latest: this.latest.content, unsaved: this.work });
  }
  reconcile(form) {
    if (!this.conflicted || this.latest === null) throw Error("Load current content first");
    // Explicit operator selection of the reconciled form. No network call.
    this.active = this.latest;
    this.latest = null;
    this.work = clone(form);
    this.conflicted = false;
  }
}
