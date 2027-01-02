"""Actual HTTP requests to a restricted CI form bridge, not licensed Avada.

Core routes are used for the synthetic post form and autosaves. The test
adapter invokes core native persistence through the common transaction
boundary. All data and cookies belong only to this disposable fixture.
"""
import copy
import hashlib
import uuid
import http.cookiejar
import json
import os
import subprocess
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import (
    build_opener, HTTPCookieProcessor, HTTPRedirectHandler, Request,
)

BASE = "http://127.0.0.1:8089"
AJAX = BASE + "/wp-admin/admin-ajax.php"
ID = int(os.environ["MCP_CI_HTTP_EDITOR_ID"])
ROOT = os.environ["RUNNER_TEMP"] + "/avada-wp"
FIXTURE = os.environ["GITHUB_WORKSPACE"] + "/tests/integration/editor-integrity.php"
CONFLICT = ("This page has changed since you opened it. Your changes have not "
            "been saved. Reload the page to review the latest version before continuing.")

class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

def client():
    return build_opener(HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())

def send(opener, url, form=None, payload=None, headers=None):
    headers = dict(headers or {})
    data = None
    if form is not None:
        data = urlencode(form).encode()
        headers["Content-Type"] = "application/x-www-form-urlencoded"
    if payload is not None:
        data = json.dumps(payload).encode()
        headers["Content-Type"] = "application/json"
    try:
        res = opener.open(Request(url, data=data, headers=headers), timeout=25)
    except HTTPError as error:
        res = error
    with res:
        raw = res.read()
        try:
            result = json.loads(raw)
        except (ValueError, UnicodeError):
            result = None
        return res.status, result

def login(name, password):
    c = client()
    status, _ = send(c, BASE + "/wp-login.php")
    assert status == 200, ("login page", status)
    status, _ = send(c, BASE + "/wp-login.php", form={
        "log": name, "pwd": password, "wp-submit": "Log In",
        "testcookie": "1", "redirect_to": BASE + "/wp-admin/",
    })
    assert status in (302, 303), ("login", status)
    return c

def cli(mode, parse=False):
    env = dict(os.environ, MCP_CI_INTEGRITY_ID=str(ID), MCP_CI_INTEGRITY_MODE=mode)
    result = subprocess.check_output(["wp", "--path=" + ROOT, "eval-file", FIXTURE], env=env)
    return json.loads(result) if parse else result

def state():
    return cli("state", True)

admin = login("ci-admin", "ci-local-only-admin")
editor = login("ci-editor", "ci-local-only-editor")
for identity in (client(), editor):
    status, _ = send(identity, AJAX, form={"action": "classic_avada_ci_open"})
    assert status in (400, 401, 403), ("unexpected editor load access", status)

def opened():
    status, value = send(admin, AJAX, form={"action": "classic_avada_ci_open"})
    assert status == 200 and value["status"] == "opened", ("fixture open", status, value)
    assert value["token"]["page_id"] == ID and len(value["token"]["session_id"]) == 32
    assert value["content"] == state()["content"] and value["token"]["version"] == state()["version"]
    return value

def heartbeat(session, body=None, omit_token=False, combined=False):
    data = {
        "action": "heartbeat", "_nonce": session["heartbeat_nonce"], "screen_id": "page",
        "data[classic-avada-ci-nonce]": session["nonce"],
    }
    if not omit_token:
        data["data[classic-avada-ci-token]"] = json.dumps(session["token"])
    if body is None or combined:
        data["data[wp-refresh-post-lock][post_id]"] = str(ID)
    if body is not None:
        data["data[wp_autosave][post_id]"] = str(ID)
        data["data[wp_autosave][content]"] = body
    return send(admin, AJAX, form=data)

def form_save(session, body, omit_token=False):
    form = {"action": "editpost", "post_ID": str(ID), "_wpnonce": session["nonce"],
            "content": body, "page_template": "100-width.php"}
    if not omit_token:
        form["classic_avada_ci_token"] = json.dumps(session["token"])
    return send(admin, BASE + "/wp-admin/post.php", form=form)

def rest_save(session, body, autosave=False, omit_token=False):
    headers = {"X-WP-Nonce": session["rest_nonce"], "X-Classic-Avada-CI-Nonce": session["nonce"]}
    if not omit_token:
        headers["X-Classic-Avada-CI-Token"] = json.dumps(session["token"])
    route = "/wp/v2/pages/" + str(ID) + ("/autosaves" if autosave else "")
    return send(admin, BASE + "/?rest_route=" + route, payload={"content": body}, headers=headers)

def changed(body, label):
    import re
    return re.sub(r"(\[fusion_title [^\]]+\])[^[]+(\[/fusion_title\])",
                  lambda m: m.group(1) + label + m.group(2), body, count=1)

