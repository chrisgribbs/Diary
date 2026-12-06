'use strict';
/**
 * Handwriting to typed text: a handwritten page (renderer/ink.js) is sent, as plain black ink on white, to a
 * vision model through the person's OpenRouter key (the same key as Bible study), which reads it and tidies it
 * lightly: spelling, punctuation and paragraphs, never the person's own words.
 *
 *   ink:transcribe(images, opts)  → { text, unsure, model, cost, cut }
 *   ink:words()                   → the person's word list (names and words the AI should expect)
 *   ink:learn(words)              → adds corrected words to that list
 *
 * Handwriting can be very hard to read, so the model is told so, is given the journal's context and the person's
 * own word list, and marks any word it isn't sure of as ⟦word⟧ (⟦?⟧ when it can't read it at all). The page shows
 * those marked, so they're checked before the text goes into the entry. Nothing is sent until the person asks.
 */
const { MODEL_RE } = require('./study/openrouter');

// OpenRouter's alias for Google's newest Gemini Flash: strong at reading handwriting for a fraction of a cent a page,
// and a retired snapshot never breaks it. Claude Sonnet is offered for pages Flash can't make out.
const DEFAULT_INK_MODEL = '~google/gemini-flash-latest';
const INK_MODELS = [
  { id: '~google/gemini-flash-latest', name: 'Gemini Flash (newest)', note: 'Cheapest that reads messy handwriting well. Well under 1¢ a page.' },
  { id: 'anthropic/claude-sonnet-5.5', name: 'Claude Sonnet 5.5', note: 'For pages Gemini Flash struggles with. About 1–3¢ a page.' },
];
const MAX_IMAGES = 12, MAX_IMAGE = 6e6, MAX_WORDS = 300;
const IMAGE_RE = /^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+/]+=*$/;

/** The words list kept in settings: one word or name per line, no repeats (ignoring case), at most MAX_WORDS. */
function cleanWords(list) {
  const seen = new Set(), out = [];
  for (const w of (Array.isArray(list) ? list : String(list || '').split(/\r?\n|,/))) {
    const t = String(w).replace(/\s+/g, ' ').trim().slice(0, 60);
    if (!t || seen.has(t.toLowerCase())) continue;
    seen.add(t.toLowerCase()); out.push(t);
  }
  return out.slice(-MAX_WORDS);
}

function messages(images, { words = [], title = '' } = {}) {
  const system = [
    'You read handwritten journal pages and type them out. The writer says their handwriting is very bad: letters are often',
    'half-formed, joined oddly or slanted, words run together, and lines may drift. Read slowly and carefully.',
    '',
    'How to read it:',
    '- This is a private Christian journal: prayers, Bible verses and references (e.g. "John 3:16", "Ps 23"), church life,',
    '  people the writer knows, feelings and plans. Use that context, the sentence around a word, and the shapes of the same',
    '  letters elsewhere on the page to work out hard words.',
    '- Prefer a word that makes sense in the sentence over one that only matches the letters, but never invent content.',
    '- Ignore crossed-out or scribbled-over writing. Ignore stray marks and doodles.',
    '- If you are not sure of a word, give your best reading wrapped like ⟦this⟧. If you can\'t read a word at all, write ⟦?⟧.',
    '  Mark every word you are unsure of: the writer will check the marked words, so marking too many is better than too few.',
    '',
    'How to type it (a light tidy only):',
    '- Keep the writer\'s own words and word order. Do not rephrase, summarise, add, explain, or make it sound nicer.',
    '- Fix spelling mistakes, add missing punctuation and capital letters, and split it into sensible paragraphs.',
    '- Many pages are notes, not prose: short lines, points started with a dash, star, dot or arrow (→, ->), questions',
    '  jotted down, a heading underlined or on its own line. Keep notes as notes: each point on its own line starting',
    '  "- " (an arrow, star or dot the writer used to start a point becomes that "- "), a heading on its own',
    '  line, and a point that runs onto the next handwritten line joined back into one line. Never turn notes into',
    '  paragraphs. Keep the line breaks of a poem or a prayer written in lines.',
    '- Bible references in the usual form, e.g. "Romans 8:28".',
    '',
    'Reply with the typed text only: no title, no notes about the handwriting, no quotation marks around it.',
    'Paragraphs are separated by a blank line. If a page has no readable writing, reply with nothing.',
  ].join('\n');
  const hints = [];
  if (words.length) hints.push('Names and words this writer often uses (spelled correctly): ' + words.join(', ') + '.');
  if (title) hints.push('The journal entry is titled: ' + String(title).slice(0, 120) + '.');
  hints.push(images.length > 1 ? `The handwriting is in ${images.length} pictures, in order, top to bottom; the text runs on from one to the next.` : 'Here is the page.');
  return [
    { role: 'system', content: system },
    { role: 'user', content: [{ type: 'text', text: hints.join('\n') }, ...images.map(url => ({ type: 'image_url', image_url: { url } }))] },
  ];
}

