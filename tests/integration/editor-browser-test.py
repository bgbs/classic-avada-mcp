"""Real Chromium DOM/transport tests against the disposable WP bridge.

No licensed Avada browser UI, native vendor scripts or staging access.
All authenticated sessions, route faults and contents are synthetic.
"""
import hashlib
import json
import os
import re
import shutil
import subprocess
from urllib.parse import parse_qs

from playwright.sync_api import sync_playwright, expect

BASE = "http://127.0.0.1:8089"
FIXTURE = BASE + "/wp-content/classic-avada-ci-browser/"
AJAX = "**/wp-admin/admin-ajax.php"
ROOT = os.environ["RUNNER_TEMP"] + "/avada-wp"
ID = os.environ["MCP_CI_HTTP_EDITOR_ID"]
CLI = os.environ["GITHUB_WORKSPACE"] + "/tests/integration/editor-integrity.php"

def state():
    env = dict(os.environ, MCP_CI_INTEGRITY_ID=ID, MCP_CI_INTEGRITY_MODE="state")
    return json.loads(subprocess.check_output(["wp", "--path=" + ROOT, "eval-file", CLI], env=env))

def wait_ready(page):
    expect(page.locator("#status")).to_have_attribute("data-ready", "true", timeout=15000)

def wait_idle(page):
    expect(page.locator("#status")).to_have_attribute("data-pending", "false", timeout=20000)

def status_attr(page, name):
    return page.locator("#status").get_attribute("data-" + name)

def set_heading(page, label):
    body = page.locator("#content").input_value()
    changed = re.sub(r"(\[fusion_title [^\]]+\])[^[]+(\[/fusion_title\])",
                     lambda m: m.group(1) + label + m.group(2), body, count=1)
    assert changed != body
    page.locator("#content").fill(changed)
    return changed

def export(page):
    page.locator("#export").click()
    value = json.loads(page.locator("#exported").input_value())
    assert set(value) == {"content", "template", "builderStatus", "pageOptions"}
    return value

def blocked(page):
    wait_idle(page)
    expect(page.locator("#status")).to_have_attribute("data-blocked", "true")
    expect(page.locator("#save")).to_be_disabled()
    expect(page.locator("#transition")).to_be_disabled()

def review(page):
    page.locator("#review").click()
    expect(page.locator("#reconcile")).to_be_enabled(timeout=15000)
    return json.loads(page.locator("#review-data").text_content())

def action_params(request):
    return {k: v[-1] for k, v in parse_qs(request.post_data or "").items()}

def is_save(response):
    return response.url.endswith("/wp-admin/admin-ajax.php") and action_params(response.request).get("action") == "fusion_app_save_post_content"

def fake_ack(fields):
    t = json.loads(fields["classic_avada_ci_token"])
    m = {"template": fields["page_template"], "builderStatus": "active",
         "pageOptions": {"layout": fields["layout"], "unrelated_fixture": "preserve"}}
    return {
        "protocol": "ci-compound-ack-v2", "mode": "live_save", "status": "saved",
        "parent_updated": True, "revision_id": None, "page_id": t["page_id"],
        "session_id": t["session_id"], "request_id": fields["request_id"],
        "generation": t["generation"], "base_snapshot": t["snapshot"],
        "base_version": t["version"], "version": t["version"] + 1,
        "source_hash": hashlib.sha256(fields["post_content"].encode()).hexdigest(),
        "metadata": m, "metadata_hash": fields["metadata_hash"], "compound_verified": True,
    }

