// Browser-compatible, repository-only editor session controller.
// No vendor DOM integration, transport, storage, or navigation side effects.
// Server authorization and committed-byte verification remain independent.
// This replaces the earlier transition-only, content-hash acknowledgment model.
const clone = (value) => JSON.parse(JSON.stringify(value));
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
const exactKeys = (value, keys) => !!value && typeof value === "object" &&
  !Array.isArray(value) && Object.keys(value).length === keys.length &&
  keys.every((key) => Object.hasOwn(value, key));
const hex = (value, length) => typeof value === "string" &&
  value.length === length && /^[a-f0-9]+$/.test(value);

export function normalizeMetadata(value) {
  if (!exactKeys(value, ["template", "builderStatus", "pageOptions"]) ||
      !["default", "100-width.php"].includes(value.template) ||
      value.builderStatus !== "active" ||
      !exactKeys(value.pageOptions, ["layout", "unrelated_fixture"]) ||
      !["wide", "boxed"].includes(value.pageOptions.layout) ||
      value.pageOptions.unrelated_fixture !== "preserve") {
    throw Error("Unsupported or incomplete fixture metadata");
  }
  return { template: value.template, builderStatus: value.builderStatus,
    pageOptions: { layout: value.pageOptions.layout, unrelated_fixture: value.pageOptions.unrelated_fixture } };
}
export const MAX_SUBMISSION_BYTES = 131072;

// Local capture does not enforce the server's size or value policy. Keep
// every string in the reviewed fixture controls, including an unsupported
// selection, for dirty tracking, review and export. The licensed editor's
// broader model still requires a separately reviewed lossless capture.
export function captureLocalForm(form) {
  if (!exactKeys(form, ["content", "template", "builderStatus", "pageOptions"]) ||
      !exactKeys(form.pageOptions, ["layout", "unrelated_fixture"]) ||
      ![form.content, form.template, form.builderStatus, form.pageOptions.layout,
        form.pageOptions.unrelated_fixture].every((value) => typeof value === "string")) {
    throw Error("Incomplete local fixture form");
  }
  return { content: form.content, template: form.template, builderStatus: form.builderStatus,
    pageOptions: { layout: form.pageOptions.layout, unrelated_fixture: form.pageOptions.unrelated_fixture } };
}

// Validate ONLY the immutable submission or verified loaded baseline.
// A local limit failure never discards work or changes the editing token.
export function normalizeForm(form) {
  const local = captureLocalForm(form);
  const bytes = new TextEncoder().encode(local.content);
  if (bytes.length > MAX_SUBMISSION_BYTES) {
    throw Error("Builder source exceeds the 131,072 UTF-8 byte submission limit.");
  }
  // TextEncoder substitutes replacement characters for unpaired surrogates.
  // Refuse a lossy wire representation without changing the local string.
  if (new TextDecoder("utf-8", { fatal: true, ignoreBOM: true }).decode(bytes) !== local.content) {
    throw Error("Builder source cannot be submitted losslessly as UTF-8.");
  }
  return { content: local.content, ...normalizeMetadata({
    template: local.template, builderStatus: local.builderStatus, pageOptions: local.pageOptions,
  }) };
}
export function metadataOf(form) {
  const { content, ...metadata } = normalizeForm(form);
  return metadata;
}
export async function sha256(value) {
  const bytes = await globalThis.crypto.subtle.digest("SHA-256", new TextEncoder().encode(value));
  return Array.from(new Uint8Array(bytes), (b) => b.toString(16).padStart(2, "0")).join("");
}
export function metadataHash(value) {
  const m = normalizeMetadata(value);
  return sha256(JSON.stringify(["ci-page-meta-v1", m.template, m.builderStatus,
    m.pageOptions.layout, m.pageOptions.unrelated_fixture]));
}