def conflict(call):
    before = state()
    status, value = call()
    assert status == 409 and value["status"] == "conflict", (status, value)
    assert value["message"] == CONFLICT and value["preserve_local_work"] and value["reload_required"]
    assert "token" not in value and "content" not in value
    assert state() == before, "Conflict mutated parent, metadata, revision or version"
    return value

old = opened()
original_token = copy.deepcopy(old["token"])
assert opened()["token"]["session_id"] != original_token["session_id"]
forged = copy.deepcopy(old)
forged["token"]["session_id"] = uuid.uuid4().hex
before = state()
status, value = heartbeat(forged)
assert status == 403 and value["status"] == "refused" and state() == before
before = state()
status, value = heartbeat(old)
after = state()
assert status == 200 and value["status"] == "lock_refreshed" and "token" not in value
assert "new_lock" in value["wp-refresh-post-lock"]
assert before["post"] == after["post"] and before["revisions"] == after["revisions"]
assert before["version"] == after["version"] and old["token"] == original_token
# This is only our disposable fixture. The actual MCP prototype still
# rejects any editor lock; the synthetic release models the expired/closed
# editor whose client retains an old form.
cli("clear_lock")
cli("http_mcp")
unsaved = changed(old["content"], "User unsaved HTTP heading")
unsaved_copy = str(unsaved)
assert conflict(lambda: heartbeat(old))["reason"] == "editor_version_conflict"
# Simulate an unwrapped native lock renewal AFTER the MCP edit.
cli("unguarded_lock")
for request in (
    lambda: heartbeat(old),
    lambda: form_save(old, unsaved),
    lambda: heartbeat(old, unsaved),
    lambda: heartbeat(old, unsaved, combined=True),
    lambda: rest_save(old, unsaved),
    lambda: rest_save(old, unsaved, autosave=True),
):
    conflict(request)
    assert old["token"] == original_token and unsaved == unsaved_copy
print("Actual Heartbeat, classic form and REST HTTP paths refused stale sessions after native lock renewal.")

fresh = opened()
for request in (
    lambda: heartbeat(fresh, omit_token=True),
    lambda: form_save(fresh, unsaved, omit_token=True),
    lambda: heartbeat(fresh, unsaved, omit_token=True),
    lambda: heartbeat(fresh, unsaved, omit_token=True, combined=True),
    lambda: rest_save(fresh, unsaved, omit_token=True),
    lambda: rest_save(fresh, unsaved, autosave=True, omit_token=True),
):
    baseline = state()
    status, value = request()
    assert status == 403 and value["status"] == "refused", (status, value)
    assert state() == baseline
# A mixed-target combined payload must not execute even the matching
# half. The other ID is a synthetic non-target, not another page write.
baseline = state()
status, value = send(admin, AJAX, form={
    "action": "heartbeat", "_nonce": fresh["heartbeat_nonce"], "screen_id": "page",
    "data[classic-avada-ci-nonce]": fresh["nonce"],
    "data[classic-avada-ci-token]": json.dumps(fresh["token"]),
    "data[wp-refresh-post-lock][post_id]": str(ID),
    "data[wp_autosave][post_id]": str(ID + 100000),
    "data[wp_autosave][content]": unsaved,
})
assert status == 403 and value["status"] == "refused" and state() == baseline
print("Missing original editor proof refused at every covered HTTP entry.")

# Client keeps unsaved text independently of server conflicts. A fresh
# open provides current source; the user explicitly reconciles it rather
# than automatically replaying the old body with a new token.
assert "MCP latest HTTP heading" in fresh["content"]
assert "User unsaved HTTP heading" in unsaved_copy
for label, submit in (
    ("Reconciled manual heading", form_save),
    ("Fresh REST update heading", rest_save),
    ("Fresh classic parent autosave", lambda s, b: heartbeat(s, b)),
    ("Fresh combined parent autosave", lambda s, b: heartbeat(s, b, combined=True)),
    ("Fresh REST parent autosave", lambda s, b: rest_save(s, b, autosave=True)),
):
    session = opened()
    body = changed(session["content"], label)
    before = state()
    status, value = submit(session, body)
    assert status == 200 and value["status"] == "saved" and value["parent_updated"], (status, value)
    after = state()
    assert after["version"] == before["version"] + 1 and after["content"] == body
    assert "token" not in value
    if label.startswith("Fresh combined"):
        assert "new_lock" in value["wp-refresh-post-lock"]
    conflict(lambda: form_save(session, unsaved_copy))
print("Explicitly reconciled fresh classic/REST saves and parent autosaves committed one version each.")