with sync_playwright() as p:
    executable = shutil.which("google-chrome") or shutil.which("chromium") or shutil.which("chromium-browser")
    browser = p.chromium.launch(executable_path=executable, headless=True, args=["--no-sandbox"]) if executable else p.chromium.launch(headless=True)
    context = browser.new_context()
    first = context.new_page()
    first.goto(BASE + "/wp-login.php")
    first.locator("#user_login").fill("ci-admin")
    first.locator("#user_pass").fill("ci-local-only-admin")
    first.locator("#wp-submit").click()
    first.wait_for_url("**/wp-admin/**")
    first.goto(FIXTURE + "index.html")
    wait_ready(first)

    def tab():
        page = context.new_page()
        page.goto(FIXTURE + "index.html")
        wait_ready(page)
        return page

    # Both exact byte boundary and one-byte-over work must remain local,
    # including multibyte text. Invalid size must never start a request.
    oversized = tab()
    original = oversized.locator("#content").input_value()
    baseline = state()
    for content in ("x" * 131072, "é" * 65536):
        oversized.locator("#content").fill(content)
        expect(oversized.locator("#status")).to_have_attribute("data-dirty", "true")
        expect(oversized.locator("#save")).to_be_enabled()
        assert export(oversized)["content"] == content
        too_large = content + "x"
        oversized.locator("#content").fill(too_large)
        expect(oversized.locator("#status")).to_have_attribute("data-dirty", "true")
        expect(oversized.locator("#status")).to_have_attribute("data-unresolved", "false")
        expect(oversized.locator("#submission-warning")).to_contain_text("131,072 UTF-8 byte")
        for button in ("#save", "#transition", "#combined"):
            expect(oversized.locator(button)).to_be_disabled()
        assert export(oversized)["content"] == too_large
        assert state() == baseline
        warnings = []
        def reject_navigation(dialog):
            warnings.append(dialog.type)
            dialog.dismiss()
        oversized.on("dialog", reject_navigation)
        oversized.locator("#leave").click(no_wait_after=True)
        oversized.wait_for_timeout(300)
        assert "beforeunload" in warnings and oversized.url == FIXTURE + "index.html"
        assert export(oversized)["content"] == too_large
        oversized.remove_listener("dialog", reject_navigation)
        oversized.locator("#content").fill(original)
        expect(oversized.locator("#status")).to_have_attribute("data-dirty", "false")
        expect(oversized.locator("#save")).to_be_enabled()
        assert state() == baseline
    # Direct 131073-byte paste into a clean editor is the original report.
    oversized.locator("#content").fill("é" * 65536 + "x")
    expect(oversized.locator("#status")).to_have_attribute("data-dirty", "true")
    expect(oversized.locator("#save")).to_be_disabled()
    assert export(oversized)["content"] == "é" * 65536 + "x"
    oversized.locator("#content").fill(original)
    oversized.close()
    print("Real Chromium: exact 131072-byte and oversized 131073-byte ASCII/UTF-8 work retained, exportable, locally refused and navigation-protected.")

    second, stale = tab(), tab()
    assert len({status_attr(page, "session") for page in (first, second, stale)}) == 3
    assert len({status_attr(page, "version") for page in (first, second, stale)}) == 1
    body = set_heading(first, "Shared browser submission")
    assert set_heading(second, "Shared browser submission") == body
    first.locator("#template").select_option("100-width.php")
    first.locator("#layout").select_option("wide")
    second.locator("#template").select_option("default")
    second.locator("#layout").select_option("boxed")
    before = state()
    with first.expect_response(is_save) as response:
        first.locator("#save").click()
    actual = response.value
    ack = actual.json()
    assert actual.status == 200 and ack["compound_verified"] is True
    blocked(first)
    assert status_attr(first, "dirty") == "false"
    assert state()["version"] == before["version"] + 1 and state()["content"] == body

    # Reproduce the licensed delayed reset window in a real DOM: make both
    # content and Page Options edits immediately after acknowledgment.
    later = set_heading(first, "New text after browser acknowledgment")
    first.locator("#layout").select_option("boxed")
    first.wait_for_timeout(2300)
    expect(first.locator("#status")).to_have_attribute("data-dirty", "true")
    retained = export(first)
    assert retained["content"] == later and retained["pageOptions"]["layout"] == "boxed"
    dialogs = []
    def dismiss_leave(dialog):
        dialogs.append(dialog.type)
        dialog.dismiss()
    first.on("dialog", dismiss_leave)
    first.locator("#leave").click(no_wait_after=True)
    first.wait_for_timeout(300)
    assert "beforeunload" in dialogs and first.url == FIXTURE + "index.html"
    assert export(first) == retained

    # Matching body/version but another editor's metadata/session and op.
    seen = []
    def cross_tab(route):
        fields = action_params(route.request)
        if fields.get("action") != "fusion_app_save_post_content":
            return route.continue_()
        seen.append(fields["request_id"])
        route.fulfill(status=200, content_type="application/json", body=json.dumps(ack))
    second.route(AJAX, cross_tab)
    before = state()
    second.locator("#save").click()
    blocked(second)
    assert seen and seen[0] != ack["request_id"]
    assert export(second)["template"] == "default" and status_attr(second, "dirty") == "true"
    assert state() == before
    second.unroute(AJAX, cross_tab)

    # Independent real HTTP 409, followed by a stale combined Heartbeat.
    stale_body = set_heading(stale, "Stale unsaved browser text")
    original_version = status_attr(stale, "version")
    with stale.expect_response(is_save) as response:
        stale.locator("#save").click()
    assert response.value.status == 409
    blocked(stale)
    assert export(stale)["content"] == stale_body and state() == before
    assert status_attr(stale, "version") == original_version
    # The browser does not send a new parent autosave when blocked. A lock
    # refresh still uses the stale token, and the actual server rejects it.
    stale.locator("#heartbeat").click()
    blocked(stale)
    assert state() == before and status_attr(stale, "version") == original_version
    assert export(stale)["content"] == stale_body

    comparison = review(first)
    assert comparison["unsaved"] == retained
    assert comparison["latest"]["content"] == body
    assert comparison["latest"]["pageOptions"]["layout"] == "wide"
    assert export(first) == retained
    first.locator("#reconcile").click()
    expect(first.locator("#status")).to_have_attribute("data-blocked", "false")

    # A network interruption and an otherwise perfectly matching 200 with
    # nested failure must independently freeze persistence and retain work.
    def broken(route):
        if action_params(route.request).get("action") == "fusion_app_save_post_content":
            route.abort("failed")
        else:
            route.continue_()
    first.route(AJAX, broken)
    first.locator("#save").click()
    blocked(first)
    assert export(first) == retained and state() == before
    first.unroute(AJAX, broken)
    review(first)
    first.locator("#reconcile").click()

    def nested(route):
        fields = action_params(route.request)
        if fields.get("action") != "fusion_app_save_post_content":
            return route.continue_()
        result = fake_ack(fields)
        result["success"] = True
        result["data"] = {"failure": ["Synthetic nested Page Options failure"]}
        route.fulfill(status=200, content_type="application/json", body=json.dumps(result))
    first.route(AJAX, nested)
    first.locator("#save").click()
    blocked(first)
    assert export(first) == retained and state() == before
    first.unroute(AJAX, nested)
    print("Real Chromium: cross-tab acknowledgment, 409, interruption, nested failure, post-ack edits and attempted navigation preserve work.")

    # An interrupted response AFTER real commit is also ambiguous to the
    # client. Retain work and require review instead of automatically replaying.
    lost = tab()
    lost_body = set_heading(lost, "Committed but response lost")
    before_lost = state()
    def lose_response(route):
        if action_params(route.request).get("action") != "fusion_app_save_post_content":
            return route.continue_()
        committed = route.fetch()
        assert committed.status == 200 and committed.json()["compound_verified"] is True
        route.abort("failed")
    lost.route(AJAX, lose_response)
    lost.locator("#save").click()
    blocked(lost)
    stored = state()
    assert stored["version"] == before_lost["version"] + 1 and stored["content"] == lost_body
    assert export(lost)["content"] == lost_body and status_attr(lost, "dirty") == "true"
    assert lost.locator("#save").is_disabled()
    lost.unroute(AJAX, lose_response)
    recovered = review(lost)
    assert recovered["latest"]["content"] == lost_body and recovered["unsaved"]["content"] == lost_body
    assert state() == stored
    print("Real Chromium: lost response after verified server commit retained local work and blocked replay until review.")

    # Undo to the original while the save is pending, then lose its
    # response. Exercise both a request that never commits and a real
    # commit with a lost response. The apparent clean state must not
    # authorize navigation or discard the submitted form.
    for committed in (False, True):
        undone = tab()
        original = undone.locator("#content").input_value()
        original_form = export(undone)
        submitted_body = set_heading(undone, "Undo during " + ("committed" if committed else "uncommitted") + " save")
        submitted_form = export(undone)
        baseline = state()
        def undo_and_lose(route):
            fields = action_params(route.request)
            if fields.get("action") != "fusion_app_save_post_content":
                return route.continue_()
            assert fields["post_content"] == submitted_body
            if committed:
                response = route.fetch()
                assert response.status == 200 and response.json()["compound_verified"] is True
            # Real DOM input while fetch is still in flight.
            undone.locator("#content").fill(original)
            route.abort("failed")
        undone.route(AJAX, undo_and_lose)
        undone.locator("#save").click()
        blocked(undone)
        expect(undone.locator("#status")).to_have_attribute("data-dirty", "false")
        expect(undone.locator("#status")).to_have_attribute("data-unresolved", "true")
        expect(undone.locator("#dirty")).to_contain_text("Save outcome unresolved")
        assert export(undone) == original_form
        undone.locator("#export-recovery").click()
        recovery = json.loads(undone.locator("#recovery-data").input_value())
        assert recovery == {"current": original_form, "unresolvedOutcome": True,
                            "submittedWithoutVerifiedOutcome": submitted_form}
        stored = state()
        if committed:
            assert stored["version"] == baseline["version"] + 1 and stored["content"] == submitted_body
        else:
            assert stored == baseline
        warnings = []
        def dismiss_unresolved(dialog):
            warnings.append(dialog.type)
            dialog.dismiss()
        undone.on("dialog", dismiss_unresolved)
        undone.locator("#leave").click(no_wait_after=True)
        undone.wait_for_timeout(300)
        assert "beforeunload" in warnings and undone.url == FIXTURE + "index.html"
        assert state() == stored
        undone.remove_listener("dialog", dismiss_unresolved)
        undone.unroute(AJAX, undo_and_lose)
        comparison = review(undone)
        assert comparison["latest"]["content"] == stored["content"]
        assert comparison["unsaved"] == original_form
        assert comparison["submittedWithoutVerifiedOutcome"] == submitted_form
        assert status_attr(undone, "unresolved") == "true"
        undone.locator("#reconcile").click()
        expect(undone.locator("#status")).to_have_attribute("data-unresolved", "false")
        expect(undone.locator("#status")).to_have_attribute("data-dirty", "true" if committed else "false")
        expect(undone.locator("#save")).to_be_enabled()
        assert state() == stored
        if committed:
            # Select the now-reviewed stored text rather than leaving a
            # deliberately dirty tab behind in the disposable fixture.
            undone.locator("#content").fill(stored["content"])
        undone.close()
    print("Real Chromium: undo to original with lost response warns despite clean equality, preserves both forms, and requires reconciliation with actual stored result.")

    # A current combined Heartbeat may save the parent but cannot issue a
    # refreshed token or acknowledge the unsaved template/options form.
    combined = tab()
    combo_body = set_heading(combined, "Combined heartbeat browser text")
    combined.locator("#layout").select_option("boxed")
    old_session, old_version = status_attr(combined, "session"), status_attr(combined, "version")
    before_combo = state()
    combined.locator("#combined").click()
    blocked(combined)
    assert state()["version"] == before_combo["version"] + 1 and state()["content"] == combo_body
    assert status_attr(combined, "version") == old_version and status_attr(combined, "session") == old_session
    assert status_attr(combined, "dirty") == "true" and export(combined)["content"] == combo_body
    cmp = review(combined)
    assert cmp["latest"]["pageOptions"]["layout"] == "wide"
    assert cmp["unsaved"]["pageOptions"]["layout"] == "boxed"
    combined.locator("#reconcile").click()
    # Intentionally incompatible metadata: transition preserves layout and
    # uses the full-width fixture template. It must not silently navigate.
    before_bad = state()
    combined.locator("#transition").click()
    blocked(combined)
    assert combined.url == FIXTURE + "index.html" and state() == before_bad
    assert export(combined)["pageOptions"]["layout"] == "boxed"
    cmp = review(combined)
    combined.locator("#layout").select_option(cmp["latest"]["pageOptions"]["layout"])
    combined.locator("#template").select_option("100-width.php")
    combined.locator("#reconcile").click()
    set_heading(combined, "Explicitly reconciled browser transition")
    combined.locator("#transition").click()
    expect(combined.locator("#arrived")).to_be_visible(timeout=15000)
    assert state()["version"] == before_bad["version"] + 1
    assert "Explicitly reconciled browser transition" in state()["content"]
    print("Real Chromium: combined Heartbeat retains original snapshot; incompatible metadata blocks transition; explicit reconciliation allows verified navigation.")
    context.close()
    browser.close()
