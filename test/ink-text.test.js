'use strict';
// Handwriting to typed text (src/ink-text.js): the request, the reply tidy, the word list, and the handler.
const assert = require('assert'), fs = require('fs'), os = require('os'), path = require('path');
const { registerInkText, messages, tidyReply, countUnsure, cleanWords, DEFAULT_INK_MODEL } = require('../src/ink-text');

(async () => {
  // the reply tidy
  assert.equal(tidyReply('```\nLord, thank you for ⟦Sarah⟧.\n\n\n\nAmen\n```'), 'Lord, thank you for ⟦Sarah⟧.\n\nAmen');
  assert.equal(tidyReply('"Went to church."'), 'Went to church.');
  assert.equal(tidyReply('I felt [[peace]] and ⟦ ⟧ today'), 'I felt ⟦peace⟧ and ⟦?⟧ today');
  assert.equal(countUnsure('a ⟦b⟧ c ⟦?⟧'), 2);
  assert.equal(tidyReply('a conversation -> that connects\n- good in the world-> lessons'), 'a conversation → that connects\n- good in the world → lessons', 'drawn arrows as arrows');

  // the word list: one per line, no repeats, trimmed, capped
  assert.deepEqual(cleanWords('Sarah\n sarah \nGrace Church,  Ps\n\n'), ['Sarah', 'Grace Church', 'Ps']);
  assert.equal(cleanWords(Array.from({ length: 400 }, (_, i) => 'w' + i)).length, 300);

  // the request: the warning about bad handwriting, the context, the words, the pictures in order
  const img = 'data:image/jpeg;base64,AAAA';
  const m = messages([img, img], { words: ['Sarah', 'Bethel'], title: 'Monday' });
  assert.match(m[0].content, /handwriting is very bad/);
  assert.match(m[0].content, /⟦\?⟧/);
  assert.match(m[0].content, /Do not rephrase/);
  assert.match(m[1].content[0].text, /Sarah, Bethel/);
  assert.match(m[1].content[0].text, /2 pictures, in order/);
  assert.equal(m[1].content.filter(c => c.type === 'image_url').length, 2);

  // the handler, with a pretend OpenRouter
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'ink-text-'));
  let settings = { inkModel: '', inkWords: 'Sarah', studyPrivateHosts: true }, sent = null;
  const handlers = new Map();
  const or = { hasKey: () => true, chat: async req => { sent = req; return { text: 'Thank you Lord for ⟦Sarah⟧ and the ⟦?⟧.', model: 'anthropic/claude-sonnet-5.5', usage: { cost: 0.012 }, cut: false }; } };
  registerInkText({ handle: (n, f) => handlers.set(n, f), study: { or, shareKey() {} }, readSettings: () => settings, writeSettings: s => { settings = { ...settings, ...s }; } });
  const r = await handlers.get('ink:transcribe')([img], { title: 'Today' });
  assert.equal(r.text, 'Thank you Lord for ⟦Sarah⟧ and the ⟦?⟧.');
  assert.equal(r.unsure, 2);
  assert.equal(sent.model, DEFAULT_INK_MODEL, 'Gemini Flash by default');
  assert.equal(sent.privateHosts, true);
  assert.ok(sent.temperature <= 0.3);
  await assert.rejects(handlers.get('ink:transcribe')(['javascript:alert(1)']), /couldn’t be prepared/);
  await assert.rejects(handlers.get('ink:transcribe')([]), /no handwriting/);
  or.hasKey = () => false;
  await assert.rejects(handlers.get('ink:transcribe')([img]), /OpenRouter key/);

  // corrected words are added to the list once
  assert.deepEqual(await handlers.get('ink:learn')(['Bethel', 'sarah', 'Bethel']), ['Sarah', 'Bethel']);
  assert.equal(settings.inkWords, 'Sarah\nBethel');
  const st = await handlers.get('ink:settings')();
  assert.equal(st.model, DEFAULT_INK_MODEL); assert.deepEqual(st.words, ['Sarah', 'Bethel']);

  fs.rmSync(dir, { recursive: true, force: true });
  console.log('ink-text tests passed');
})().catch(e => { console.error(e); process.exit(1); });
