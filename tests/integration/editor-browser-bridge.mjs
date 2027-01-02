// Real browser DOM/fetch bridge for the restricted synthetic CI form.
// Never loaded by the distributed plugin or installed on licensed staging.
// No global AJAX interception or vendor event handler replacement.
import { BuilderTransition } from "./editor-transition-client.js";

const byId = (id) => document.getElementById(id);
const ui = Object.fromEntries(["status", "dirty", "content", "template", "layout", "save",
  "transition", "heartbeat", "combined", "review", "reconcile", "export", "exported", "review-data", "submission-warning", "export-recovery", "recovery-data"]
  .map((id) => [id, byId(id)]));
const conflictMessage = "This page has changed since you opened it. Your changes have not been saved. Reload the page to review the latest version before continuing.";
let model = null, loaded = null, reviewLoad = null, busy = false;

async function ajax(fields) {
  const controller = new AbortController();
  const deadline = setTimeout(() => controller.abort(), 15000);
  try {
    const response = await fetch("/wp-admin/admin-ajax.php", {
      method: "POST", credentials: "same-origin", cache: "no-store",
      headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
      body: new URLSearchParams(fields), signal: controller.signal,
    });
    let data;
    try { data = await response.json(); } catch { data = null; }
    return { status: response.status, data };
  } finally {
    clearTimeout(deadline);
  }
}

async function load() {
  const { status, data } = await ajax({ action: "classic_avada_ci_open" });
  if (status !== 200 || data?.status !== "opened") throw Error("Cannot load verified form");
  return data;
}

function readForm() {
  return {
    content: ui.content.value, template: ui.template.value,
    builderStatus: model.work.builderStatus,
    pageOptions: { ...model.work.pageOptions, layout: ui.layout.value },
  };
}
function putForm(form) {
  ui.content.value = form.content;
  ui.template.value = form.template;
  ui.layout.value = form.pageOptions.layout;
}
function sync() {
  if (model) model.setWork(readForm());
}
function render(message) {
  if (message !== undefined) ui.status.textContent = message;
  const status = ui.status.dataset;
  status.ready = String(!!model);
  status.dirty = String(!!model?.dirty);
  status.blocked = String(!!model?.blocked);
  status.pending = String(busy || !!model?.pendingRequest);
  status.unresolved = String(!!model?.unresolvedOutcome);
  status.submittable = String(!!model?.canSubmit && !busy);
  if (model) {
    status.version = String(model.originalToken.version);
    status.session = model.originalToken.session_id;
  }
  ui.dirty.textContent = model?.unresolvedOutcome
    ? "Save outcome unresolved — review required."
    : model?.dirty ? "Unsaved changes" : "No unacknowledged changes";
  ui["submission-warning"].textContent = model?.submissionError
    ? model.submissionError + " Local work is retained and can be exported."
    : "";
  for (const button of [ui.save, ui.transition, ui.combined]) {
    button.disabled = busy || !model?.canSubmit;
  }
  ui.heartbeat.disabled = !model || busy;
  ui.review.disabled = !model || busy || !model.blocked;
  ui.reconcile.disabled = !model || busy || !reviewLoad;
  ui.export.disabled = !model;
  ui['export-recovery'].disabled = !model;
}
function refused(data) {
  if (data?.status === "conflict") return conflictMessage;
  if (data?.reason === "compound_intent_mismatch" || data?.reason === "invalid_editor_submission") {
    return "Template or Page Options do not match the supported transition. Your work is retained; review and reconcile.";
  }
  return "Save was not verified. Your work is retained; load and reconcile the current form.";
}

