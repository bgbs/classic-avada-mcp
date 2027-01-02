"""Real REST/HTTP integration against a disposable WordPress installation."""
import base64
import hashlib
import json
import os
from copy import deepcopy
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
expected_names = {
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
    "classic-avada-get-element-schemas",
    "classic-avada-preview-draft-page",
    "classic-avada-verify-draft-plan",
}
local_writer = os.environ.get("MCP_LOCAL_DRAFT_TEST") == "1"
if local_writer:
    expected_names.add("classic-avada-create-draft-page")
assert names == expected_names, f"Unexpected tool allowlist: {names}"
if local_writer or os.environ.get("MCP_DESIGN_FIXTURE") == "1":
    def design_call(name, args):
        status, _, body = call("tools/call", {"name": "classic-avada-" + name, "arguments": args})
        assert status == 200 and "result" in body and not body["result"].get("isError"), f"{name} failed: {status} {body}"
        result = body["result"].get("structuredContent")
        return result if result is not None else json.loads(body["result"]["content"][0]["text"])

    if local_writer:
        context = design_call("get-context", {})
        assert context["write_tools_enabled"] and context["draft_write_scope"] == "explicit_local_only"
        plan = {"title": "CI HTTP draft", "containers": [{"columns": [{"elements": [
            {"kind": "title", "size": "2", "content": "A & B"},
            {"kind": "text", "format": "rich", "content": "<p>Reviewed <strong>text</strong></p>"}
        ]}]}]}
        draft = design_call("preview-draft-page", plan)
        proof = {"plan": plan, "policy_snapshot": draft["policy_snapshot"], "plan_hash": draft["plan_hash"],
                 "receipt": draft["receipt"], "confirm_create": True}
        for bad in [dict(proof, confirm_create=False), dict(proof, plan=dict(plan, title="Tampered")), dict(proof, page_id=1)]:
            status, _, body = call("tools/call", {"name": "classic-avada-create-draft-page", "arguments": bad})
            assert status >= 400 or "error" in body or body.get("result", {}).get("isError"), "Unsafe creation accepted"
        result = design_call("create-draft-page", proof)
        assert result["status"] == "created" and result["persisted"] and result["storage_verified"]
        assert result["post_id"] > 0 and result["post_status"] == "draft" and result["source_hash"] == draft["source_hash"]
        saved_id = result["post_id"]
        duplicate = design_call("create-draft-page", proof)
        assert duplicate["status"] == "duplicate_refused" and duplicate["post_id"] == saved_id and not duplicate["persisted"]
        new_preview = design_call("preview-draft-page", plan)
        proof.update(policy_snapshot=new_preview["policy_snapshot"], plan_hash=new_preview["plan_hash"], receipt=new_preview["receipt"])
        assert design_call("create-draft-page", proof)["status"] == "duplicate_refused"
        inspection = design_call("inspect-page", {"page_id": saved_id})
        assert inspection["source_hash"] == draft["source_hash"] and inspection["document_editable"]
        print("Real HTTP MCP local draft creation, independent byte verification, replay protection and inspection passed.")
        raise SystemExit(0)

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
    ctx = design_call("get-context", {})
    diagnostic = ctx["registry_diagnostics"]
    assert diagnostic["native_helper_available"] and diagnostic["native_helper_reviewed_for_version"]
    assert not diagnostic["ready"] and not diagnostic["native_initialization_attempted"], "Passive context initialized registry"
    listing = design_call("list-elements", {"limit": 100})
    diagnostic = listing["registry_diagnostics"]
    assert listing["registry_ready"] and listing["total"] == 8
    assert {item["id"] for item in listing["items"] if item["render_shortcode_registered"]} == {
        "fusion_builder_container", "fusion_builder_row", "fusion_builder_column", "fusion_title",
        "fusion_text", "fusion_button", "fusion_separator", "fusion_alert",
    }
    assert diagnostic["native_initialization_result"] == "native_helper_ready"
    assert diagnostic["native_initialization_attempted"] and not diagnostic["initialization_forced"]
    assert diagnostic["hooks"]["fusion_builder_before_init"]["fired"] == 1
    assert diagnostic["hooks"]["fusion_builder_wp_loaded"]["fired"] == 1
    assert not diagnostic["admin_request"] and diagnostic["rest_request"]
    assert not diagnostic["full_editor_processing_verified"]
    title = design_call("get-element-schema", {"element": "fusion_title"})
    assert title["schema_context"] == "rest_native_definition_projection"
    assert title["fields"][0]["id"] == "size"
    batch = design_call("get-element-schemas", {"elements": ["fusion_title", "fusion_text", "missing_element"]})
    assert len(batch["items"]) == 3 and not batch["remaining_ids"]
    assert batch["items"][0]["schema"] == title
    assert batch["items"][1]["schema"]["id"] == "fusion_text"
    assert batch["items"][2]["error"] == "element_unavailable"
    page_id = int(os.environ["MCP_REGISTRY_PAGE_ID"])
    index = design_call("inspect-page", {"page_id": page_id})
    source_hash = index["source_hash"]
    text_node = next(item for item in index["items"] if item["element"] == "fusion_text")
    assert text_node["targetable"] and text_node["supported_operations"] == ["replace_text"]
    assert set(text_node["preserved_attribute_names"]) == {"text_color", "id"}
    text_offset = text_node["offset"]
    edits = [{"offset": 0, "attribute": "padding_top_small", "value": "15px"}]
    attributes = design_call("inspect-element-attributes", {"page_id": page_id, "offset": 0})
    assert len(attributes["attributes"]) == 2
    assert any(c["id"] == "margin_bottom_small" and c["op"] == "add" for c in attributes["controls"])
    body = design_call("inspect-element-attributes", {"page_id": page_id, "offset": text_offset})
    assert any(c["op"] == "bind" and c["values"] == ["post_title"] for c in body["controls"])
    heading = next(item for item in index["items"] if item["element"] == "fusion_title")
    title_controls = design_call("inspect-element-attributes", {"page_id": page_id, "offset": heading["offset"]})
    warned = [c["id"] for c in title_controls["controls"] if "render_warning" in c]
    assert warned == ["content_align_small"]
    edits.extend([
        {"offset": heading["offset"], "op": "add", "attribute": "content_align_small", "value": "center"},
        {"offset": 0, "op": "add", "attribute": "margin_bottom_small", "value": "8px"},
        {"offset": text_offset, "op": "bind", "attribute": "element_content", "value": "post_title"},
    ])
    preview = design_call("preview-element-attributes", {"page_id": page_id, "source_hash": source_hash, "edits": edits})
    assert not preview["persisted"] and preview["changes"][0]["after"] == "15px"
    assert [c["op"] for c in preview["changes"]] == ["replace", "add", "add", "bind"]
    assert "source" not in preview and "dynamic_params" not in str(preview)
    verified = design_call("verify-change-receipt", {"kind": "page-attributes", "page_id": page_id,
        "before_hash": preview["before_hash"], "after_hash": preview["after_hash"], "operations": edits, "receipt": preview["receipt"]})
    assert verified["verified"] and not verified["write_supported"]
    warnings = preview["preflight"]["render_warnings"]
    assert [item["attribute"] for item in warnings] == ["content_align_small"]
    assert warnings == verified["preflight"]["render_warnings"]
    ops = [{"op": "replace_text", "target": text_offset, "text": "<p>Revised text</p>"}]
    preview = design_call("preview-page", {"page_id": page_id, "source_hash": source_hash, "operations": ops})
    assert not preview["persisted"]
    verified = design_call("verify-change-receipt", {"kind": "page-structure", "page_id": page_id,
        "before_hash": preview["before_hash"], "after_hash": preview["after_hash"], "operations": ops, "receipt": preview["receipt"]})
    assert verified["verified"] and not verified["write_supported"]
    assert design_call("inspect-page", {"page_id": page_id}) == index, "HTTP page preview changed inspected state"

    # Exercise nested input preparation through the actual MCP Adapter, with creation disabled.
    def rejected(name, args):
        status, _, body = call("tools/call", {"name": "classic-avada-" + name, "arguments": args})
        assert status in (200, 400, 422) and isinstance(body, dict), f"{name} transport failed: {status}"
        assert "error" in body or body.get("result", {}).get("isError") or (
            status != 200 and body.get("code")
        ), f"Invalid {name} request accepted"

    assert not ctx["write_tools_enabled"] and ctx["draft_write_scope"] == "closed"
    column = next(item for item in index["items"] if item["element"] == "fusion_builder_column")
    assert column["accepts_native_insert"]
    button = {"kind": "button", "content": "Details", "anchor": "#details"}
    insert = {"op": "insert_element", "column": column["offset"], "node": button}
    args = {"page_id": page_id, "source_hash": source_hash, "operations": [insert]}
    added = design_call("preview-page", args)
    assert not added["persisted"] and "source" not in added
    assert added["preflight"]["render_warnings"][0]["attribute"] == "anchor"
    assert added["before_hash"] == source_hash and added["after_hash"] != source_hash
    assert len(added["changes"]) == 1 and added["changes"][0]["op"] == "insert_element"
    assert added["changes"][0]["after"] == '[fusion_button link="#details"]Details[/fusion_button]'
    insertion = {"kind": "page-structure", "page_id": page_id, "before_hash": source_hash,
                 "after_hash": added["after_hash"], "operations": [insert], "receipt": added["receipt"]}
    checked = design_call("verify-change-receipt", insertion)
    assert checked["verified"] and not checked["write_supported"] and not checked["persisted"]
    assert checked["after_hash"] == added["after_hash"]
    rejected("verify-change-receipt", dict(insertion, operations=[dict(insert, node=dict(button, content="Changed"))]))
    rejected("preview-page", dict(args, operations=[dict(insert, node=dict(button, anchor="https://example.invalid/"))]))

    layout = {"layout": "responsive", "title": "Responsive fixture", "containers": [{
        "widths": {"large": ["2_3", "1_3"], "medium": ["1_2", "1_2"], "small": ["1_1", "1_1"]},
        "id": "details", "columns": [
            {"elements": [{"kind": "title", "content": "Headline", "size": "3"},
                          dict(button, design=[{"attribute": "size", "value": "large"}])]},
            {"elements": [{"kind": "separator"}, {"kind": "alert", "content": "Notice"}]},
        ],
    }]}
    draft = design_call("preview-draft-page", layout)
    assert draft["post_status"] == "draft" and not draft["persisted"] and not draft["write_supported"]
    assert draft["layout"] == "responsive" and draft["preview_only"]
    assert draft["counts"] == {"containers": 1, "rows": 1, "columns": 2, "elements": 4, "shortcode_nodes": 8}
    source = draft["proposed_source"]
    assert draft["source_hash"] == hashlib.sha256(source.encode("utf-8")).hexdigest()
    assert draft["source_bytes"] == len(source.encode("utf-8"))
    assert '[fusion_builder_container type="flex" id="details"][fusion_builder_row]' in source
    assert '[fusion_title title_type="text" size="3"]Headline[/fusion_title]' in source
    for width in ("2_3", "1_3"):
        assert f'type="{width}" type_medium="1_2" type_small="1_1"' in source
    assert '[fusion_button link="#details" size="large"]Details[/fusion_button]' in source
    assert "[fusion_separator /][fusion_alert]Notice[/fusion_alert]" in source
    proof = {"plan": layout, "policy_snapshot": draft["policy_snapshot"], "plan_hash": draft["plan_hash"],
             "receipt": draft["receipt"]}
    checked = design_call("verify-draft-plan", proof)
    assert checked["verified"] and checked["source_hash"] == draft["source_hash"]
    assert checked["preview_only"] and not checked["persisted"] and not checked["write_supported"]
    tampered = deepcopy(layout)
    tampered["containers"][0]["columns"][0]["elements"][1]["design"][0]["value"] = "small"
    rejected("verify-draft-plan", dict(proof, plan=tampered))
    for partial_widths in (["1_2"], ["1_3", "1_3"]):
        incomplete = deepcopy(layout)
        incomplete["containers"][0]["widths"]["medium"] = partial_widths
        rejected("preview-draft-page", incomplete)
    for override in [{"design": [{"attribute": "unknown", "value": "large"}]},
                     {"anchor": "https://example.invalid/#details"}, {"unreviewed": "ignored"}]:
        invalid = deepcopy(layout)
        invalid["containers"][0]["columns"][0]["elements"][1].update(override)
        rejected("preview-draft-page", invalid)
    assert design_call("inspect-page", {"page_id": page_id}) == index
    print("HTTP MCP responsive draft and native insertion previews, receipt binding and invalid input checks passed.")

    plan = {"title": "Disposable draft plan", "containers": [
        {"columns": [{"elements": [{"kind": "title", "content": "A & B", "size": "2"},
                                   {"kind": "text", "content": "<p>Preview <strong>only</strong></p>", "format": "rich"}]}]},
        {"columns": [{"elements": [{"kind": "text", "content": "Left"}]},
                     {"elements": [{"kind": "text", "content": "Right"}]}]}
    ]}
    draft = design_call("preview-draft-page", plan)
    assert draft["post_status"] == "draft" and not draft["persisted"] and not draft["write_supported"]
    assert draft["counts"] == {"containers": 2, "rows": 2, "columns": 3, "elements": 4, "shortcode_nodes": 11}
    assert 'type="1_2" type_small="1_1"' in draft["proposed_source"]
    assert "A &amp; B" in draft["proposed_source"]
    proof = {"plan": plan, "policy_snapshot": draft["policy_snapshot"], "plan_hash": draft["plan_hash"], "receipt": draft["receipt"]}
    checked = design_call("verify-draft-plan", proof)
    assert checked["verified"] and checked["source_hash"] == draft["source_hash"] and not checked["persisted"]
    bad_plan = dict(plan, title="Altered")
    status, _, body = call("tools/call", {"name": "classic-avada-verify-draft-plan", "arguments": dict(proof, plan=bad_plan)})
    assert status >= 400 or "error" in body or body.get("result", {}).get("isError"), "Tampered draft plan accepted"
    for invalid in [dict(plan, post_status="publish"), dict(plan, page_id=page_id),
                    {"title": "Bad", "containers": [{"columns": [{"elements": [{"kind": "text", "content": "[fusion_code]bad[/fusion_code]"}]}]}]}]:
        status, _, body = call("tools/call", {"name": "classic-avada-preview-draft-page", "arguments": invalid})
        assert status >= 400 or "error" in body or body.get("result", {}).get("isError"), "Unsafe draft plan accepted"
    def unicode_plan(title, content, fmt="plain"):
        return {"title": title, "containers": [{"columns": [{"elements": [{"kind": "text", "content": content, "format": fmt}]}]}]}
    for char in ["Ж", "漢", "🙂"]:
        u = unicode_plan(char * 200, char * 4096)
        result = design_call("preview-draft-page", u)
        assert result["post_title"] == u["title"] and char * 4096 in result["proposed_source"]
        assert result["source_bytes"] == len(result["proposed_source"].encode("utf-8"))
        verified = design_call("verify-draft-plan", {"plan": u, "policy_snapshot": result["policy_snapshot"],
            "plan_hash": result["plan_hash"], "receipt": result["receipt"]})
        assert verified["verified"] and verified["source_hash"] == result["source_hash"]
        rich = "<p>" + char * 4089 + "</p>"
        result = design_call("preview-draft-page", unicode_plan("Rich", rich, "rich"))
        assert rich in result["proposed_source"]
        for invalid in [unicode_plan(char * 201, "OK"), unicode_plan("OK", char * 4097),
                        unicode_plan("Rich", "<p>" + char * 4090 + "</p>", "rich")]:
            status, _, body = call("tools/call", {"name": "classic-avada-preview-draft-page", "arguments": invalid})
            assert status >= 400 or "error" in body or body.get("result", {}).get("isError"), "Unicode character limit not enforced"
    print("Real HTTP MCP Unicode draft character limits and byte accounting passed.")
    print("Real HTTP MCP draft plan compilation and tamper rejection passed.")
    print("Real HTTP MCP lazy registry initialization, schema discovery, page and attribute previews, and receipt verification passed.")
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
