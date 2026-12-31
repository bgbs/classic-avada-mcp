/* Repository-only check for the one plain Title/Text edit supported by the
 * licensed fixture. Never infer coverage from a global changed flag. */
((root, check) => {
  if (typeof window === 'undefined') module.exports = check;
  else root.ClassicAvadaSourceCovered = check;
})(globalThis, (baseline, source, initial, current, text) => {
  const leaves = value => Array.from(value.matchAll(
    /\[(fusion_title|fusion_text)(?: [^\[\]]*)?\]([^\[\]]*)\[\/\1\]/g
  ), match => ({tag:match[1], value:text(match[2])}));
  const old = leaves(baseline), next = leaves(source);
  if (!old.length || old.length !== next.length ||
      old.some((item,i) => item.tag !== next[i].tag)) return false;
  const edits = [];
  next.forEach((item,i) => { if (item.value !== old[i].value) edits.push(i); });
  if (edits.length > 1) return false;

  // Backbone order can differ between serializers. A changed model must
  // uniquely identify the same old and new leaf via type and both texts.
  if (initial.model.length !== current.model.length) return false;
  let changedModels = 0;
  for (let i = 0; i < current.model.length; i++) {
    const a = initial.model[i], b = current.model[i];
    if (a.id !== b.id || a.element !== b.element || a.parent !== b.parent) return false;
    const before = a.params || {}, after = b.params || {};
    // Live omits empty column and Text Block defaults when serializing.
    // Ignore only disappearance of empty parameters already present. The
    // server independently checks every submitted opening tag against SQL.
    const keys = new Set([...Object.keys(before), ...Object.keys(after)]);
    const changed = [...keys].filter(k => {
      if (before[k] === '' && !Object.hasOwn(after,k) && k !== 'element_content' &&
          ['fusion_builder_column','fusion_text'].includes(a.element)) return false;
      return JSON.stringify(before[k]) !== JSON.stringify(after[k]);
    });
    if (!changed.length) continue;
    if (++changedModels > 1 || edits.length !== 1) return false;
    const j = edits[0];
    if (old[j].tag !== a.element || typeof a.params?.element_content !== 'string' ||
        typeof b.params?.element_content !== 'string' ||
        text(a.params.element_content) !== old[j].value || text(b.params.element_content) !== next[j].value ||
        old.filter(item => item.tag === a.element && item.value === old[j].value).length !== 1) return false;
  }
  // A second contenteditable node may already show new text before its
  // model has caught up. Refuse even if another leaf serialized correctly.
  if (initial.inline.length !== current.inline.length) return false;
  let changedInline = 0;
  for (let i = 0; i < current.inline.length; i++) {
    if (initial.inline[i] === current.inline[i]) continue;
    if (++changedInline > 1 || edits.length !== 1) return false;
    const j = edits[0];
    if (text(initial.inline[i]) !== old[j].value || text(current.inline[i]) !== next[j].value ||
        old.filter(item => item.value === old[j].value).length !== 1) return false;
  }
  return true;
});
