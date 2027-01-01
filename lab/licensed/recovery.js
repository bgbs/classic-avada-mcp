/**
 * Opt-in disposable editor journal. There is no editor write API here.
 * The browser stores ciphertext. Only the user keeps the recovery key.
 */
(() => {
  'use strict';
  const ttl = 24 * 60 * 60 * 1000;
  const database = 'classic-avada-lab-recovery-v1';
  const hash = s => typeof s === 'string' && /^[0-9a-f]{64}$/.test(s);
  const utf8 = s => new TextEncoder().encode(s);
  const random = n => crypto.getRandomValues(new Uint8Array(n));
  const hex = bytes => Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
  function requireValue(condition) {
    if (!condition) throw Error('Recovery unavailable.');
  }
  function generate() { return hex(random(32)); }
  async function importKey(value, usage) {
    requireValue(hash(value));
    const raw = Uint8Array.from(value.match(/../g), b => parseInt(b,16));
    try { return await crypto.subtle.importKey('raw', raw, 'AES-GCM', false, [usage]); }
    finally { raw.fill(0); }
  }

  // Strict durability and transaction completion matter before issuing a
  // request. A successful IDBRequest alone is not a committed checkpoint.
  function indexed(operation) {
    return new Promise((resolve,reject) => {
      const open = indexedDB.open(database, 1);
      let cancelled = false;
      open.onupgradeneeded = () => open.result.createObjectStore('entries',{keyPath:['scope','id']});
      open.onerror = open.onblocked = () => {
        cancelled = true;
        reject(Error('Storage unavailable.'));
      };
      open.onsuccess = () => {
        const db = open.result;
        try {
          if (cancelled) return;
          const tx = db.transaction('entries','readwrite',{durability:'strict'});
          requireValue(tx.durability === 'strict');
          const entries = tx.objectStore('entries');
          let result;
          tx.onabort = () => reject(Error('Storage interrupted.'));
          tx.oncomplete = () => resolve(result);
          const { scope, id, next, previous, now } = operation;
          if (!id) {
            result = [];
            const request = entries.openCursor(IDBKeyRange.bound([scope,''],[scope,'\uffff']));
            request.onsuccess = () => {
              const cursor = request.result;
              if (!cursor) return;
              const row = cursor.value;
              if (row.expires <= now) cursor.delete();
              else result.push(row);
              cursor.continue();
            };
            return;
          }
          const request = entries.get([scope,id]);
          request.onsuccess = () => {
            const prior = request.result;
            // Never overwrite another journal or resurrect a deleted one.
            const stale = previous === undefined ? prior !== undefined : prior?.revision !== previous;
            if (stale || (prior && prior.expires <= Date.now()) ||
                (next && next.expires <= Date.now())) return tx.abort();
            if (next) entries.put(next);
            else entries.delete([scope,id]);
          };
        } catch (error) { reject(error); }
        finally { db.close(); }
      };
    });
  }

  function vault({scope, generation, version, mode}, storage = indexed, clock = Date.now) {
    requireValue(hash(scope) && hash(generation) && Number.isSafeInteger(version) &&
      version > 0 && ['backend','live'].includes(mode));
    const valid = row => row?.scope === scope && /^[a-f0-9]{32}$/.test(row.id) &&
      Number.isSafeInteger(row.revision) && row.revision > 0 &&
      Number.isSafeInteger(row.created) && row.created <= clock() &&
      row.expires === row.created + ttl && row.expires > clock();
    const parameters = row => ({
      name:'AES-GCM', iv:row.iv, tagLength:128,
      additionalData:utf8(JSON.stringify([database,scope,row.id,row.created,row.expires,row.revision]))
    });
    async function start(raw) {
      const key = await importKey(raw,'encrypt');
      const id = hex(random(16)), created = clock(), expires = created + ttl;
      let revision, tail = Promise.resolve();
      function save(work) {
        // Capture the immutable plaintext now. The queue must never reread a
        // mutable form, or overwrite a pending submission with an older edit.
        const plaintext = utf8(JSON.stringify({generation,version,mode,work}, (name,v) =>
          /nonce|token|password|secret|credential|signature|api[_-]?key|authorization|cookie/i.test(name) ? undefined : v));
        tail = tail.then(async () => {
          const row = {scope,id,created,expires,revision:(revision || 0) + 1,iv:random(12)};
          requireValue(valid(row));
          row.body = await crypto.subtle.encrypt(parameters(row),key,plaintext);
          requireValue(valid(row));
          await storage({scope,id,next:row,previous:revision});
          revision = row.revision;
          requireValue(valid(row));
        });
        return tail;
      }
      return {id,expires,save};
    }
    async function list() {
      return (await storage({scope, now:clock()})).filter(valid).sort((a,b) => b.created - a.created);
    }
    async function unlock(row, raw) {
      requireValue(valid(row) && row.iv?.length === 12);
      const key = await importKey(raw,'decrypt');
      const clear = await crypto.subtle.decrypt(parameters(row),key,row.body);
      const copy = JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(clear));
      requireValue(valid(row) && hash(copy.generation) && Number.isSafeInteger(copy.version) &&
        ['backend','live'].includes(copy.mode) && copy.work?.current && copy.work?.baseline);
      const {id,revision,expires} = row;
      return {
        expires, staleGeneration:copy.generation !== generation, staleVersion:copy.version !== version,
        mode:copy.mode, version:copy.version, work:copy.work,
        discard:() => storage({scope,id,previous:revision})
      };
    }
    return {start,list,unlock};
  }

  function mount(panel, config, read) {
    const store = vault(config);
    const box = document.createElement('section');
    box.id = 'ca-recovery-panel';
    box.innerHTML = '<details id="ca-recovery"><summary>Encrypted recovery</summary>' +
      '<p>Optional for this tab. Copies stay in this browser for up to 24 hours. Keep the key separately. Anyone with the key and this profile can read your work.</p>' +
      '<button type="button" id="ca-generate">Generate private key</button>' +
      '<div id="ca-enroll" hidden><label>Keep this key now. It cannot be retrieved later.' +
      '<input readonly id="ca-key" autocomplete="off" spellcheck="false"></label>' +
      '<button type="button" id="ca-enable">I kept the key. Start recovery</button></div>' +
      '<button type="button" id="ca-stop" hidden>Stop checkpoints</button>' +
      '<p>Review only. Recovered edits are never applied or submitted.</p>' +
      '<button type="button" id="ca-refresh">Find copies</button>' +
      '<select id="ca-records" aria-label="Saved copies"></select>' +
      '<input type="password" id="ca-unlock-key" autocomplete="off" placeholder="Recovery key" aria-label="Recovery key">' +
      '<button type="button" id="ca-unlock">Review copy</button>' +
      '<span id="ca-review-status" role="status"></span>' +
      '<div id="ca-result" hidden>' +
      '<textarea id="ca-recovered" readonly autocomplete="off" aria-label="Recovered work"></textarea>' +
      '<button type="button" id="ca-recovery-export">Select for export</button>' +
      '<button type="button" id="ca-discard">Discard reviewed copy</button></div></details>' +
      '<span id="ca-recovery-status" role="status"></span>';
    panel.append(box);
    const el = name => box.querySelector('#ca-' + name);
    const details = el('recovery'), records = el('records'), key = el('key');
    const note = message => { el('review-status').textContent = message; };
    let active, starting = false, failed = false, editing = false, ready = false;
    let enrollmentKey, changed, timer, writing = 0, rows = [], reviewed, browsing = 0;
    function state(status,message) {
      panel.dataset.recovery = status;
      el('recovery-status').textContent = message;
    }
    function controls() {
      el('generate').hidden = !!active || !!key.value || starting;
      el('enroll').hidden = !key.value;
      el('enable').disabled = !ready || editing || starting;
      el('stop').hidden = !active;
      el('stop').disabled = editing || starting || writing > 0;
      el('discard').disabled = editing || !reviewed || records.value === active?.id;
    }
    function forget() {
      ++browsing;
      reviewed = null;
      el('unlock-key').value = el('recovered').value = '';
      el('result').hidden = true;
      note('');
      controls();
    }
    async function refresh() {
      forget();
      const request = browsing;
      records.replaceChildren();
      rows = [];
      try {
        const found = await store.list();
        if (request !== browsing) return;
        rows = found;
        for (const row of rows) {
          records.add(new Option(new Date(row.created).toLocaleString() + ' · ' + row.id.slice(0,8),row.id));
        }
        if (!rows.length) note('No unexpired copies found.');
      } catch { if (request === browsing) note('Browser storage unavailable.'); }
    }
    function failure() {
      failed = true;
      state('error','Recovery paused. Export your work before leaving. Saving is blocked.');
    }
    async function persist() {
      clearTimeout(timer);
      timer = null;
      if (!active || failed) return false;
      ++writing;
      controls();
      state('writing','Encrypting local work…');
      try {
        await active.save(read());
        if (!failed && !timer && writing === 1) {
          state('stored','Encrypted copy ' + active.id.slice(0,8) + ' saved until ' +
            new Date(active.expires).toLocaleString() + '.');
        }
        return !failed;
      } catch { failure(); return false; }
      finally { --writing; controls(); }
    }
    function sync(marker, canRead, pending) {
      ready = canRead;
      editing = pending;
      controls();
      if (!active || failed || starting) return;
      if (Date.now() >= active.expires || !ready) { failure(); return; }
      if (marker === changed) return;
      changed = marker;
      state('writing','Updating encrypted copy…');
      if (!timer) timer = setTimeout(persist,200);
    }
    el('generate').onclick = () => {
      try {
        requireValue(crypto.subtle);
        enrollmentKey = generate();
        key.value = enrollmentKey;
        controls();
        key.select();
      } catch { note('Secure recovery is unavailable.'); }
    };
    el('enable').onclick = async () => {
      if (active || editing || !ready || starting || !enrollmentKey || enrollmentKey !== key.value) return;
      starting = true;
      const raw = enrollmentKey;
      enrollmentKey = undefined;
      key.value = '';
      controls();
      try {
        active = await store.start(raw);
        if (await persist()) await refresh();
      } catch { note('Could not start recovery. Export your work manually.'); }
      finally { starting = false; controls(); }
    };
    el('stop').onclick = () => {
      if (editing || starting || writing || !active ||
          !confirm('Stop encrypted checkpoints? The last stored copy remains until expiry or explicit discard.')) return;
      clearTimeout(timer);
      timer = active = null;
      failed = false;
      state('off','');
      void refresh();
    };
    el('refresh').onclick = refresh;
    records.onchange = forget;
    el('unlock').onclick = async () => {
      const raw = el('unlock-key').value.trim();
      forget();
      const request = browsing;
      try {
        const row = (await store.list()).find(item => item.id === records.value);
        const copy = await store.unlock(row,raw);
        if (request !== browsing || !details.open) return;
        reviewed = copy;
        const warning = copy.staleGeneration ? 'Different recovery generation. ' :
          copy.staleVersion ? 'Different page version. ' : '';
        note(warning + (copy.work.unresolvedOutcome ? 'Save outcome unknown. Verify storage before any action. ' : '') +
          'Compare with the current draft. Nothing was applied.');
        el('recovered').value = JSON.stringify(copy,null,2);
        el('result').hidden = false;
        controls();
      } catch { if (request === browsing) note('Wrong key, changed copy or expired recovery.'); }
    };
    el('recovery-export').onclick = () => {
      if (!reviewed || Date.now() >= reviewed.expires) return forget();
      el('recovered').focus();
      el('recovered').select();
    };
    el('discard').onclick = async () => {
      if (!reviewed || editing || records.value === active?.id ||
          !confirm('Permanently discard this exact encrypted copy? The draft will stay unchanged.')) return;
      const copy = reviewed;
      forget();
      try { await copy.discard(); await refresh(); }
      catch { note('Copy changed or storage unavailable. Find and review the latest copy.'); }
    };
    function clearPrivateView() {
      enrollmentKey = undefined;
      key.value = '';
      forget();
    }
    details.ontoggle = () => details.open ? void refresh() : clearPrivateView();
    window.addEventListener('pagehide',clearPrivateView);
    setInterval(() => {
      if (reviewed && Date.now() >= reviewed.expires) clearPrivateView();
      if (rows.some(row => row.expires <= Date.now())) void refresh();
    },30000);
    state('off','');
    controls();
    return {
      sync, persist,
      get enabled() { return !!active; },
      get unavailable() { return failed || starting; },
      get unfinished() { return !!(timer || writing || failed || starting); }
    };
  }
  if (typeof window === 'undefined') module.exports = {vault,generate,ttl};
  else window.ClassicAvadaRecovery = Object.freeze({mount});
})();
