'use strict';

// Manual, repository-only Playwright client. Loading this file has no side effects.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { isDeepStrictEqual } = require('node:util');

const STANDARD = '/?rest_route=/mcp/classic-avada';
const LAB = STANDARD + '-lab';
const NONCE = '/wp-admin/admin-ajax.php?action=rest-nonce';
const PROTOCOL = '2025-11-25';
const TOOLS = ['classic-avada-lab-preview-draft-edits', 'classic-avada-lab-apply-draft-edits',
  'classic-avada-lab-revert-draft-edit'];
const HEADING = 'Local beta MCP heading';
const WRITES = ['apply', 'replay', 'revert', 'replay-revert'];
const positive = value => Number.isSafeInteger(value) && value > 0;
const hash = value => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
class Refusal extends Error {}
function check(ok, code) { if (!ok) throw new Refusal(code); }

// Save only projected proof fields. Never persist headers, session IDs, login
// state, raw RPC responses, original page text or errors from the transport.
function projectProof(proof, id, operation) {
  check(proof?.page_id === id && hash(proof.snapshot) && hash(proof.source_hash) &&
    hash(proof.after_hash) && proof.source_hash !== proof.after_hash &&
    positive(proof.receipt?.expires_at) && hash(proof.receipt.signature), 'invalid_proof');
  const { snapshot, source_hash, after_hash } = proof;
  const { expires_at, signature } = proof.receipt;
  const result = { page_id:id, snapshot, source_hash, after_hash, receipt:{ expires_at, signature } };
  if (operation) {
    check(isDeepStrictEqual(proof.operations, [operation]), 'operation_mismatch');
    result.operations = [operation];
  } else {
    check(positive(proof.revision_id), 'invalid_revert_revision');
    result.revision_id = proof.revision_id;
  }
  return result;
}

async function connect(request, route, nonce) {
  const headers = { Accept:'application/json, text/event-stream', 'Content-Type':'application/json', 'X-WP-Nonce':nonce };
  let id = 0;
  async function rpc(method, params, notify = false) {
    const payload = { jsonrpc:'2.0', method };
    if (!notify) Object.assign(payload, { id:++id, params });
    const response = await request(route, headers, payload);
    if (notify) return;
    const body = JSON.parse(response.text);
    check(body.id === payload.id && body.jsonrpc === '2.0' && !body.error && body.result &&
      !body.result.isError, 'rpc_failed');
    if (method === 'initialize') {
      const name = route === LAB ? 'Classic Avada local draft lab' : 'Classic Avada MCP';
      check(response.session && body.result.protocolVersion === PROTOCOL &&
        body.result.serverInfo?.name === name, 'unexpected_server');
      headers['Mcp-Session-Id'] = response.session;
      headers['MCP-Protocol-Version'] = PROTOCOL;
    }
    return body.result;
  }
  await rpc('initialize', { protocolVersion:PROTOCOL, capabilities:{},
    clientInfo:{ name:'local-licensed-lab', version:'1.0' } });
  await rpc('notifications/initialized', null, true);
  const list = await rpc('tools/list', {});
  const names = list.tools.map(tool => tool.name);
  if (route === LAB) {
    check(!list.nextCursor && names.length === TOOLS.length && TOOLS.every(name => names.includes(name)),
      'unexpected_lab_tools');
  }
  return async (name, args) => {
    check(names.includes(name), 'missing_tool');
    const result = await rpc('tools/call', { name, arguments:args });
    return result.structuredContent ?? JSON.parse(result.content[0].text);
  };
}

