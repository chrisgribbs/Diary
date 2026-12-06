'use strict';
/* ---------- Handwriting to typed text (src/ink-text.js does the reading) ----------
   "Type it out" on the writing pad: the page is sent, as black ink on white, to the AI model chosen in
   Settings → Bible study (through the same OpenRouter key). What comes back is shown beside the handwriting, with
   every word the AI wasn't sure of highlighted, so it can be checked and corrected before it goes into the entry,
   just below the handwriting (which is kept). Words you correct are remembered, so later pages read better. */

/** The AI's text (⟦unsure⟧ words, "- " lists, blank lines between paragraphs) → safe HTML for the check screen. */
function inkTextHtml(text, { marks = true } = {}) {
  const line = t => esc(t).replace(/⟦([^⟧]*)⟧/g, (_, w) => {
    const word = w.trim() || '?';
    return marks ? `<mark class="it-unsure" data-ai="${word}">${word}</mark>` : (word === '?' ? '[?]' : word);
  });
  return String(text).split(/\n{2,}/).map(par => {
    const lines = par.split('\n').filter(l => l.trim());
    if (!lines.length) return '';
    // runs of "- " lines become a list; the other lines stay a paragraph (with their line breaks)
    const out = []; let run = null;
    for (const l of lines) {
      const li = /^\s*[-•*]\s+/.test(l);
      if (!run || run.li !== li) out.push(run = { li, lines: [] });
      // the bullet stands for an arrow or star the writer started the point with
      run.lines.push(li ? l.replace(/^\s*[-•*]\s+/, '').replace(/^(→|->|=>|\*)\s*/, '') : l);
    }
    return out.map(r => r.li ? '<ul>' + r.lines.map(l => `<li>${line(l)}</li>`).join('') + '</ul>' : `<p>${r.lines.map(line).join('<br>')}</p>`).join('');
  }).join('');
}

/** From the check screen: the HTML to put in the entry, and the words that were corrected (to remember). */
function inkTextAccept(box) {
  const copy = box.cloneNode(true), learned = [];
  copy.querySelectorAll('mark').forEach(m => {
    const now = m.textContent.replace(/\s+/g, ' ').trim(), ai = m.getAttribute('data-ai') || '';
    // a word you corrected is worth remembering if it's a name (capital letter) or a longer word
    if (now && now !== ai && now !== '?' && now.length <= 40)
      for (const w of now.split(' ').map(w => w.replace(/^[^A-Za-z0-9]+|[^A-Za-z0-9]+$/g, ''))) if (/^[A-Z][a-z'’-]+$/.test(w) || /^[a-z'’-]{5,}$/.test(w)) learned.push(w);
    m.replaceWith(document.createTextNode(now === '?' || !now ? '[?]' : now));
  });
  copy.querySelectorAll('div').forEach(d => { const p = document.createElement('p'); p.append(...d.childNodes); d.replaceWith(p); });
  return { html: clean(copy.innerHTML), learned: [...new Set(learned.filter(Boolean))] };
}