async function save(mode) {
  if (!model || busy) return;
  let request;
  try {
    sync();
    if (!model.canSubmit) { render(); return; }
    busy = true;
    render("Saving...");
    request = await model.begin(mode);
    const token = request.token;
    const result = await ajax({
      action: mode === "live_transition" ? "classic_avada_ci_transition" : "fusion_app_save_post_content",
      post_id: token.page_id, fusion_load_nonce: loaded.fusion_nonce, _wpnonce: loaded.nonce,
      classic_avada_ci_token: JSON.stringify(token), post_content: request.form.content,
      page_template: request.form.template, layout: request.form.pageOptions.layout,
      metadata_hash: request.metadata_hash, request_id: request.request_id,
    });
    // Capture the actual current controls again before considering any
    // response, including edits while transport was in flight.
    sync();
    const accepted = model.settle(request.request_id, result.status, result.data);
    render(accepted ? "Verified save. Load latest before another save." : refused(result.data));
    if (accepted && mode === "live_transition" && model.consumeNavigation()) {
      // Fixed, same-origin synthetic destination; never a response URL.
      // The correlated operation has settled. Do not let the pending-work
      // beforeunload guard block this verified navigation itself.
      busy = false;
      render();
      window.location.assign("./live.html");
    }
  } catch {
    if (request) model.interrupted(request.request_id);
    else model.heartbeat(0, null);
    render("Connection or save interrupted. Your work is retained; load and reconcile the current form.");
  } finally {
    busy = false;
    render();
  }
}
async function heartbeat(combined) {
  if (!model || busy) return;
  let submittedForm = null;
  try {
    sync();
    // The same local submission policy applies to every body-writing route.
    // Lock-only renewal does not submit content and remains available.
    if (combined && !model.canSubmit) { render(); return; }
    if (combined) submittedForm = JSON.parse(model.exportWork());
    busy = true;
    render("Checking editor lock...");
    const token = model.originalToken;
    const fields = { action: "heartbeat", _nonce: loaded.heartbeat_nonce, screen_id: "page",
      "data[classic-avada-ci-nonce]": loaded.nonce,
      "data[classic-avada-ci-token]": JSON.stringify(token),
      "data[wp-refresh-post-lock][post_id]": token.page_id };
    if (combined) {
      fields["data[wp_autosave][post_id]"] = token.page_id;
      fields["data[wp_autosave][content]"] = submittedForm.content;
    }
    const { status, data } = await ajax(fields);
    sync();
    model.heartbeat(status, data, combined, submittedForm);
    render(data?.status === "conflict" ? conflictMessage :
      combined ? "Combined Heartbeat returned. Original snapshot and local work retained; review before a parent save." :
      data?.status === "lock_refreshed" ? "Lock refreshed; original snapshot unchanged." : refused(data));
  } catch {
    model.heartbeat(0, null, combined, submittedForm);
    render("Heartbeat interrupted. Your original snapshot and local work are retained.");
  } finally { busy = false; render(); }
}
async function review() {
  if (!model || busy) return;
  try {
    sync();
    busy = true; render("Loading latest for review...");
    const fresh = await load();
    sync();
    const comparison = model.reloadForReview(fresh);
    reviewLoad = fresh;
    ui["review-data"].textContent = JSON.stringify(comparison, null, 2);
    render("Compare the latest stored form with your retained work. Explicitly reconcile before saving.");
  } catch {
    render("Review unavailable. Your work is retained.");
  } finally { busy = false; render(); }
}
function reconcile() {
  if (!model || busy || !reviewLoad) return;
  try {
    sync();
    model.reconcile(readForm());
    loaded = reviewLoad;
    reviewLoad = null;
    render("Reviewed form selected. A new save requires this new snapshot.");
  } catch {
    render("Could not reconcile. Your work is retained.");
  }
}
for (const field of [ui.content, ui.layout, ui.template]) {
  field.addEventListener("input", () => { sync(); render(); });
  field.addEventListener("change", () => { sync(); render(); });
}
ui.save.addEventListener("click", () => save("live_save"));
ui.transition.addEventListener("click", () => save("live_transition"));
ui.heartbeat.addEventListener("click", () => heartbeat(false));
ui.combined.addEventListener("click", () => heartbeat(true));
ui.review.addEventListener("click", review);
ui.reconcile.addEventListener("click", reconcile);
ui.export.addEventListener("click", () => {
  sync();
  ui.exported.value = model.exportWork();
});
ui["export-recovery"].addEventListener("click", () => {
  sync();
  ui["recovery-data"].value = model.exportRecovery();
});
byId("editor").addEventListener("submit", (event) => event.preventDefault());
window.addEventListener("beforeunload", (event) => {
  // Check the actual controls again, not just the last input event.
  // Unresolved outcomes protect navigation independently of dirty equality.
  if (!model) return;
  try {
    sync();
    if (!model.navigationProtected && !busy) return;
  } catch {
    // If the current form cannot be captured, do not silently assume it
    // is safe to leave. Real vendor adapters must preserve its full model.
  }
  event.preventDefault();
  event.returnValue = "";
});
render();
try {
  loaded = await load();
  model = new BuilderTransition(loaded);
  putForm(model.work);
  render("Verified fixture loaded.");
} catch {
  render("Verified fixture load failed.");
}