function loadedState(opened) {
  const t = opened?.token;
  if (!exactKeys(t, ["page_id", "version", "generation", "session_id", "snapshot", "receipt"]) ||
      !Number.isSafeInteger(t.page_id) || t.page_id < 1 ||
      !Number.isSafeInteger(t.version) || t.version < 1 ||
      !hex(t.generation, 64) || !hex(t.snapshot, 64) || !hex(t.session_id, 32) ||
      !exactKeys(t.receipt, ["signature", "expires_at"]) || !hex(t.receipt.signature, 64) ||
      !Number.isSafeInteger(t.receipt.expires_at)) {
    throw Error("Incomplete original signed editor snapshot");
  }
  return { token: clone(t), form: normalizeForm({ content: opened.content, ...normalizeMetadata(opened.metadata) }) };
}

const ACK_KEYS = ["protocol", "mode", "status", "parent_updated", "revision_id",
  "page_id", "session_id", "request_id", "generation", "base_snapshot", "base_version",
  "version", "source_hash", "metadata", "metadata_hash", "compound_verified"];

export class BuilderTransition {
  constructor(opened) {
    this.active = loadedState(opened);
    this.acknowledged = clone(this.active.form);
    this.work = clone(this.active.form);
    this.pending = null;
    this.latest = null;
    this.blocked = false;
    this.unresolvedOutcome = false;
    this.unresolvedSubmission = null;
    this.localRevision = 0;
    this.navigationRevision = null;
  }
  get dirty() { return !same(this.work, this.acknowledged); }
  get submissionError() {
    try { normalizeForm(this.work); return null; }
    catch (error) { return error.message; }
  }
  get canSubmit() { return !this.blocked && !this.pending && this.submissionError === null; }
  get navigationProtected() { return this.dirty || this.pendingRequest || this.unresolvedOutcome; }
  get navigationAllowed() {
    return this.navigationRevision !== null && this.navigationRevision === this.localRevision &&
      !this.navigationProtected;
  }
  get pendingRequest() { return this.pending !== null; }
  get originalToken() { return clone(this.active.token); }

  setWork(form) {
    // Editing and preserving local work are still permitted during a conflict
    // or save. Only new persistence requests are frozen.
    const next = captureLocalForm(form);
    if (!same(next, this.work)) {
      this.work = next;
      this.localRevision++;
      this.navigationRevision = null;
    }
  }

  async begin(mode) {
    if (!["live_transition", "live_save"].includes(mode) || this.pending || this.blocked) {
      throw Error("Load and reconcile before another submission");
    }
    const token = this.originalToken;
    const work = normalizeForm(this.work);
    const requestId = globalThis.crypto.randomUUID().replace(/-/g, "");
    const pending = { id: requestId, token, mode, work, localRevision: this.localRevision };
    this.pending = pending;
    this.navigationRevision = null;
    try {
      [pending.bodyHash, pending.metadataHash] = await Promise.all([
        sha256(work.content), metadataHash(metadataOf(work)),
      ]);
      if (this.pending !== pending || this.blocked) throw Error("Submission interrupted");
      return { request_id: requestId, mode, token: clone(token), form: clone(work),
        metadata_hash: pending.metadataHash };
    } catch (error) {
      this.interrupted(requestId);
      throw error;
    }
  }
  transitionRequest() { return this.begin("live_transition"); }
  saveRequest() { return this.begin("live_save"); }