let typingOut = false;
/** Resolves true once a typed copy has been added below the page, false if it wasn't. */
function typeOut(img) { return new Promise(done => typeOutPage(img, done)); }
async function typeOutPage(img, done) {
  if (typingOut || !img) { done(false); return; }
  typingOut = true;
  let images = [];
  try { images = window.WellWriteInk.scan(await window.WellWriteInk.decode(img.getAttribute('data-ink'))); }
  catch { typingOut = false; toast('This handwriting can’t be read'); done(false); return; }
  if (!images.length) { typingOut = false; toast('There’s no writing on this page yet'); done(false); return; }

  const status = el('p', { class: 'it-status', role: 'status', 'aria-live': 'polite' });
  const editor = el('div', { class: 'it-text', contenteditable: 'true', spellcheck: 'true', 'aria-label': 'Typed copy', hidden: true });
  const pics = el('div', { class: 'it-pics' }, ...images.map((src, i) => el('img', { src, alt: `Handwriting, part ${i + 1}` })));
  const addBtn = el('button', { type: 'button', class: 'btn-ink it-add', disabled: true, onclick: () => accept() }, 'Add below the handwriting');
  const wordBtn = el('button', { type: 'button', class: 'btn-plain it-word', disabled: true, title: 'Add the typed copy below the handwriting, then save the note as a Word document', onclick: () => accept('word') }, 'Export to Word');
  const againBtn = el('button', { type: 'button', class: 'btn-plain', disabled: true, onclick: () => read() }, 'Read again');
  const cancelBtn = el('button', { type: 'button', class: 'btn-plain', onclick: () => close() }, 'Cancel');
  const copyBtn = el('button', { type: 'button', class: 'btn-plain', disabled: true, title: 'Copy the typed text, to paste anywhere', onclick: async () => {
    const box = el('div'); box.innerHTML = inkTextAccept(editor).html;
    const { text, html } = typedCopy(box);
    await toClipboard(text, html); toast('Copied. Paste it anywhere.');
  } }, 'Copy');
  const overlay = el('div', { class: 'it-pad', role: 'dialog', 'aria-label': 'Type out handwriting' },
    el('div', { class: 'it-bar' }, el('strong', {}, 'Typed copy'), el('span', { class: 'it-grow' }), cancelBtn, againBtn, copyBtn, el('span', { class: 'it-break' }), wordBtn, addBtn),
    el('div', { class: 'it-body' },
      el('details', { class: 'it-hand', open: true }, el('summary', {}, 'Your handwriting'), pics),
      status, editor));
  document.body.append(overlay);
  const behind = [...document.body.children].filter(n => n !== overlay && !n.inert && n.tagName !== 'SCRIPT' && n.tagName !== 'DIALOG');
  behind.forEach(n => { n.inert = true; });
  const onKey = e => { if (e.key === 'Escape') { e.preventDefault(); close(); } };
  document.addEventListener('keydown', onKey, true);

  // tapping a highlighted word selects it, ready to type over; once changed it stops being highlighted
  editor.addEventListener('click', e => {
    const m = e.target.closest('mark');
    if (!m) return;
    const r = document.createRange(); r.selectNodeContents(m);
    const sel = getSelection(); sel.removeAllRanges(); sel.addRange(r);
  });
  editor.addEventListener('input', () => {
    editor.querySelectorAll('mark').forEach(m => m.classList.toggle('it-fixed', m.textContent.trim() !== m.getAttribute('data-ai')));
    countLeft();
  });
  const countLeft = () => {
    const left = [...editor.querySelectorAll('mark:not(.it-fixed)')].length;
    status.classList.remove('warn');
    status.textContent = left ? `${plural(left, 'word')} the AI wasn’t sure of ${left === 1 ? 'is' : 'are'} highlighted. Check ${left === 1 ? 'it' : 'them'} against your handwriting; tap a word to fix it. You can change anything else too.`
      : 'Check it reads as you meant, then add it. You can change anything here.';
  };

  let rid = '', closed = false;
  async function read() {
    rid = 'ink-' + Date.now();
    addBtn.disabled = againBtn.disabled = copyBtn.disabled = wordBtn.disabled = true; editor.hidden = true;
    status.classList.remove('warn');
    status.textContent = images.length > 1 ? `Reading your handwriting (${images.length} parts)… this can take up to a minute.` : 'Reading your handwriting…';
    try {
      const r = await api.inkTranscribe(images, { requestId: rid, title: titleIn.value || '' });
      if (closed) return;
      if (!r.text.trim()) { status.textContent = 'The AI couldn’t find any writing it could read on this page.'; status.classList.add('warn'); againBtn.disabled = false; return; }
      editor.innerHTML = inkTextHtml(r.text);
      editor.hidden = false; addBtn.disabled = againBtn.disabled = copyBtn.disabled = wordBtn.disabled = false;
      countLeft();
      if (r.cut) { status.textContent += ' The end may be missing: it stopped early.'; status.classList.add('warn'); }
      diag(`Handwriting typed out: ${images.length} part(s), ${r.unsure} unsure, ${r.model}, $${(+r.cost || 0).toFixed(4)}`);
    } catch (x) {
      if (closed) return;
      status.textContent = x.message; status.classList.add('warn'); againBtn.disabled = false;
      diag('Handwriting to text failed: ' + x.message);
    }
  }
  async function accept(then) {
    const { html, learned } = inkTextAccept(editor);
    accepting = true; close();
    if (!body.contains(img)) { toast('The handwriting was removed, so the typed copy wasn’t added'); done(false); return; }
    const block = img.parentElement === body ? img : img.closest('#body > *') || img;
    block.insertAdjacentHTML('afterend', html);
    img.setAttribute('alt', TYPED_ALT);
    markDirty(); updateCounts(); showAddBar();
    try { await saveNow(); } catch {}
    if (then === 'word') {
      // add it, then save the note's typed text as a Word document straight away
      try { const r = await api.exportEntryDocx(state.current.id, { pictures: false }); if (r && r.file) toast('Added, and saved as a Word document: ' + String(r.file).split(/[\\/]/).pop()); else toast('Typed copy added below the handwriting'); }
      catch (x) { toast('Added, but couldn’t export: ' + x.message); }
    } else toast('Typed copy added below the handwriting');
    done(true);
    if (learned.length) { try { await api.inkLearn(learned); } catch {} }
  }
  let accepting = false;
  function close() {
    if (closed) return;
    closed = true;
    if (!accepting) done(false);   // accept() says how it went
    if (rid) api.inkCancel(rid).catch(() => {});
    behind.forEach(n => { n.inert = false; });
    document.removeEventListener('keydown', onKey, true);
    overlay.remove();
    typingOut = false;
  }
  read();
}