cli("other_lock")
for submit in (lambda s, b: heartbeat(s, b), lambda s, b: heartbeat(s, b, combined=True),
               lambda s, b: rest_save(s, b, autosave=True)):
    session = opened()
    baseline = state()
    body = changed(session["content"], "Isolated HTTP autosave first")
    status, value = submit(session, body)
    assert status == 200 and value["status"] == "revision_only" and not value["parent_updated"], (status, value)
    revision = value["revision_id"]
    after = state()
    assert after["post"] == baseline["post"] and after["meta"] == baseline["meta"]
    assert after["version"] == baseline["version"] and after["content"] == baseline["content"]
    status, value = submit(session, changed(session["content"], "Isolated HTTP autosave second"))
    assert status == 200 and value["status"] == "revision_only" and value["revision_id"] == revision
    final = state()
    assert final["post"] == baseline["post"] and final["meta"] == baseline["meta"] and final["version"] == baseline["version"]
    conflict(lambda: submit(old, unsaved_copy))
print("Fresh HTTP revision-only autosaves create/update isolated revision without parent or version changes.")
cli("clear_lock")
assert unsaved == unsaved_copy

# Simulate recovery generation rotation while the authenticated browser
# still holds an otherwise matching original snapshot and version.
before_restore = opened()
baseline = state()
subprocess.check_call(["python3", "-I",
    os.environ["GITHUB_WORKSPACE"] + "/tests/integration/editor-generation.py",
    "rotate", os.environ["MCP_CI_GENERATION_FILE"]])
assert state() == baseline
for request in (
    lambda: heartbeat(before_restore),
    lambda: form_save(before_restore, unsaved_copy),
    lambda: heartbeat(before_restore, unsaved_copy),
    lambda: heartbeat(before_restore, unsaved_copy, combined=True),
    lambda: rest_save(before_restore, unsaved_copy),
    lambda: rest_save(before_restore, unsaved_copy, autosave=True),
):
    assert conflict(request)["reason"] == "editor_generation_conflict"
new_generation = opened()
assert new_generation["token"]["version"] == before_restore["token"]["version"]
assert new_generation["token"]["generation"] != before_restore["token"]["generation"]
assert new_generation["content"] == before_restore["content"]
print("HTTP browser-session proofs invalidated across external generation rotation with unchanged database.")


# Synthetic vendor-shaped transitions and Live Builder saves. The actual
# licensed handlers are not installed or invoked. All test work is retained
# client-side until a fully verified success, not merely HTTP completion.
def metadata_hash(metadata):
    values = ["ci-page-meta-v1", metadata["template"], metadata["builderStatus"],
              metadata["pageOptions"]["layout"], metadata["pageOptions"]["unrelated_fixture"]]
    return hashlib.sha256(json.dumps(values, separators=(",", ":"), ensure_ascii=False).encode()).hexdigest()

def compound(session, body, transition=True, fault="", omit_token=False,
             layout=None, template=None, request_id=None, wrong_hash=False):
    metadata = copy.deepcopy(session["metadata"])
    assert metadata is not None, "Unsupported fixture metadata"
    if layout is None:
        layout = metadata["pageOptions"]["layout"] if transition else "boxed"
    if template is None:
        template = "100-width.php" if transition else "default"
    metadata["template"] = template
    metadata["pageOptions"]["layout"] = layout
    data = {
        "action": "classic_avada_ci_transition" if transition else "fusion_app_save_post_content",
        "post_id": str(ID), "fusion_load_nonce": session["fusion_nonce"],
        "_wpnonce": session["nonce"], "post_content": body, "request_id": request_id or uuid.uuid4().hex,
        "layout": layout, "page_template": template,
        "metadata_hash": "0" * 64 if wrong_hash else metadata_hash(metadata),
    }
    if not omit_token:
        data["classic_avada_ci_token"] = json.dumps(session["token"])
    if fault:
        data["ci_fault"] = fault
    return send(admin, AJAX, form=data)

def direct_template(session):
    return send(admin, AJAX, form={
        "action": "update_page_template_post_meta", "post_id": str(ID),
        "fusion_load_nonce": session["fusion_nonce"], "_wpnonce": session["nonce"],
        "classic_avada_ci_token": json.dumps(session["token"]),
    })

def no_mutation(call, expected_status, expected_result):
    baseline = state()
    status, value = call()
    assert status == expected_status and value["status"] == expected_result, (status, value)
    assert "navigation_allowed" not in value and "token" not in value and "content" not in value
    assert state() == baseline
    return value

session = opened()
# Explicitly change template through the current native form first, so the
# upcoming transition has a real metadata change to verify and roll back.
body = changed(session["content"], "Transition baseline heading")
status, value = send(admin, BASE + "/wp-admin/post.php", form={
    "action": "editpost", "post_ID": str(ID), "_wpnonce": session["nonce"],
    "content": body, "page_template": "default",
    "classic_avada_ci_token": json.dumps(session["token"]),
})
assert status == 200 and value["status"] == "saved", (status, value)
old = opened()
assert old["template"] == "default"
cli("clear_lock")
cli("http_mcp")
unsaved_transition = changed(old["content"], "Preserved unsaved transition")
for transition in (True, False):
    conflict(lambda: compound(old, unsaved_transition, transition=transition))
    no_mutation(lambda: direct_template(old), 403, "refused")
