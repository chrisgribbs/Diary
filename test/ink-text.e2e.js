'use strict';
// Handwriting to typed text: write a page, press Type it out, check the highlighted words, fix one, and the typed
// copy goes in below the handwriting (which stays); the corrected word is remembered. Uses a pretend OpenRouter.
// Run: xvfb-run -a npx electron --no-sandbox test/ink-text.e2e.js [shotdir]
const fs = require('fs'), os = require('os'), path = require('path'), assert = require('assert'), http = require('http');
process.env.WELLWRITE_DATA_DIR = fs.mkdtempSync(path.join(os.tmpdir(), 'wellwrite-inktext-'));
process.env.WELLWRITE_TEST_TRUST = '1';
const OUT = path.resolve(process.argv.slice(2).find(a => !a.startsWith('-') && !a.endsWith('.js')) || path.join(os.tmpdir(), 'wellwrite-inktext-shots'));
fs.mkdirSync(OUT, { recursive: true });
const KEY = 'sk-or-v1-e2etestkey1234567890';
const READ = 'Monday. Thank you Lord for ⟦Sarh⟧ and the walk by the ⟦?⟧ this morning.\n\nPray for:\n- Mum\n- the ⟦youth⟧ group';
const requests = [];

const server = http.createServer((req, res) => {
  let body = '';
  req.on('data', d => { body += d; });
  req.on('end', () => {
    const json = (status, b) => { res.writeHead(status, { 'content-type': 'application/json' }); res.end(JSON.stringify(b)); };
    if (req.headers.authorization !== 'Bearer ' + KEY) return json(401, { error: { message: 'No auth' } });
    if (req.url === '/api/v1/key') return json(200, { data: { label: 'e2e', usage: 0, limit: 5 } });
    if (req.url === '/api/v1/chat/completions') { const b = JSON.parse(body); requests.push(b); setTimeout(() => json(200, { model: b.model, choices: [{ message: { content: READ }, finish_reason: 'stop' }], usage: { cost: 0.011 } }), 300); return; }
    json(404, {});
  });
});

