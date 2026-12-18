"""Real REST/HTTP integration against a disposable WordPress installation."""
import base64
import json
import os
from urllib.request import Request, urlopen
from urllib.error import HTTPError

ROOT = "http://127.0.0.1:8089/?rest_route="
ROUTE = "/mcp/classic-avada"
PROTOCOL = "2025-11-25"
ADMIN = ("ci-admin", os.environ["MCP_ADMIN_PASSWORD"])
EDITOR = ("ci-editor", os.environ["MCP_EDITOR_PASSWORD"])

def request(route, payload=None, credentials=None, session=None, protocol=None):
    headers = {"Accept": "application/json, text/event-stream"}
    if payload is not None:
        headers["Content-Type"] = "application/json"
    if credentials:
        encoded = base64.b64encode(":".join(credentials).encode()).decode()
        headers["Authorization"] = "Basic " + encoded
    if session:
        headers["Mcp-Session-Id"] = session
    if protocol:
        headers["MCP-Protocol-Version"] = protocol
    data = None if payload is None else json.dumps(payload).encode()
    req = Request(ROOT + route, data=data, headers=headers)
    try:
        response = urlopen(req, timeout=20)
    except HTTPError as error:
        response = error
    with response:
        body = response.read()
        return response.status, response.headers, json.loads(body) if body.strip() else None

def rpc(method, params=None, ident=1):
    return {"jsonrpc": "2.0", "id": ident, "method": method, "params": params or {}}

init = rpc("initialize", {
    "protocolVersion": PROTOCOL,
    "capabilities": {},
    "clientInfo": {"name": "classic-avada-integration", "version": "1.0"},
})

for identity in (None, EDITOR):
    status, _, _ = request(ROUTE, init, identity)
    assert status in (401, 403), "Anonymous/editor transport access unexpectedly allowed"

status, headers, body = request(ROUTE, init, ADMIN)
assert status == 200 and "result" in body, f"Initialize failed: {status} {body}"
assert body["result"]["serverInfo"]["name"] == "Classic Avada MCP"
session = headers.get("Mcp-Session-Id")
negotiated = body["result"]["protocolVersion"]
assert negotiated == PROTOCOL, f"Unexpected negotiated version: {negotiated}"
assert session, "Legacy protocol must issue a session ID"
status, _, _ = request(ROUTE, {"jsonrpc": "2.0", "method": "notifications/initialized"}, ADMIN, session, negotiated)
assert status in (200, 202, 204), f"Initialized notification failed: {status}"

def call(method, params=None, ident=2):
    return request(ROUTE, rpc(method, params, ident), ADMIN, session, negotiated)

status, _, body = call("tools/list")
assert status == 200 and "result" in body, f"Tools list failed: {status} {body}"
names = {tool["name"] for tool in body["result"]["tools"]}
assert names == {
    "classic-avada-get-context",
    "classic-avada-list-elements",
    "classic-avada-get-element-schema",
    "classic-avada-list-global-options",
    "classic-avada-get-global-design",
    "classic-avada-preview-global-design",
    "classic-avada-inspect-page",
    "classic-avada-preview-page",
    "classic-avada-get-page-options",
    "classic-avada-preview-page-options",
    "classic-avada-list-builder-families",
    "classic-avada-list-builder-objects",
    "classic-avada-inspect-element-attributes",
    "classic-avada-preview-element-attributes",
    "classic-avada-verify-change-receipt",
    "classic-avada-get-layout",
    "classic-avada-list-layout-conditions",
    "classic-avada-preview-layout",
    "classic-avada-list-menus",
    "classic-avada-inspect-menu",
    "classic-avada-preview-menu-assignments",
    "classic-avada-get-builder-settings",
    "classic-avada-preview-builder-settings",
    "classic-avada-inspect-builder-content",
}, f"Unexpected tool allowlist: {names}"
if os.environ.get("MCP_DESIGN_FIXTURE") == "1":
    def design_call(name, args):
        status, _, body = call("tools/call", {"name": "classic-avada-" + name, "arguments": args})
        assert status == 200 and "result" in body and not body["result"].get("isError"), f"{name} failed: {status} {body}"
        result = body["result"].get("structuredContent")
        return result if result is not None else json.loads(body["result"]["content"][0]["text"])

    ids = ["responsive", "mobile_zoom", "site_width"]
    baseline = design_call("get-global-design", {"ids": ids})
    assert len(baseline["items"]) == 3
    for aliases, expected in [([False, 0, 0.0, "0", "off", "no"], "0"), ([True, 1, 1.0, "1", "on", "yes"], "1")]:
        for value in aliases:
            result = design_call("preview-global-design", {
                "snapshot": baseline["snapshot"],
                "changes": [{"id": field, "value": value} for field in ids[:2]]
            })
            assert [change["after"] for change in result["changes"]] == [expected, expected], f"Wrong normalization for {value!r}"
            assert not result["persisted"]
    for value in [0.5, 2, -1, "0.0", "1.0", "maybe"]:
        for field in ids[:2]:
            status, _, body = call("tools/call", {"name": "classic-avada-preview-global-design", "arguments": {
                "snapshot": baseline["snapshot"], "changes": [{"id": field, "value": value}]
            }})
            assert status >= 400 or "error" in body or body.get("result", {}).get("isError"), f"Invalid alias accepted: {value!r}"
    assert design_call("get-global-design", {"ids": ids}) == baseline, "HTTP preview changed visible design state"
    print("Real HTTP MCP switch aliases, numeric input preparation and non-mutation passed.")
    raise SystemExit(0)

status, _, body = call("tools/call", {"name": "classic-avada-get-context", "arguments": {}})
assert status == 200 and "result" in body and not body["result"].get("isError"), f"Context failed: {status} {body}"
result = body["result"].get("structuredContent")
if result is None:
    result = json.loads(body["result"]["content"][0]["text"])
assert result["abilities_available"] and result["adapter_available"] and not result["write_tools_enabled"]
assert not result["theme"]["active"] and not result["builder"]["installed"]

status, _, body = call("tools/call", {"name": "classic-avada-list-elements", "arguments": {"limit": 101}})
assert status >= 400 or "error" in body or body.get("result", {}).get("isError"), "Schema validation failed"
status, _, body = call("tools/call", {"name": "classic-avada-get-global-design", "arguments": {"ids": ["primary_color"]}})
assert status >= 400 or "error" in body or body.get("result", {}).get("isError"), "Missing native theme should reject Global Design reads"
status, _, body = call("tools/call", {"name": "classic-avada-list-builder-families", "arguments": {}})
assert status == 200 and not body.get("result", {}).get("isError"), "Builder inventory should report missing registrations"
for name, args in [
    ("classic-avada-get-layout", {"layout_id": 0}),
    ("classic-avada-list-layout-conditions", {}),
    ("classic-avada-list-menus", {}),
    ("classic-avada-get-builder-settings", {"family": "forms", "object_id": 1}),
    ("classic-avada-inspect-builder-content", {"family": "forms", "object_id": 1}),
]:
    status, _, body = call("tools/call", {"name": name, "arguments": args})
    assert status >= 400 or "error" in body or body.get("result", {}).get("isError"), f"Missing Classic runtime accepted by {name}"
status, _, _ = request("/avada-mcp/v1/rpc", init, ADMIN)
assert status == 404, "Legacy write-capable endpoint unexpectedly present"
status, _, _ = request("/wp-abilities/v1/abilities/classic-avada/get-context", None, ADMIN)
assert status == 404, "Direct ability REST exposure unexpectedly present"
print("Real HTTP MCP handshake, tool discovery, execution, schema validation and permission checks passed.")