/* Settings → Bible study: the part about handwriting (drawn into the box renderStudySettings makes). */
async function renderInkSettings(box) {
  let s;
  try { s = await api.inkSettings(); } catch { return; }
  const row = (label, help, control) => el('div', { class: 'row' }, el('div', {}, label, help ? el('small', {}, help) : null), control);
  const known = !s.chosen || s.models.some(m => m.id === s.chosen);
  const custom = el('input', { type: 'text', class: 'st-input', placeholder: 'provider/model', value: known ? '' : s.chosen, hidden: known,
    onchange: e => updateSetting({ inkModel: e.target.value.trim() }) });
  const model = el('select', { 'aria-label': 'Model for handwriting', onchange: e => { if (e.target.value === '*') { custom.hidden = false; custom.focus(); } else { custom.hidden = true; updateSetting({ inkModel: e.target.value }); } } },
    ...s.models.map(m => el('option', { value: m.id }, m.name)), el('option', { value: '*' }, 'Another model (must read pictures)…'));
  model.value = known ? s.model : '*';
  const words = el('textarea', { class: 'st-input it-words', rows: 5, spellcheck: 'false', 'aria-label': 'Your words',
    placeholder: 'One per line, e.g. names of people, places and your church' });
  words.value = s.words.join('\n');
  words.addEventListener('change', () => updateSetting({ inkWords: words.value }));
  box.append(
    el('h3', {}, 'Handwriting to typed text'),
    el('p', { class: 'set-intro' }, 'On the writing pad, Type it out sends the page (as plain ink, nothing else from your journal) to this model with your OpenRouter key, and adds a typed copy below your handwriting after you’ve checked it.'),
    row('Model', (s.models.find(m => m.id === s.model) || {}).note || 'Any model on openrouter.ai that can read pictures.', el('div', {}, model, custom)),
    row('Your words', 'Names and words you often write. The AI is told to expect them, which helps with hard-to-read handwriting. Words you correct are added here by themselves. Kept on this device.', words));
}