server.listen(0, '127.0.0.1', () => {
  process.env.WELLWRITE_OPENROUTER_URL = `http://127.0.0.1:${server.address().port}/api/v1`;
  const { app } = require('electron');
  app.setPath('userData', fs.mkdtempSync(path.join(os.tmpdir(), 'wellwrite-profile-')));
  const { getWindow } = require('../main.js');
  const wait = ms => new Promise(r => setTimeout(r, ms));
  const errors = [];
  app.whenReady().then(async () => {
    while (!getWindow()) await wait(50);
    const win = getWindow();
    win.setSize(1280, 900);
    win.webContents.on('console-message', e => { const l = e.level ?? e.params?.level; if (l === 'error' || l === 3) errors.push(e.message ?? e.params?.message); });
    await new Promise(r => win.webContents.once('did-finish-load', r));
    await wait(400);
    const js = c => win.webContents.executeJavaScript(`(async () => { ${c} })()`).catch(e => { throw new Error(e.message + '\n  in: ' + c.slice(0, 160)); });
    const shot = async n => { await wait(400); fs.writeFileSync(path.join(OUT, n + '.png'), (await win.webContents.capturePage()).toPNG()); };
    const until = async (cond, ms = 8000) => { for (let t = 0; t < ms; t += 150) { if (await js(`return !!(${cond})`)) return true; await wait(150); } return false; };
    const press = label => js(`const b = [...document.querySelectorAll('button')].find(x => x.textContent.trim() === ${JSON.stringify(label)} && x.offsetParent); if (!b) throw new Error('no button ${label}'); b.click();`);
    const write = (x0, y, len) => js(`
      const c = document.querySelector('.ink-canvas'), r = c.getBoundingClientRect();
      const ev = (t, x, yy) => c.dispatchEvent(new PointerEvent(t, { pointerId: 7, pointerType: 'pen', isPrimary: true, bubbles: true, cancelable: true, clientX: r.left + x, clientY: r.top + yy, pressure: 0.6, buttons: t === 'pointerup' ? 0 : 1 }));
      ev('pointerdown', ${x0}, ${y});
      for (let i = 1; i <= 30; i++) ev('pointermove', ${x0} + i * ${len} / 30, ${y} + Math.sin(i / 2) * 10);
      ev('pointerup', ${x0} + ${len}, ${y});`);
    try {
      await js(`document.querySelector('#setupPw').value='river-stone'; document.querySelector('#setupPw2').value='river-stone'; document.querySelector('#setupForm').requestSubmit();`);
      await wait(2500);

      // without a key it says where to add one
      await js(`document.querySelector('#newBtn').click()`); await wait(500);
      await js(`body.focus(); exec('insertText', 'Typed first.'); document.querySelector('#toolbar [data-k=pen]').click();`); await wait(400);
      for (let i = 0; i < 3; i++) await write(90, 120 + i * 52, 400);
      await press('Type it out');
      assert.ok(await until(`document.querySelector('.it-pad .it-status.warn')`), 'a message without a key');
      assert.match(await js(`return document.querySelector('.it-status').textContent`), /OpenRouter key in Settings/);
      assert.ok(await js(`return !!document.querySelector('#body img[data-ink]')`), 'the handwriting is kept anyway');
      await press('Cancel'); await wait(300);

      // with a key: read, check, fix a word, add
      await js(`await api.studySetKey('${KEY}'); await updateSetting({ inkWords: 'Sarah' });`);
      await js(`document.querySelector('#body img[data-ink]').click()`); await wait(500);
      assert.ok(await js(`return !!document.querySelector('.ink-pad')`), 'pad opens on the page');
      await press('Type it out');
      assert.ok(await until(`document.querySelector('.it-text:not([hidden]) mark')`), 'typed copy shown');
      await shot('t1-check');
      assert.equal(requests.length, 1);
      const rq = requests[0];
      assert.equal(rq.model, '~google/gemini-flash-latest');
      assert.deepEqual(rq.provider, { data_collection: 'deny' });
      const pics = rq.messages[1].content.filter(c => c.type === 'image_url');
      assert.ok(pics.length >= 1 && pics.every(p => p.image_url.url.startsWith('data:image/jpeg;base64,')), 'the page sent as JPEG');
      assert.match(rq.messages[1].content[0].text, /Sarah/, 'the word list goes with it');
      assert.match(rq.messages[0].content, /handwriting is very bad/);
      assert.ok(!JSON.stringify(rq).includes('Typed first'), 'nothing else from the entry is sent');
      // the picture sent is black ink on white
      const px = await js(`const i = new Image(); i.src = document.querySelector('.it-pics img').src; await i.decode(); const c = document.createElement('canvas'); c.width = i.width; c.height = i.height; const x = c.getContext('2d'); x.drawImage(i, 0, 0); return [...x.getImageData(2, 2, 1, 1).data];`);
      assert.ok(px[0] > 240 && px[1] > 240 && px[2] > 240, 'white background: ' + px);
      assert.equal(await js(`return document.querySelectorAll('.it-text mark').length`), 3, 'three unsure words highlighted');
      assert.match(await js(`return document.querySelector('.it-status').textContent`), /3 words the AI wasn’t sure of/);
      assert.equal(await js(`return document.querySelectorAll('.it-text ul li').length`), 2, 'the list stays a list');
      // fix "Sarh" → "Sarah" and the unreadable one → "river"
      await js(`const ms = document.querySelectorAll('.it-text mark'); ms[0].textContent = 'Sarah'; ms[1].textContent = 'Riverbank'; document.querySelector('.it-text').dispatchEvent(new Event('input'));`);
      assert.match(await js(`return document.querySelector('.it-status').textContent`), /1 word/);
      await shot('t2-fixed');
      await press('Add below the handwriting'); await wait(800);
      assert.ok(!(await js(`return !!document.querySelector('.it-pad')`)), 'check screen closes');
      const after = await js(`const img = document.querySelector('#body img[data-ink]'); const blk = img.parentElement === body ? img : img.closest('#body > *'); return blk.nextElementSibling.textContent;`);
      assert.match(after, /Thank you Lord for Sarah and the walk by the Riverbank this morning/, 'typed copy right below the handwriting');
      const html = await js(`return body.innerHTML`);
      assert.ok(!/<mark|⟦/.test(html), 'no marks left in the entry');
      assert.match(html, /<li>the youth group<\/li>/);
      assert.ok(html.indexOf('data-ink') < html.indexOf('Thank you Lord'), 'handwriting first');
      assert.match(html, /Typed first/);
      const words = (await js(`return await api.inkSettings()`)).words;
      assert.deepEqual(words, ['Sarah', 'Riverbank'], 'the corrected word is remembered (Sarah once)');
      await shot('t3-entry');

      // Export to Word: with pictures, and typed text only (the save dialog answers by itself)
      const { dialog } = require('electron');
      const outDocx = path.join(OUT, 'entry.docx'), outText = path.join(OUT, 'entry-text.docx');
      let next = outDocx;
      dialog.showSaveDialog = async (_w, o) => { assert.match(o.defaultPath, /\.docx$/); return { canceled: false, filePath: next }; };
      await js(`document.querySelector('#wordBtn').click()`); await wait(400);
      assert.match(await js(`return document.querySelector('#dlg').textContent`), /has handwriting/);
      await shot('t4-export');
      await press('With pictures'); await wait(800);
      const { unzip } = require('../scripts/library/parsers/common');
      const z = unzip(fs.readFileSync(outDocx));
      const dx = z['word/document.xml'].toString();
      assert.match(dx, /Thank you Lord for Sarah/); assert.match(dx, /Typed first/);
      assert.equal((dx.match(/<w:drawing>/g) || []).length, 1, 'the handwriting as a picture');
      assert.ok(Object.keys(z).some(n => /^word\/media\/image1\.png$/.test(n)));
      next = outText;
      await js(`document.querySelector('#wordBtn').click()`); await wait(400);
      await press('Typed text only'); await wait(800);
      const dt = unzip(fs.readFileSync(outText))['word/document.xml'].toString();
      assert.match(dt, /the youth group/); assert.ok(!/w:drawing/.test(dt), 'typed text only');

      // Settings shows the model and the word list
      await js(`const s = await api.inkSettings(); const b = document.createElement('div'); await renderInkSettings(b); window.__inkSet = b.textContent;`);
      assert.match(await js(`return window.__inkSet`), /Handwriting to typed text.*Gemini Flash \(newest\).*Claude Sonnet 5\.5/s);
    } catch (e) { console.error(e); app.exit(1); return; }
    assert.deepEqual(errors, [], 'no console errors');
    console.log('ink-text e2e passed; shots in', OUT);
    fs.rmSync(process.env.WELLWRITE_DATA_DIR, { recursive: true, force: true });
    server.close(); app.exit(0);
  });
});