  settle(requestId, httpStatus, response) {
    const p = this.pending;
    // Closure-bound transport operation ID: a callback from an older request
    // cannot complete or invalidate a later in-flight operation.
    if (!p || p.id !== requestId) return false;
    this.pending = null;
    this.navigationRevision = null;
    let accepted = false;
    try {
      const keys = p.mode === "live_transition" ? [...ACK_KEYS, "navigation_allowed"] : ACK_KEYS;
      // Refuse unexpected response envelopes including nested AJAX failures.
      // Exact expected shape is intentionally a narrow CI protocol, not
      // a parser for all licensed vendor response types.
      accepted = !this.blocked && httpStatus === 200 && exactKeys(response, keys) &&
        response.protocol === "ci-compound-ack-v2" && response.mode === p.mode &&
        response.status === "saved" && response.compound_verified === true &&
        response.parent_updated === true && response.revision_id === null &&
        response.request_id === p.id && response.page_id === p.token.page_id &&
        response.session_id === p.token.session_id && response.generation === p.token.generation &&
        response.base_snapshot === p.token.snapshot && response.base_version === p.token.version &&
        response.version === p.token.version + 1 && response.source_hash === p.bodyHash &&
        response.metadata_hash === p.metadataHash &&
        same(normalizeMetadata(response.metadata), metadataOf(p.work)) &&
        (p.mode !== "live_transition" || response.navigation_allowed === true);
    } catch {
      accepted = false;
    }
    this.blocked = true; // The old original token is never silently refreshed.
    if (!accepted) {
      this.markUnresolved(p.work);
      return false;
    }
    // Advance ONLY the acknowledged form. Retain the latest working copy,
    // including edits entered during or after saving. There is no timer that
    // can reset the dirty flag; it is derived from exact form equality.
    this.acknowledged = clone(p.work);
    if (p.mode === "live_transition" && p.localRevision === this.localRevision && !this.dirty) {
      this.navigationRevision = this.localRevision;
    }
    return true;
  }

  markUnresolved(submittedForm) {
    this.unresolvedOutcome = true;
    this.unresolvedSubmission = clone(submittedForm);
    this.blocked = true;
    this.latest = null;
    this.navigationRevision = null;
  }
  interrupted(requestId) {
    if (!this.pending || this.pending.id !== requestId) return false;
    const submitted = this.pending.work;
    this.pending = null;
    this.markUnresolved(submitted);
    return true;
  }
  heartbeat(httpStatus, response, combined = false, submittedForm = null) {
    // No new token is ever consumed from heartbeat, including combined
    // parent autosave. Only isolated autosaves may preserve the baseline.
    const lockOnly = !combined && httpStatus === 200 && response?.status === "lock_refreshed";
    const revisionOnly = combined && httpStatus === 200 &&
      response?.status === "revision_only" && response.parent_updated === false &&
      response.version === this.active.token.version;
    if (!lockOnly && !revisionOnly) {
      if (combined) {
        // The parent might have changed even when the user has undone all
        // local edits. Revision-only success is the sole exception.
        this.markUnresolved(submittedForm ?? this.work);
      } else {
        this.blocked = true;
        this.navigationRevision = null;
      }
    }
  }
  consumeNavigation() {
    const allowed = this.navigationAllowed;
    this.navigationRevision = null; // Single-use, checked at navigation time.
    return allowed;
  }
  exportWork() {
    // Explicit local export. No nonce, receipt, session identifier or secret.
    return JSON.stringify(this.work);
  }
  exportRecovery() {
    // A separate explicit export keeps BOTH forms if the user edited or
    // undid the submitted copy during an ambiguous save. Never export proof
    // tokens, nonces, cookies, or any credential.
    return JSON.stringify({ current: this.work, unresolvedOutcome: this.unresolvedOutcome,
      submittedWithoutVerifiedOutcome: this.unresolvedSubmission });
  }
  reloadForReview(opened) {
    if (!this.blocked || this.pending) throw Error("Wait for the operation or mark interrupted");
    const latest = loadedState(opened);
    if (latest.token.page_id !== this.active.token.page_id ||
        latest.token.session_id === this.active.token.session_id) {
      throw Error("Fresh load must match this page and have a new session");
    }
    this.latest = latest;
    return clone({ latest: latest.form, unsaved: this.work,
      unresolvedOutcome: this.unresolvedOutcome,
      submittedWithoutVerifiedOutcome: this.unresolvedSubmission });
  }
  reconcile(form) {
    if (!this.blocked || this.pending || !this.latest) throw Error("Load current form before reconciliation");
    const next = captureLocalForm(form);
    this.active = this.latest;
    this.acknowledged = clone(this.latest.form);
    this.latest = null;
    this.work = next;
    this.localRevision++;
    this.navigationRevision = null;
    this.unresolvedOutcome = false;
    this.unresolvedSubmission = null;
    this.blocked = false;
  }
}
