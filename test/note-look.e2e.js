'use strict';
// How a handwritten note looks on a phone: its card shows the handwriting the width of the card (not a thumbnail in
// a corner), Type it out is on the note's bar, and once typed, the card shows the notes as points, the way they were
// written. Uses a pretend OpenRouter.
// Run: xvfb-run -a npx electron --no-sandbox test/note-look.e2e.js [shotdir]
const fs = require('fs'), os = require('os'), path = require('path'), assert = require('assert'), http = require('http');
process.env.WELLWRITE_DATA_DIR = fs.mkdtempSync(path.join(os.tmpdir(), 'wellwrite-notelook-'));
process.env.WELLWRITE_TEST_TRUST = '1';
const OUT = path.resolve(process.argv.slice(2).find(a => !a.startsWith('-') && !a.endsWith('.js')) || path.join(os.tmpdir(), 'wellwrite-notelook-shots'));
fs.mkdirSync(OUT, { recursive: true });
const KEY = 'sk-or-v1-e2etestkey1234567890';
const READ = 'I want a conversation that connects who I am with what I do.\n\n- → Questions for my fellow reps: why do I do what I do?\n- → Up to 12 people attend the one group\n- → Lead the conversation\n\nWhat are the questions?\n- Tell us who you are\n- How did you get started?\n- Why does BJ work ⟦remotely⟧?';
const server = http.createServer((req, res) => {
  let body = ''; req.on('data', d => { body += d; });
  req.on('end', () => {
    const json = (s, b) => { res.writeHead(s, { 'content-type': 'application/json' }); res.end(JSON.stringify(b)); };
    if (req.url === '/api/v1/key') return json(200, { data: { label: 'e2e', usage: 0, limit: 5 } });
    if (req.url === '/api/v1/chat/completions') return json(200, { model: 'g', choices: [{ message: { content: READ }, finish_reason: 'stop' }], usage: { cost: 0.001 } });
    json(404, {});
  });
});
server.listen(0, '127.0.0.1', () => {
  process.env.WELLWRITE_OPENROUTER_URL = `http://127.0.0.1:${server.address().port}/api/v1`;
  const { app } = require('electron');
  app.setPath('userData', fs.mkdtempSync(path.join(os.tmpdir(), 'wellwrite-profile-')));
  const { getWindow } = require('../main.js');
  const wait = ms => new Promise(r => setTimeout(r, ms));
  app.whenReady().then(async () => {
    while (!getWindow()) await wait(50);
    const win = getWindow();
    win.setMinimumSize(300, 400); win.setSize(412, 880);
    await new Promise(r => win.webContents.once('did-finish-load', r));
    await wait(400);
    const js = c => win.webContents.executeJavaScript(`(async () => { ${c} })()`).catch(e => { throw new Error(e.message + '\n  in: ' + c.slice(0, 160)); });
    const shot = async n => { await wait(500); fs.writeFileSync(path.join(OUT, n + '.png'), (await win.webContents.capturePage()).toPNG()); };
    const until = async (cond, ms = 8000) => { for (let t = 0; t < ms; t += 150) { if (await js(`return !!(${cond})`)) return true; await wait(150); } return false; };
    const press = label => js(`const b = [...document.querySelectorAll('button')].find(x => x.textContent.trim() === ${JSON.stringify(label)} && x.offsetParent); if (!b) throw new Error('no button ${label}'); b.click();`);
    const write = (x0, y, len) => js(`
      const c = document.querySelector('.ink-canvas'), r = c.getBoundingClientRect();
      const ev = (t, x, yy) => c.dispatchEvent(new PointerEvent(t, { pointerId: 7, pointerType: 'pen', isPrimary: true, bubbles: true, cancelable: true, clientX: r.left + x, clientY: r.top + yy, pressure: 0.6, buttons: t === 'pointerup' ? 0 : 1 }));
      ev('pointerdown', ${x0}, ${y});
      for (let i = 1; i <= 24; i++) ev('pointermove', ${x0} + i * ${len} / 24, ${y} + Math.sin(i) * 5);
      ev('pointerup', ${x0} + ${len}, ${y});`);
    try {
      await js(`document.querySelector('#setupPw').value='river-stone'; document.querySelector('#setupPw2').value='river-stone'; document.querySelector('#setupForm').requestSubmit();`);
      await wait(2500);
      await js(`document.querySelector('.tabbar [data-mode=notes]').click()`); await wait(500);
      await js(`document.querySelector('#noteInk').click()`); await wait(600);
      // a page of notes, written down a phone screen
      for (let i = 0; i < 14; i++) await write(20 + (i % 3) * 14, 40 + i * 30, 200 + (i * 37) % 120);
      await js(`[...document.querySelectorAll('.ink-pad .btn-ink')].find(b => b.textContent === 'Done').click()`); await wait(800);
      await shot('l1-note-open');
      assert.equal(await js(`return !document.querySelector('#addOut').hidden`), true, 'Type it out on the note bar: ' + await js(`return body.innerHTML.replace(/src="[^"]*"|data-ink="[^"]*"/g, '')`));
      await js(`document.querySelector('#noteBack').click()`); await wait(800);
      await shot('l2-card-ink');
      const [cw, iw] = await js(`const c = document.querySelector('.nv-card .nv-card-body'), i = document.querySelector('.nv-card .nv-ink'); return [c.getBoundingClientRect().width, i.getBoundingClientRect().width];`);
      assert.ok(iw > cw * 0.95, `handwriting the width of the card (${iw} of ${cw})`);

      // type it out from the note's bar
      await js(`await api.studySetKey('${KEY}')`);
      // opened some other way than its card (the sidebar, search, a link, or a sync bringing it in), on a fresh start
      await js(`const id = state.current.id; state.current = null; body.innerHTML = ''; await openEntry(id, { keepMode: true }); setMode('journal');`); await wait(800);
      // opened again from the Journal: the bar knows the note has handwriting to type out
      assert.equal(await js(`return !document.querySelector('#addOut').hidden`), true, 'Type it out on a note opened from the Journal');
      assert.equal(await js(`return document.querySelector('#addBar .add-label').textContent`), 'Add more');
      // Export to Word with handwriting not typed out: it offers to type it out first, then saves the typed notes
      const { dialog } = require('electron');
      const outDocx = path.join(OUT, 'note.docx');
      dialog.showSaveDialog = async () => ({ canceled: false, filePath: outDocx });
      js(`exportWord()`);
      assert.ok(await until(`document.querySelector('#dlg') && document.querySelector('#dlg').textContent.includes('typed out yet')`), 'offers to type it out');
      assert.ok(!(await js(`return [...document.querySelectorAll('#dlg button')].some(b => b.textContent === 'Typed text only')`)), 'no empty "typed text only"');
      await shot('l3a-export-ask');
      await press('Type it out, then export');
      assert.ok(await until(`document.querySelector('.it-text:not([hidden]) li')`), 'typed copy shown as points');
      await shot('l3-check');
      const bar = await js(`const b = [...document.querySelectorAll('.it-bar button')].map(x => [x.textContent, Math.round(x.getBoundingClientRect().width), Math.round(x.getBoundingClientRect().top)]); return b;`);
      assert.ok(bar.some(b => b[0] === 'Export to Word' && b[1] > 40), 'Export to Word on the check screen: ' + JSON.stringify(bar));
      const add = bar.find(b => b[0] === 'Add below the handwriting');
      const word = bar.find(b => b[0] === 'Export to Word');
      assert.ok(Math.abs(word[2] - add[2]) <= 2 && bar.filter(b => b[2] < add[2] - 10).length === 3 && word[1] + add[1] > 360, 'Export to Word and Add on their own line: ' + JSON.stringify(bar));
      await press('Add below the handwriting');
      for (let t = 0; t < 40 && !fs.existsSync(outDocx); t++) await wait(150);
      assert.ok(fs.existsSync(outDocx), 'exported once typed');
      const { unzip } = require('../scripts/library/parsers/common');
      const dx = unzip(fs.readFileSync(outDocx))['word/document.xml'].toString();
      assert.match(dx, /I want a conversation that connects who I am/); assert.match(dx, /Why does BJ work remotely/);
      assert.ok(!/w:drawing/.test(dx), 'typed notes, no picture');
      // the note's own buttons: Copy text and Word, in view without any menu
      await wait(600);
      assert.ok(await js(`const b = document.querySelector('#copyTextBtn'), w = document.querySelector('#wordTopBtn'); return !!(b.offsetParent && w.offsetParent)`), 'Copy text and Word on the note');
      await js(`document.querySelector('#copyTextBtn').click()`); await wait(600);
      const clip = { readText: () => js(`return await navigator.clipboard.readText()`), readHTML: () => js(`const it = (await navigator.clipboard.read())[0]; return it.types.includes('text/html') ? await (await it.getType('text/html')).text() : ''`) };
      assert.match(await clip.readText(), /I want a conversation that connects who I am with what I do\.\n\n• Questions for my fellow reps/);
      assert.match(await clip.readHTML(), /<li>/, 'lists kept for pasting into Word');
      assert.ok(!/data:image|<img/.test(await clip.readHTML()), 'no handwriting picture in the copy');
      await shot('l4b-note-actions');
      assert.equal(await js(`return document.querySelector('#addOut').hidden`), true, 'nothing left to type out');
      await shot('l4-note-typed');
      await js(`document.querySelector('#noteBack').click()`); await wait(900);
      await shot('l5-card-typed');
      assert.ok(await js(`return document.querySelectorAll('.nv-card .nv-card-rich li').length >= 3`), 'the card shows the points');
      assert.ok(!(await js(`return !!document.querySelector('.nv-card .nv-ink')`)), 'the typed copy stands for the handwriting on the card');
      assert.ok(!(await js(`return document.querySelector('.nv-card .nv-card-rich').textContent.includes('→')`)), 'no arrow beside a bullet');
    } catch (e) { console.error(e); app.exit(1); return; }
    console.log('note look e2e passed; shots in', OUT);
    server.close(); app.exit(0);
  });
});