# Preview autosave rejection cannot authorize the subsequent independent
# vendor-shaped template request.
conflict(lambda: heartbeat(old, unsaved_transition))
no_mutation(lambda: direct_template(old), 403, "refused")
fresh = opened()
no_mutation(lambda: direct_template(fresh), 403, "refused")
opposite = "wide" if fresh["metadata"]["pageOptions"]["layout"] == "boxed" else "boxed"
no_mutation(lambda: compound(fresh, unsaved_transition, template="default"), 403, "refused")
no_mutation(lambda: compound(fresh, unsaved_transition, layout=opposite), 403, "refused")
no_mutation(lambda: compound(fresh, unsaved_transition, wrong_hash=True), 403, "refused")
no_mutation(lambda: compound(fresh, unsaved_transition, transition=False, wrong_hash=True), 403, "refused")
for transition in (True, False):
    no_mutation(lambda: compound(fresh, unsaved_transition, transition=transition, omit_token=True), 403, "refused")
cli("other_lock")
session = opened()
assert conflict(lambda: compound(session, unsaved_transition))["reason"] == "editor_lock_conflict"
cli("clear_lock")
print("Stale preview/transition/Live Builder saves and independent template requests refused before persistence.")

for transition in (True, False):
    fresh = opened()
    label = "Transition" if transition else "Live save"
    body = changed(fresh["content"], label + " failure fixture")
    for fault in ("after_content", "after_metadata", "metadata_mismatch"):
        result = no_mutation(lambda: compound(fresh, body, transition=transition, fault=fault), 500, "rolled_back")
        assert result["reason"] in ("synthetic_compound_failure", "compound_metadata_mismatch"), result
        assert "navigation_allowed" not in result
print("Both compound paths rolled back verified parent, metadata, revisions and version after partial failures.")

fresh = opened()
body = changed(fresh["content"], "Reconciled full-width transition")
baseline = state()
operation = uuid.uuid4().hex
status, value = compound(fresh, body, request_id=operation)
assert status == 200 and value["status"] == "saved" and value["parent_updated"], (status, value)
assert value["compound_verified"] and value["navigation_allowed"] and value["request_id"] == operation
assert value["session_id"] == fresh["token"]["session_id"] and value["protocol"] == "ci-compound-ack-v2"
assert value["base_snapshot"] == fresh["token"]["snapshot"] and value["base_version"] == fresh["token"]["version"]
assert value["generation"] == fresh["token"]["generation"] and value["mode"] == "live_transition"
assert value["metadata"]["template"] == "100-width.php" and value["metadata"]["pageOptions"] == fresh["metadata"]["pageOptions"]
assert value["metadata_hash"] == metadata_hash(value["metadata"])
assert value["source_hash"] == hashlib.sha256(body.encode()).hexdigest()
after = state()
assert after["version"] == baseline["version"] + 1 and after["content"] == body
assert opened()["metadata"] == value["metadata"]
conflict(lambda: compound(fresh, body))
no_mutation(lambda: direct_template(fresh), 403, "refused")

fresh = opened()
body = changed(fresh["content"], "Reconciled Live Builder save")
baseline = state()
status, value = compound(fresh, body, transition=False, layout="boxed", template="default")
assert status == 200 and value["status"] == "saved" and value["compound_verified"], (status, value)
assert "navigation_allowed" not in value
after = state()
assert after["version"] == baseline["version"] + 1 and after["content"] == body and after["meta"] != baseline["meta"]
assert opened()["metadata"] == value["metadata"]
assert value["metadata"]["template"] == "default" and value["metadata"]["pageOptions"]["layout"] == "boxed"
assert value["metadata_hash"] == metadata_hash(value["metadata"]) and value["session_id"] == fresh["token"]["session_id"]
conflict(lambda: compound(fresh, body, transition=False))
# Do not depend on the client for the server-bound content limit.
fresh = opened()
oversized = "é" * 65536 + "x"
assert len(oversized.encode("utf-8")) == 131073
for route in (
    lambda: compound(fresh, oversized, transition=False),
    lambda: compound(fresh, oversized),
    lambda: heartbeat(fresh, oversized, combined=True),
):
    result = no_mutation(route, 403, "refused")
    assert result["reason"] == "invalid_editor_submission"
print("Oversized direct requests refused by server at compound and combined Heartbeat entry.")
print("Fresh compound transition and Live Builder-shaped save verified content/template/Page Options and exactly one parent version per save.")
