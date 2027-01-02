/**
 * Disposable licensed editor companion. Only the fixture's top-level editor
 * receives this script and its original server-bound proof. No vendor files,
 * AJAX globals or save filters are replaced. The PHP gate remains authoritative.
 */
(() => {
  'use strict';
  const cfg = window.ClassicAvadaLab;
  if (window !== window.top || !cfg || !['backend', 'live'].includes(cfg.mode) ||
      !['127.0.0.1', 'localhost', '[::1]'].includes(location.hostname)) return;

  const live = cfg.mode === 'live';
  const proof = JSON.stringify(cfg.token);
  const token = JSON.parse(proof);
  const baseline = structuredClone(cfg.baseline);
  const $ = (selector, root = document) => root.querySelector(selector);
  const bytes = text => new TextEncoder().encode(text);
  const digest = async text => Array.from(new Uint8Array(
    await crypto.subtle.digest('SHA-256', bytes(text))
  ), n => n.toString(16).padStart(2, '0')).join('');
  const conflict = 'This page has changed since you opened it. Your changes have not been saved. Reload the page to review the latest version before continuing.';
  const unknown = 'Save outcome unknown. Keep this tab open, export both copies and compare with the stored draft. No automatic retry.';
  const limit = 131072;
  let newerInput = false, earlyInput = false;
  let recovery, verifiedSubmission;
  let initial, acknowledged, pending, submitted, blocked = false, unresolved = false;
  let revision = 0, lastInput = 0, mounted = false, ready = false, captureFailed = false;
  let lastState, hydrationStart, inputRevision = 0, statusText = 'Waiting for the licensed editor…';
  const seen = new WeakSet();
  const panel = document.createElement('aside');
  panel.id = 'ca-lab';
  panel.setAttribute('aria-label', 'Local draft protection');
  panel.innerHTML = '<strong>Local draft</strong><span id="ca-status" role="status" aria-live="polite"></span>' +
    '<div><button type="button" id="ca-save">Save draft</button>' +
    '<button type="button" id="ca-exit"></button><button type="button" id="ca-export">Export</button>' +
    '<button type="button" id="ca-review">Review stored draft</button></div>' +
    '<textarea id="ca-copy" aria-label="Copy local work" autocomplete="off" readonly hidden></textarea>';
  const ui = id => $('#' + id, panel);
  ui('ca-exit').textContent = live ? 'Save & exit' : 'Save & open Live';

  function local(value) {
    const url = new URL(value, location.href);
    if (!value || url.origin !== location.origin || url.username || url.password) throw Error('Invalid local endpoint.');
    return url.href;
  }
  function focusDraft() {
    if (live) return Number(window.FusionApp?.getPost('post_id')) === token.page_id;
    return Number($('#post_ID')?.value) === token.page_id;
  }
  function frame() { return $('#fb-preview')?.contentDocument; }
  function visible(element) { return !!element?.getClientRects().length; }
  function modalOpen() {
    return [...document.querySelectorAll('.fusion-builder-modal-save,.fusion-builder-dialog,.fusion-builder-modal-top-container')].some(visible);
  }

  // Never export the form itself, authentication fields, app configuration
  // or diagnostic request objects. Preserve unrecognized design keys and
  // large local inputs even if the save validator refuses them.
  const sensitive = /nonce|token|password|secret|credential|signature|api[_-]?key|authorization|cookie/i;
  function copyDesign(data) {
    return JSON.parse(JSON.stringify(data, (k, v) => sensitive.test(k) ? undefined : v));
  }
  const knownFields = new Set(('type element_type cid created multi params container allow_generator inline_editor ' +
    'layout values dynamic_params parent view element_content rows column_shortcode selectors markup noTemplate editLabel inlineEditors').split(' '));
  function modelState() {
    // Take inert design parameters, not view/controller objects or their
    // transport configuration. Keep unknown element design parameters.
    return (window.FusionPageBuilderElements?.models || []).map(m => copyDesign({
      id: m.cid, parent: m.get('parent'), element: m.get('element_type'), params: m.get('params'),
      layout: m.get('layout'), values: m.get('values'), dynamic: m.get('dynamic_params'),
      unknown: Object.fromEntries(Object.entries(m.attributes).filter(([key]) => !knownFields.has(key)))
    }));
  }
  function editor(id) {
    const t = window.tinymce?.get(id);
    return t?.initialized && !t.isHidden() ? t : null;
  }
  function recoverControls() {
    const inputs = document.querySelectorAll('.fusion-builder-dialog :is(input,textarea,select), .fusion-builder-modal :is(input,textarea,select), #fusion-builder-sections-po :is(input,textarea,select)');
    return [...inputs].filter(el => el.type !== 'password' && el.type !== 'hidden' &&
      (el.name || el.id) && !sensitive.test(el.name + el.id))
      .map(el => [el.name || el.id,el.value,el.checked]);
  }
  function read() {
    const el = $('#content');
    const app = window.FusionApp;
    const f = live ? frame() : null;
    const data = live ? app.data.postMeta : null;
    const pageOptions = live ? copyDesign(data._fusion || {}) :
      [...new FormData($('#post')).entries()].filter(([k,v]) =>
        typeof v === 'string' && !sensitive.test(k) &&
        /^(_fusion\[|_fusion_builder_custom_css$|_fusion_google_fonts$)/.test(k));
    const visual = live ? undefined : editor('content')?.getContent();
    // TinyMCE's paragraph wrappers are absent from the submitted WordPress
    // source. Preserve both representations and measure the actual payload.
    const content = live ? app.getPost('post_content') :
      visual === undefined ? el.value : window.wp.editor.removep(visual);
    const modal = editor('element_content')?.getContent() ?? $('#element_content')?.value;
    const inline = f ? [...f.querySelectorAll('.fusion-live-editable')].map(e => e.innerHTML) : [];
    return {
      content, pageOptions, inline, model: modelState(),
      ...(modal !== undefined && modalOpen() ? { openElement: modal } : {}),
      template: live ? data._wp_page_template ?? baseline.template : $('#page_template')?.value,
      builderStatus: live ? data.fusion_builder_status : $('#fusion_use_builder')?.value,
      title: live ? app.getPost('post_title') : $('#title')?.value,
      status: live ? app.getPost('post_status') : $('#post_status')?.value,
      ...(live ? { metadata: copyDesign(data) } : { sourceField: el.value, visual })
    };
  }
  function capture() {
    const work = read();
    const encoded = JSON.stringify(work);
    if (lastState !== encoded) { lastState = encoded; revision++; }
    captureFailed = false;
    return work;
  }
  function dirty() {
    return earlyInput || newerInput || captureFailed || (ready && (acknowledged !== lastState || modalOpen() ||
      (live && window.FusionApp?.hasContentChanged())));
  }
  function protectedWork() { return !!(dirty() || pending || unresolved || recovery?.unfinished); }
  function sizeProblem(value) {
    if (typeof value !== 'string') return 'Missing Builder source.';
    const raw = bytes(value);
    if (raw.length > limit) return 'More than 131,072 UTF-8 bytes. Shorten the source or export it.';
    if (new TextDecoder('utf-8',{fatal:true,ignoreBOM:true}).decode(raw) !== value) return 'Cannot send this text losslessly.';
    return '';
  }
  function eligibility(work) {
    if (!ready || captureFailed || !focusDraft()) return 'Waiting for a complete draft.';
    if (earlyInput) return 'Work began during editor initialization. Export it before reopening.';
    if (!live && work.sourceField !== initial.sourceField && work.content !== work.sourceField) {
      return 'The source field and visual editor disagree. Export both before reviewing.';
    }
    if (modalOpen()) return 'Finish editing the open element before saving the page.';
    if (work.model.some(m => Object.keys(m.unknown).length || Object.keys(m.dynamic || {}).length)) {
      return 'Unreviewed Builder model. Export the changed fields for review.';
    }
    if (work.status !== 'draft' || work.builderStatus !== 'active' || work.title !== initial.title ||
        work.template !== initial.template || work.template !== baseline.template) {
      return 'Only the active draft with its original title and template can be saved here.';
    }
    if (!live && JSON.stringify(work.pageOptions) !== JSON.stringify(initial.pageOptions)) {
      return 'Backend Page Options changed. Export your work before reviewing those settings.';
    }
    if (live) {
      const app = window.FusionApp;
      if (!$('#fusion-post-status-draft')?.checked || !frame()?.body ||
          Object.entries(app.contentChanged || {}).some(([scope, flags]) =>
            Object.keys(flags || {}).some(k => scope !== 'page' || !['builder-content','page-option'].includes(k))) ||
          Object.keys(app.customSave || {}).length) return 'Only draft content and page layout are supported.';
      const rest = x => {
        const m = structuredClone(x.metadata);
        if (m._fusion) delete m._fusion.layout;
        return JSON.stringify(m);
      };
      if (rest(work) !== rest(initial) || !['', 'default','wide','boxed'].includes(work.pageOptions.layout ?? '')) {
        return 'Unsupported Page Options. Export the changed form for review.';
      }
    }
    return sizeProblem(work.content) || (!live && sizeProblem(work.sourceField)) ||
      (live && work.inline.some(v => bytes(v).length > limit) ? 'Inline content exceeds 131,072 bytes.' : '');
  }
  function render(message) {
    if (message !== undefined) statusText = message;
    let reason = '';
    try {
      if (ready) reason = eligibility(capture());
    } catch {
      captureFailed = true;
      reason = 'Cannot read the full editor state. Finish the open edit or export before leaving.';
    }
    recovery?.sync([revision,newerInput,earlyInput,unresolved].join('/'),ready && !captureFailed,!!pending);
    if (recovery?.unavailable) reason = 'Waiting for encrypted recovery. Saving is paused.';
    panel.dataset.ready = String(ready);
    panel.dataset.dirty = String(!!dirty());
    panel.dataset.pending = String(!!pending);
    panel.dataset.blocked = String(blocked);
    panel.dataset.unresolved = String(unresolved);
    panel.dataset.eligible = String(ready && !blocked && !pending && !reason);
    ui('ca-save').disabled = ui('ca-exit').disabled = panel.dataset.eligible !== 'true';
    ui('ca-review').disabled = !!pending;
    const messageText = (!blocked && !pending && reason) ||
      (dirty() && !pending && !unresolved ? 'Unsaved changes. ' + statusText : statusText);
    // Do not announce identical content on every readiness poll.
    if (ui('ca-status').textContent !== messageText) ui('ca-status').textContent = messageText;
  }
  function noteInput() {
    lastInput = Date.now();
    revision++;
    if (ready) render();
  }
  function freeze(reason) {
    blocked = true;
    if (pending?.sent) unresolved = true;
    render(reason);
  }
  function localWork(strict = false) {
    let current;
    try { current = capture(); }
    catch (error) {
      if (strict) throw error;
      current = { lastReadable: lastState && JSON.parse(lastState), source: $('#content')?.value };
    }
    const unknownOutcome = unresolved || !!pending?.sent || !!pending?.checkpointing;
    return { current, controls: recoverControls(), earlyInput, newerInput,
      baseline, unresolvedOutcome: unknownOutcome, verifiedSubmission,
      submittedWithoutVerifiedOutcome: unknownOutcome ? submitted : null };
  }
  function exportWork() {
    const area = ui('ca-copy');
    area.value = JSON.stringify(localWork(), null, 2);
    area.hidden = false;
    area.focus();
    area.select();
  }

  // Live serializes the column type twice and reorders empty attributes.
  // Keep the stored opening bytes when both sets compare equal. Reject
  // conflicting duplicates and other unreviewed syntax at the PHP gate.
  function preserveSource(source) {
    const split = /(\[[^\[\]]+\])/g;
    const base = baseline.content.split(split);
    const parts = source.split(split);
    if (base.length !== parts.length) return source;
    const column = tag => {
      if (!tag.startsWith('[fusion_builder_column ')) return;
      const map = new Map();
      const rest = tag.slice('[fusion_builder_column'.length,-1)
        .replace(/ ([a-z_]+)="([^"]*)"/g,(pair,key,value) => {
          if (map.has(key) && (key !== 'type' || map.get(key) !== value)) return pair;
          map.set(key,value);
          return '';
        });
      return rest ? undefined : JSON.stringify([...map].sort());
    };
    return parts.map((part,i) => {
      const old = base[i];
      if (old === part) return old;
      if (i % 2) {
        const stored = column(old);
        if (stored && stored === column(part)) return old;
        if (part.startsWith('[fusion_text ') && old.replace(/ [a-z_-]+=""/g,'') === part) return old;
      } else if (base[i-1]?.startsWith('[fusion_text') && /^[^\[\]<>]+$/.test(old) &&
          part.trim() === '<p>' + old.trim() + '</p>') return old;
      return part;
    }).join('');
  }

  function prepare() {
    let fields;
    if (live) {
      const app = window.FusionApp;
      if (!app.hasContentChanged('page')) throw Error('No settled Live changes. Finish inline edits before saving.');
      const native = app.getAjaxData('fusion_app_save_post_content');
      const allowed = ['post_id','fusion_load_nonce','custom','builder_id','query','action','post_content','meta_values','option_name'];
      if (Object.keys(native).some(k => !allowed.includes(k)) || native.custom ||
          native.action !== 'fusion_app_save_post_content' || Number(native.post_id) !== token.page_id ||
          (!native.post_content && !native.meta_values)) throw Error('Unreviewed Live payload. Export and review the draft.');
      fields = new URLSearchParams(window.jQuery.param(native));
    } else {
      // Let the real TinyMCE instance run its WordPress save callbacks first.
      editor('content')?.save();
      fields = new URLSearchParams(new FormData($('#post')));
      fields.set('save', $('#save-post')?.value || 'Save Draft');
      fields.set('wp-preview', '');
      if (fields.get('action') !== 'editpost' || fields.get('post_status') !== 'draft') throw Error('Unsafe form action.');
    }
    const current = capture();
    const problem = eligibility(current);
    if (problem) throw Error(problem);
    const field = live ? 'post_content' : 'content';
    const changed = key => JSON.stringify(current[key]) !== JSON.stringify(initial[key]);
    if (live) {
      // Native payloads are conditional. Never claim the omitted part of
      // a form was saved while inline edits or options are still settling.
      if ((!fields.has(field) && (changed('model') || changed('content') || changed('inline'))) ||
          (!fields.has('meta_values') && changed('metadata')) ||
          (fields.has(field) && fields.get(field) !== current.content)) {
        throw Error('The Live payload does not include every visible change. Finish the edit and review.');
      }
    } else if (changed('model') && !changed('content')) {
      throw Error('Builder changes have not reached the editor yet. Review the content before saving.');
    }
    const content = fields.has(field) ? preserveSource(fields.get(field).replace(/\r\n?/g, '\n')) : baseline.content;
    if (changed('model') && content === baseline.content) {
      throw Error('A model change is missing from the submission. Export and review before saving.');
    }
    if (live && changed('inline') && content === baseline.content) {
      throw Error('Inline text has not reached the submission. Export and review before saving.');
    }
    const text = value => {
      const node = document.createElement('template');
      node.innerHTML = value;
      return node.content.textContent.trim();
    };
    if (!window.ClassicAvadaSourceCovered(baseline.content,content,initial,current,text)) {
      throw Error('The submitted text does not match one settled element. Export and review before saving.');
    }
    if (fields.has(field)) fields.set(field, content);
    if (sizeProblem(content)) throw Error(sizeProblem(content));
    const intent = JSON.stringify({ content, template: baseline.template, builderStatus: 'active',
      layout: live && fields.has('meta_values') ? current.pageOptions.layout ?? baseline.layout : baseline.layout });
    return { current, fields, content, intent };
  }

  async function submit(mode) {
    if (!ready || blocked || pending || recovery?.unavailable) return;
    const operation = { id: crypto.randomUUID().replaceAll('-', ''), sent: false, inputRevision };
    pending = operation;
    render('Checking draft…');
    try {
      // Do not call the original completion path. It may navigate before
      // reporting success, or clear work entered during its delayed reset.
      if (live) frame()?.activeElement?.blur();
      const start = Date.now();
      while (Date.now() - lastInput < 950) {
        if (Date.now() - start > 2600) throw Error('Finish the current edit and save again.');
        await new Promise(resolve => setTimeout(resolve, 100));
      }
      if (inputRevision !== operation.inputRevision || blocked) {
        throw Error('The form changed while preparing. Review before saving.');
      }
      const current = capture();
      const problem = eligibility(current);
      if (problem) throw Error(problem);
      const send = prepare();
      const sentState = lastState, generation = revision;
      const [sourceHash, intentHash] = await Promise.all([digest(send.content),digest(send.intent)]);
      capture();
      if (blocked || revision !== generation || lastState !== sentState) throw Error('The form changed while preparing. Review before saving.');
      const body = send.fields;
      body.set('ca_token',proof);
      body.set('ca_request',operation.id);
      body.set('ca_mode',mode);
      body.set('ca_intent',send.intent);
      const endpoint = local(live ? cfg.ajaxUrl : $('#post').getAttribute('action'));
      submitted = { ...send.current, content: send.content };
      if (recovery?.enabled) {
        // A crash anywhere after this checkpoint is ambiguous. Wait for
        // its strict transaction, then compare the live form again.
        operation.checkpointing = true;
        if (!await recovery.persist()) throw Error('Encrypted checkpoint failed. Nothing was submitted.');
        capture();
        if (blocked || revision !== generation || lastState !== sentState) {
          throw Error('The form changed during recovery. Nothing was submitted.');
        }
        operation.checkpointing = false;
      }
      operation.sent = true;
      render('Saving draft…');
      const controller = new AbortController();
      const timer = setTimeout(() => controller.abort(), 20000);
      let response, ack;
      try {
        response = await fetch(endpoint, { method:'POST', credentials:'same-origin', body,
          cache:'no-store', redirect:'error', signal: controller.signal });
        ack = await response.json();
      } finally { clearTimeout(timer); }
      const expected = { status:'saved', page_id:token.page_id, session_id:token.session_id,
        request_id:operation.id, base_snapshot:token.snapshot, generation:token.generation,
        version:token.version + 1, source_hash:sourceHash, intent_hash:intentHash, verified:true };
      if (blocked || response.status !== 200 || !ack || Object.keys(ack).length !== Object.keys(expected).length ||
          !Object.entries(expected).every(([k,v]) => ack[k] === v)) {
        freeze(response.status === 409 && ack?.status === 'conflict' ? conflict : unknown);
        return;
      }
      operation.sent = false;
      blocked = true;
      acknowledged = sentState;
      verifiedSubmission = submitted;
      if (recovery?.enabled && !await recovery.persist()) {
        render('WordPress verified the save. Encrypted recovery could not record the outcome. Export before leaving.');
        return;
      }
      capture();
      const unchanged = revision === generation && lastState === sentState;
      if (!unchanged) newerInput = true;
      if (unchanged && live) {
        for (const [key, field] of [['builder-content','post_content'], ['page-option','meta_values']]) {
          if (body.has(field) && window.FusionApp.hasContentChanged('page',key)) {
            window.FusionApp.contentReset('page',key);
          }
        }
      }
      if (unchanged && !live) editor('content')?.setDirty(false);
      pending = null;
      render(unchanged ? 'Verified save. Reopen for a fresh editing session.' :
        'Earlier changes saved. Newer work remains here. Export before reviewing.');
      if (unchanged && generation === revision && !protectedWork() && mode !== 'save') {
        const next = { transition: cfg.liveUrl, exit: cfg.editUrl, preview: cfg.previewUrl }[mode];
        location.assign(local(next));
      }
    } catch (error) {
      if (operation.sent) freeze(unknown);
      else if (!blocked) render(error.message);
    } finally {
      if (operation.checkpointing && recovery?.enabled) {
        // No dispatch occurred. A failed second checkpoint leaves a
        // conservative "unknown" record, never a false success.
        operation.checkpointing = false;
        await recovery.persist();
      }
      if (pending === operation) pending = null;
      render();
    }
  }

  function stop(event) { event.preventDefault(); event.stopImmediatePropagation(); }
  function clicks(event) {
    if (event.target.closest?.('#ca-lab')) return;
    const node = event.target.closest?.('a,button,input');
    if (!node) return;
    let mode;
    if (live) {
      if (node.matches('.fusion-builder-save-page')) mode = 'save';
      else if (node.matches('.exit-to-back-end a')) mode = 'exit';
      else if (node.matches('.exit-to-front-end a,.exit-to-dashboard a,#fusion-builder-confirmation-modal .actions .yes,.fusion-preview-only-link,.preview a')) mode = 'refuse';
    } else {
      if (node.matches('#save-post,.fusion-save-draft')) mode = 'save';
      else if (node.matches('#fusion_toggle_front_end')) mode = 'transition';
      else if (node.matches('#post-preview,.fusion-preview')) mode = 'preview';
      else if (node.matches('#publish,.fusion-update')) mode = 'refuse';
    }
    if (!mode) return;
    stop(event);
    if (mode === 'refuse') render('Use Local draft to save or review. Other destinations are blocked.');
    else void submit(mode);
  }
  function watch(root) {
    if (!root || seen.has(root)) return;
    seen.add(root);
    for (const type of ['input','change']) root.addEventListener(type, event => {
      if (!event.target.closest?.('#ca-lab') &&
          (root !== document || event.target.closest?.('#post,#fusion-builder-sections-po,.fusion-builder-dialog,.fusion-builder-modal'))) {
        if (event.isTrusted && event.type === 'input') {
          inputRevision++;
          if (!ready) earlyInput = true;
          if (pending?.sent) newerInput = true;
        }
        noteInput();
      }
    },true);
    root.addEventListener('keydown', event => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
        stop(event);
        if (!event.target.closest?.('#ca-recovery-panel')) void submit('save');
      }
    }, true);
    if (root !== document && live) root.addEventListener('click', event => {
      const link = event.target.closest?.('a[href]');
      if (link && !link.getAttribute('href').startsWith('#') && !link.matches('.fusion-builder-module-control')) {
        stop(event);
        render('Switching to other objects is blocked. Use Save & exit for this draft.');
      }
    },true);
  }
  window.addEventListener('click',clicks,true);
  window.addEventListener('submit',event => {
    if (!live && event.target.id === 'post') {
      stop(event);
      if (event.submitter?.id === 'save-post') void submit('save');
      else render('Use the guarded Save Draft button.');
    }
  },true);
  window.addEventListener('beforeunload',event => {
    try { if (ready) capture(); } catch { captureFailed = true; }
    if (protectedWork()) { event.preventDefault(); event.returnValue = ''; }
  },true);

  function installHeartbeat() {
    const jq = window.jQuery;
    if (!jq || seen.has(jq)) return;
    seen.add(jq);
    jq(document).on('heartbeat-send.caLicensed', (_event, data) => {
      if (Number(data.wp_autosave?.post_id) === token.page_id) delete data.wp_autosave;
      if (blocked && !pending) {
        delete data['wp-refresh-post-lock'];
        delete data['fusion-post-lock-id'];
        return;
      }
      if (Number(data['wp-refresh-post-lock']?.post_id) === token.page_id ||
          Number(data['fusion-post-lock-id']) === token.page_id) data.ca_token = proof;
    }).on('heartbeat-tick.caLicensed', (_event, data) => {
      if (blocked && !pending) return;
      if (data?.ca_conflict || data?.status === 'conflict' || data?.['wp-refresh-post-lock']?.lock_error) {
        freeze(conflict);
      }
    }).on('heartbeat-error.caLicensed', (_event, xhr) => {
      if (!blocked && xhr?.status === 409) freeze(conflict);
    });
  }
  function observeBuilder() {
    // Capture changes made by Builder dialogs even when the original
    // textarea has not changed. Ignore readiness events as save signals.
    const events = live ? window.FusionEvents : window.FusionPageBuilderEvents;
    if (!events?.on || seen.has(events)) return;
    seen.add(events);
    const edits = live ? 'fusion-po-changed fusion-ps-changed' : 'fusion-save-history-state';
    events.on(edits, () => { if (ready) noteInput(); });
    if (live) events.on('fusion-iframe-loaded fusion-builder-loaded', () => watch(frame()));
    else window.jQuery(document).on('fusion-builder-content-updated.caLicensed', () => {
      if (ready) noteInput();
    });
  }
  function initialize() {
    if (!document.body) return;
    if (!mounted) {
      mounted = true;
      document.body.append(panel);
      if (window.ClassicAvadaRecovery && cfg.recoveryScope) {
        try {
          recovery = window.ClassicAvadaRecovery.mount(panel, {
            scope:cfg.recoveryScope, generation:token.generation, version:token.version, mode:cfg.mode
          }, () => localWork(true));
        } catch { panel.dataset.recovery = 'unavailable'; }
      }
      ui('ca-export').onclick = exportWork;
      ui('ca-save').onclick = () => submit('save');
      ui('ca-exit').onclick = () => submit(live ? 'exit' : 'transition');
      ui('ca-review').onclick = () => window.open(local(live ? cfg.liveUrl : cfg.editUrl),'_blank','noopener');
      watch(document);
      render();
    }
    if (live) watch(frame());
    else {
      watch(editor('content')?.getDoc());
      watch(editor('element_content')?.getDoc());
    }
    if (document.readyState !== 'complete') return;
    installHeartbeat();
    observeBuilder();
    if (!live) window.wp?.autosave?.server?.suspend();
    if (!ready) {
      const app = window.FusionPageBuilderApp;
      if (!app || !focusDraft() || !window.FusionPageBuilderElements?.length ||
          (live ? !frame()?.body || !window.FusionApp?.data?.postMeta : !app.builderActive || !$('#content'))) return;
      // The licensed backend schedules its first sync 500 ms after the
      // model is built. Do not snapshot a half-hydrated form at DOM ready.
      hydrationStart ??= Date.now();
      if (Date.now() - hydrationStart < 900) return;
      initial = capture();
      acknowledged = lastState;
      ready = true;
      render('Manual save only. Autosave paused.');
    } else render();
  }
  const boot = () => {
    try { initialize(); }
    catch { captureFailed = true; render('Editor state unavailable. Save blocked.'); }
  };
  boot();
  setInterval(boot,350);
})();