/** Tidy what came back: no code fences or quotes around it, no runs of blank lines, marks well formed. */
function tidyReply(text) {
  let t = String(text || '').replace(/\r/g, '').trim();
  t = t.replace(/^```[a-z]*\n?|\n?```$/g, '').trim();
  if (/^".*"$/s.test(t) && !t.slice(1, -1).includes('"')) t = t.slice(1, -1).trim();
  t = t.replace(/\[\[\s*([^\]\n]{0,60}?)\s*\]\]/g, '⟦$1⟧');   // some models type the brackets as [[ ]]
  t = t.replace(/⟦\s*⟧/g, '⟦?⟧').replace(/\n{3,}/g, '\n\n');
  t = t.replace(/ ?(?:->|=>|-->) ?/g, ' → ').replace(/^ → /gm, '→ ');   // an arrow the writer drew, as an arrow
  return t;
}
const countUnsure = t => (String(t).match(/⟦[^⟧]*⟧/g) || []).length;

function registerInkText({ handle, study, readSettings, writeSettings }) {
  const settings = () => {
    const s = readSettings();
    return { model: MODEL_RE.test(s.inkModel || '') ? s.inkModel : DEFAULT_INK_MODEL, words: cleanWords(s.inkWords), privateHosts: s.studyPrivateHosts !== false };
  };
  const running = new Map();

  handle('ink:transcribe', async (images, opts = {}) => {
    try { study.shareKey(); } catch {}
    images = (Array.isArray(images) ? images : [images]).filter(u => typeof u === 'string');
    if (!images.length) throw new Error('There’s no handwriting to read.');
    if (images.length > MAX_IMAGES) throw new Error(`That’s more than ${MAX_IMAGES} pages at once.`);
    if (images.some(u => u.length > MAX_IMAGE || !IMAGE_RE.test(u))) throw new Error('The handwriting picture couldn’t be prepared.');
    if (!study.or.hasKey()) throw Object.assign(new Error('Add your OpenRouter key in Settings → Bible study first. Typing out handwriting uses the same key.'), { code: 'nokey' });
    const s = settings();
    const rid = String(opts.requestId || '');
    const ctrl = new AbortController();
    if (rid) running.set(rid, ctrl);
    try {
      const r = await study.or.chat({ model: s.model, messages: messages(images, { words: s.words, title: opts.title }),
        maxTokens: 4000 + 1500 * images.length, temperature: 0.2, reasoning: 'low', privateHosts: s.privateHosts, signal: ctrl.signal });
      const text = tidyReply(r.text);
      return { text, unsure: countUnsure(text), model: r.model, cost: r.usage.cost, cut: !!r.cut };
    } finally { if (rid) running.delete(rid); }
  });
  handle('ink:cancel', rid => { const c = running.get(String(rid)); if (c) c.abort(); return !!c; });
  handle('ink:settings', () => ({ ...settings(), chosen: readSettings().inkModel || '', models: INK_MODELS, key: study.or.hasKey() }));
  handle('ink:learn', words => {
    const list = cleanWords([...cleanWords(readSettings().inkWords), ...cleanWords(words)]);
    writeSettings({ inkWords: list.join('\n') });
    return list;
  });
}

module.exports = { registerInkText, messages, tidyReply, countUnsure, cleanWords, DEFAULT_INK_MODEL, INK_MODELS };