module.exports = function draftClient(page, { origin, ownedDraftId:id, allowWrites = false }) {
  check(positive(id), 'one_positive_owned_draft_id_required');
  check(typeof origin === 'string' && /^http:\/\/127\.0\.0\.1:[1-9][0-9]{0,4}$/.test(origin) &&
    Number(origin.split(':')[2]) <= 65535 && Number(origin.split(':')[2]) !== 80, 'invalid_loopback_origin');
  function checkPage() {
    const url = new URL(page.url());
    check(url.origin === origin && !url.username && !url.password && url.pathname.startsWith('/wp-admin/'),
      'local_admin_page_required');
  }
  checkPage();
  const temp = fs.realpathSync(os.tmpdir());
  const repo = fs.realpathSync(path.resolve(__dirname, '../..'));
  check(temp !== repo && !temp.startsWith(repo + path.sep), 'private_external_temp_required');
  const dir = fs.mkdtempSync(path.join(temp, 'classic-avada-lab-'));
  const initial = fs.lstatSync(dir);
  function verifyDir() {
    const s = fs.lstatSync(dir);
    check(s.isDirectory() && s.uid === process.getuid() && (s.mode & 0o777) === 0o700 &&
      s.dev === initial.dev && s.ino === initial.ino && fs.realpathSync(dir) === dir, 'unsafe_temp_directory');
  }
  verifyDir();
  function record(name, value) {
    verifyDir();
    fs.writeFileSync(path.join(dir, name + '.json'), JSON.stringify(value), { flag:'wx', mode:0o600, flush:true });
  }
  let busy = false, blocked = false, preview, update, reverted = false;

  async function run(action = 'list', confirmation) {
    if (busy) return { ok:false, reason:'client_busy' };
    busy = true;
    let sent = false, http;
    try {
      check(['list', 'inspect', 'preview', ...WRITES].includes(action), 'invalid_action');
      const writing = WRITES.includes(action);
      const replay = action === 'replay' || action === 'replay-revert';
      const undo = action === 'revert' || action === 'replay-revert';
      const summary = { action, ownedDraftId:id };
      verifyDir();
      if (writing) {
        check(allowWrites === true && !blocked && preview && confirmation === preview.proof.after_hash,
          'explicit_approval_required');
        check((action === 'apply' ? !update : !!update) && reverted === (action === 'replay-revert'),
          'wrong_sequence');
      }
      async function request(route, headers, data) {
        checkPage();
        check([STANDARD, LAB, NONCE].includes(route), 'invalid_route');
        const response = await page.request.fetch(origin + route, {
          headers, method:data ? 'POST' : 'GET', data, maxRetries:0, maxRedirects:0,
          failOnStatusCode:false, timeout:30000,
        });
        try {
          http = response.status();
          const notification = data?.method === 'notifications/initialized';
          check(http === 200 || (notification && [202,204].includes(http)), 'http_refused');
          const text = await response.text();
          check(text.length < 2e6, 'response_too_large');
          return { text, session:response.headers()['mcp-session-id'] };
        } finally { await response.dispose(); }
      }
      const nonce = (await request(NONCE, {})).text.trim();
      check(/^[a-zA-Z0-9]{10}$/.test(nonce), 'rest_nonce_unavailable');
      const invoke = await connect(request, LAB, nonce);
      if (action === 'list') return { ...summary, ok:true, tools:[...TOOLS] };
      const read = await connect(request, STANDARD, nonce);
      const inspect = () => read('classic-avada-inspect-page', { page_id:id });
      const src = await inspect();
      check(src.page_id === id && src.document_editable === true && hash(src.source_hash), 'inspection_failed');
      const titles = src.items.filter(item => item.targetable && item.element === 'fusion_title' &&
        Number.isSafeInteger(item.offset) && item.offset >= 0 && item.supported_operations.includes('replace_text'));
      if (action === 'inspect') return { ...summary, ok:true, titleOffsets:titles.map(item => item.offset) };
      if (action === 'preview') {
        check(!preview && titles.length > 0, 'new_preview_unavailable');
        const operation = { op:'replace_text', target:titles[0].offset, text:HEADING };
        const args = { page_id:id, source_hash:src.source_hash, operations:[operation] };
        const comparison = await read('classic-avada-preview-page', args);
        const result = await invoke(TOOLS[0], args);
        check(result.status === 'previewed', result.reason === 'editor_lock_present' ? 'editor_lock_present' : 'preview_refused');
        const proof = projectProof(result.proof, id, operation);
        check(result.persisted === false && positive(result.version) && [1,2].includes(result.new_revisions) &&
          proof.source_hash === src.source_hash && comparison.persisted === false &&
          comparison.before_hash === src.source_hash && comparison.after_hash === proof.after_hash &&
          result.changes?.length === 1 && result.changes[0].after === HEADING, 'preview_mismatch');
        record('preview', { proof, version:result.version });
        preview = { proof, version:result.version };
        return { ...summary, ok:true, target:operation.target, after:HEADING, afterHash:proof.after_hash,
          expectedNewRevisions:result.new_revisions, version:result.version };
      }

      const proof = undo ? update.revertProof : preview.proof;
      check(proof.receipt.expires_at > Math.floor(Date.now() / 1000), 'expired_proof');
      check(src.source_hash === (replay ? proof.after_hash : proof.source_hash), 'unexpected_current_source');
      // A replay is possible only after a verified commit, with different current bytes.
      const args = undo ? { proof, confirm_revert:true } : { proof, confirm_edit:true };
      record(action + '-attempt', { id, action, at:Date.now() });
      sent = blocked = true;
      const result = await invoke(undo ? TOOLS[2] : TOOLS[1], args);
      if (replay) {
        check(result.status === 'refused' && result.reason === 'stale_snapshot', 'unexpected_replay_outcome');
      } else {
        check(result.status === (undo ? 'reverted' : 'updated') && result.selected_storage_verified === true &&
          result.source_hash === proof.after_hash && result.version === preview.version + (undo ? 2 : 1) &&
          positive(result.revision_count), 'unverified_save');
      }
      const saved = replay ? { status:'refused', reason:'stale_snapshot' } :
        { status:result.status, version:result.version, revisions:result.revision_count };
      if (action === 'apply') {
        const revertProof = projectProof(result.revert_proof, id);
        check(revertProof.source_hash === proof.after_hash && revertProof.after_hash === proof.source_hash,
          'unexpected_revert_proof');
        record(action, { ...saved, revertProof });
        update = { revertProof };
      } else record(action, saved);
      const fresh = await inspect();
      check(fresh.page_id === id && fresh.source_hash === proof.after_hash, 'postcheck_failed');
      if (action === 'revert') reverted = true;
      blocked = false;
      return { ...summary, ...saved, ok:true, inspectionMatched:true };
    } catch (error) {
      return { ok:false, reason:error instanceof Refusal ? error.message : 'client_or_transport_error',
        http, submissionAttempted:sent, retry:false };
    } finally { busy = false; }
  }
  return { dir, run };
};
