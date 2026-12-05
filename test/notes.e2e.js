'use strict';
// The Journal tab (today's notes, each in a category, typed or handwritten) beside the Diary (a page for each day),
// and the Type / Write by hand bar at the end of every entry.
// Run: xvfb-run -a npx electron --no-sandbox test/notes.e2e.js [shotdir]
const fs = require('fs'), os = require('os'), path = require('path'), assert = require('assert');
process.env.WELLWRITE_DATA_DIR = fs.mkdtempSync(path.join(os.tmpdir(), 'wellwrite-notes-'));
const OUT = path.resolve(process.argv.slice(2).find(a => !a.startsWith('-') && !a.endsWith('.js')) || path.join(os.tmpdir(), 'wellwrite-notes-shots'));
fs.mkdirSync(OUT, { recursive: true });

const { app } = require('electron');
app.setPath('userData', fs.mkdtempSync(path.join(os.tmpdir(), 'wellwrite-profile-')));
const wait = ms => new Promise(r => setTimeout(r, ms));
const errors = [];
const { getWindow } = require('../main.js');

app.whenReady().then(async () => {
  while (!getWindow()) await wait(50);
  const win = getWindow();
  win.setSize(1280, 900);
  win.webContents.on('console-message', e => { const l = e.level ?? e.params?.level; if (l === 'error' || l === 3) errors.push(e.message ?? e.params?.message); });
  await new Promise(r => win.webContents.once('did-finish-load', r));
  await wait(400);
  const js = c => win.webContents.executeJavaScript(`(async () => { ${c} })()`).catch(e => { throw new Error(e.message + '\n  in: ' + c.slice(0, 160)); });
  const shot = async n => { await wait(400); fs.writeFileSync(path.join(OUT, n + '.png'), (await win.webContents.capturePage()).toPNG()); };
  const click = sel => js(`document.querySelector(${JSON.stringify(sel)}).click()`);
  const text = sel => js(`const n = document.querySelector(${JSON.stringify(sel)}); return n ? n.textContent.trim() : null`);
  const write = (x0, y, len, id = 7) => js(`
    const c = document.querySelector('.ink-canvas'), r = c.getBoundingClientRect();
    const ev = (t, x, yy, extra = {}) => c.dispatchEvent(new PointerEvent(t, { pointerId: ${id}, pointerType: 'pen', isPrimary: true, bubbles: true, cancelable: true, clientX: r.left + x, clientY: r.top + yy, pressure: 0.6, buttons: t === 'pointerup' ? 0 : 1, ...extra }));
    ev('pointerdown', ${x0}, ${y});
    for (let i = 1; i <= 30; i++) ev('pointermove', ${x0} + i * ${len} / 30, ${y} + Math.sin(i / 3) * 8);
    ev('pointerup', ${x0} + ${len}, ${y});`);
  const doneInk = () => js(`[...document.querySelectorAll('.ink-pad .btn-ink')].find(b => b.textContent === 'Done').click()`);

  await js(`document.querySelector('#setupPw').value='river-stone'; document.querySelector('#setupPw2').value='river-stone'; document.querySelector('#setupForm').requestSubmit();`);
  await wait(2500);

  // ---- the tabs: Diary (what was Journal) and the new Journal ----
  const tabs = await js(`return [...document.querySelectorAll('.modeswitch [data-mode]')].filter(b => !b.hidden).map(b => b.textContent)`);
  assert.deepEqual(tabs.slice(0, 2), ['Diary', 'Journal']);
  assert.deepEqual(await js(`return [...document.querySelectorAll('.tabbar [data-mode] span')].map(s => s.textContent)`), ['Diary', 'Journal', 'Bible', 'Week', 'Photos'], 'phone tabs');

  // A Diary entry for today, so we can check notes stay out of the Diary's way
  await click('#newBtn'); await wait(300);
  await js(`body.focus(); exec('insertText', 'A diary page for today.'); await saveNow();`);
  const diaryId = await js(`return state.current.id`);
  assert.equal(await text('#topTitle'), 'Diary');

  // ---- the Journal: today, nothing yet ----
  await click('.modeswitch [data-mode="notes"]'); await wait(300);
  assert.equal(await text('.nv-date'), 'Today');
  assert.match(await text('.nv-empty'), /Nothing yet today/);
  await shot('n1-journal-empty');

  // a category for the new note, made from the picker
  await click('.nv-cat'); await wait(200);
  await js(`const i = document.querySelector('.pop .pop-search, .popover .pop-search') || document.querySelector('.pop-search'); i.value = 'Prayer'; i.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));`);
  await wait(500);
  assert.match(await text('.nv-cat'), /Prayer/, 'new notes go in Prayer');

  // ---- a typed note ----
  await click('#noteType'); await wait(300);
  assert.equal(await js(`return state.mode === 'journal' && state.current.kind === 'note'`), true, 'a note open in the editor');
  assert.equal(await text('#topTitle'), 'Journal', 'still the Journal tab');
  assert.equal(await js(`return document.querySelector('.modeswitch [data-mode="notes"]').classList.contains('on')`), true);
  assert.equal(await js(`return titleIn.value`), '', 'no date for a title: it is optional');
  assert.equal(await js(`return document.querySelector('#noteBack').hidden`), false, 'a way back to the Journal');
  assert.match(await text('#catPill'), /Prayer/);
  await js(`body.focus(); exec('insertText', 'Thank you for the rain this morning, and for Sam’s good news.'); await saveNow();`);
  await shot('n2-typed-note');

  // add handwriting after the typing, from the bar at the end
  assert.equal(await js(`return !document.querySelector('#addBar').hidden && getComputedStyle(document.querySelector('#addBar')).display !== 'none'`), true, 'Type / Write by hand bar');
  await click('#addInk'); await wait(400);
  for (let i = 0; i < 3; i++) await write(90, 120 + i * 52, 380);
  await doneInk(); await wait(600);
  assert.equal(await js(`const h = body.innerHTML; return h.indexOf('rain') >= 0 && h.indexOf('rain') < h.indexOf('<img') && body.lastElementChild.tagName === 'P'`), true, 'handwriting went after the typing, with a line below it');
  assert.equal(await text('#addBar .add-label'), 'Add more');
  // and type again below it
  await click('#addType'); await wait(200);
  await js(`exec('insertText', 'Later: still grateful.'); await saveNow();`);
  assert.equal(await js(`return body.lastElementChild.textContent`), 'Later: still grateful.', 'typing carries on below the handwriting');
  assert.equal(await js(`return document.querySelector('#addType').classList.contains('on')`), true, 'Type is lit while typing');
  await shot('n3-typed-then-hand');

  // back to the Journal: the note is a card
  await click('#noteBack'); await wait(500);
  assert.equal(await js(`return state.mode`), 'notes');
  assert.equal(await js(`return document.querySelectorAll('.nv-card').length`), 1);
  await wait(300);
  assert.match(await text('.nv-card'), /Prayer/);
  assert.match(await text('.nv-card'), /rain this morning/);
  assert.equal(await js(`return !!document.querySelector('.nv-card .nv-ink')`), true, 'the handwriting shows on the card');

  // ---- a handwritten note in another category ----
  await click('.nv-cat'); await wait(200);
  await js(`const i = document.querySelector('.pop-search'); i.value = 'Work'; i.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));`);
  await wait(500);
  await click('#noteInk'); await wait(400);
  assert.equal(await js(`return !!document.querySelector('.ink-pad .ink-canvas')`), true, 'the pad opens straight away');
  await write(90, 120, 420, 8); await write(90, 172, 300, 9);
  // Windows cancels a pen stroke part-way (press-and-hold, a flick): what was drawn stays
  await js(`const c = document.querySelector('.ink-canvas'), r = c.getBoundingClientRect();
    const ev = (t, x, y) => c.dispatchEvent(new PointerEvent(t, { pointerId: 11, pointerType: 'pen', isPrimary: true, bubbles: true, cancelable: true, clientX: r.left + x, clientY: r.top + y, pressure: .6, buttons: t === 'pointercancel' ? 0 : 1 }));
    ev('pointerdown', 90, 240); for (let i = 1; i <= 20; i++) ev('pointermove', 90 + i * 12, 240); ev('pointercancel', 330, 240);`);
  await wait(200);
  // black is black: the darkest pixel of the writing is neutral, not navy
  const px = await js(`const c = document.querySelector('.ink-canvas'), x = c.getContext('2d'), r = c.getBoundingClientRect(), k = c.width / r.width;
    let best = [255, 255, 255];
    for (let i = 100; i < 400; i += 2) { const d = x.getImageData(Math.round(i * k), Math.round(240 * k), 1, 1).data; if (d[0] + d[1] + d[2] < best[0] + best[1] + best[2]) best = [d[0], d[1], d[2]]; }
    return best;`);
  assert.ok(Math.abs(px[2] - px[0]) <= 6, 'black ink is neutral, not blue: ' + px);
  // ---- the rubber rubs out only what you rub over ----
  await write(90, 420, 500, 20);                                   // a long line across the page
  await js(`document.querySelector('.ink-btn[aria-label^="Eraser"]').dispatchEvent(new PointerEvent('click', { pointerType: 'pen', bubbles: true, cancelable: true }))`);
  await js(`const c = document.querySelector('.ink-canvas'), r = c.getBoundingClientRect();
    const ev = (t, y) => c.dispatchEvent(new PointerEvent(t, { pointerId: 21, pointerType: 'pen', isPrimary: true, bubbles: true, cancelable: true, clientX: r.left + 340, clientY: r.top + y, pressure: .6, buttons: t === 'pointerup' ? 0 : 1 }));
    ev('pointerdown', 380); for (let i = 1; i <= 12; i++) ev('pointermove', 380 + i * 7); ev('pointerup', 464);`);
  await wait(150);
  // the pen side button rubs out too: rub across the left end
  await js(`document.querySelector('.ink-btn[aria-label="Pen"]').dispatchEvent(new PointerEvent('click', { pointerType: 'pen', bubbles: true, cancelable: true }))`);
  await js(`const c = document.querySelector('.ink-canvas'), r = c.getBoundingClientRect();
    const ev = (t, y) => c.dispatchEvent(new PointerEvent(t, { pointerId: 22, pointerType: 'pen', isPrimary: true, bubbles: true, cancelable: true, clientX: r.left + 140, clientY: r.top + y, pressure: .6, button: t === 'pointerdown' ? 2 : -1, buttons: t === 'pointerup' ? 0 : 3 }));
    ev('pointerdown', 380); for (let i = 1; i <= 12; i++) ev('pointermove', 380 + i * 7); ev('pointerup', 464);`);
  await wait(150);
  // ---- palm rejection ----
  const touch = (target, { x, y, size = 12, dy = 0, click = false, id = 40 }) => js(`
    const t = ${target};
    const r = t.getBoundingClientRect(), cx = ${x == null ? 'r.left + r.width / 2' : 'r.left + ' + x}, cy = ${y == null ? 'r.top + r.height / 2' : 'r.top + ' + y};
    const ev = (type, yy) => t.dispatchEvent(new PointerEvent(type, { pointerId: ${id}, pointerType: 'touch', isPrimary: true, bubbles: true, cancelable: true, clientX: cx, clientY: yy, width: ${size}, height: ${size}, buttons: type === 'pointerup' ? 0 : 1 }));
    ev('pointerdown', cy); for (let i = 1; i <= 10; i++) ev('pointermove', cy + ${dy} * i / 10); ev('pointerup', cy + ${dy});
    if (${click}) t.dispatchEvent(new PointerEvent('click', { pointerId: ${id}, pointerType: 'touch', bubbles: true, cancelable: true, clientX: cx, clientY: cy }));`);
  const top0 = await js(`return document.querySelector('.ink-scroll').scrollTop`);
  // the hand lands while the pen is writing: no ink, no scrolling
  await touch(`document.querySelector('.ink-canvas')`, { x: 500, y: 260, dy: -200, id: 41 });
  assert.equal(await js(`return document.querySelector('.ink-scroll').scrollTop`), top0, 'a hand on the page doesn’t scroll it while you write');
  // and brushes the Clear button: nothing is cleared
  await touch(`[...document.querySelectorAll('.ink-pad .ink-text')].find(b => b.textContent === 'Clear')`, { click: true, id: 42 });
  await wait(100);
  assert.equal(await js(`return !!document.querySelector('.ink-pad') && !document.querySelector('.ink-pad .ink-text:disabled')`), true, 'Clear wasn’t pressed by the hand');
  // and brushes the blue swatch: the ink stays black, even with the pen away
  await touch(`document.querySelectorAll('.ink-swatch')[1]`, { click: true, id: 47 });
  await wait(1700);
  await touch(`document.querySelectorAll('.ink-swatch')[1]`, { click: true, id: 48 });
  assert.equal(await js(`return document.querySelectorAll('.ink-swatch')[0].classList.contains('on')`), true, 'a hand never changes the ink colour');
  await js(`const b = document.querySelectorAll('.ink-swatch')[1]; b.dispatchEvent(new PointerEvent('click', { pointerType: 'pen', bubbles: true, cancelable: true }));`);
  assert.equal(await js(`return document.querySelectorAll('.ink-swatch')[1].classList.contains('on')`), true, 'the pen does');
  await js(`document.querySelectorAll('.ink-swatch')[0].dispatchEvent(new PointerEvent('click', { pointerType: 'pen', bubbles: true, cancelable: true }))`);
  await wait(1700);
  // the pen away for a while: a fingertip scrolls, a palm still doesn't
  await wait(1700);
  await touch(`document.querySelector('.ink-canvas')`, { x: 500, y: 300, dy: -150, size: 80, id: 43 });
  assert.equal(await js(`return document.querySelector('.ink-scroll').scrollTop`), top0, 'a palm never scrolls');
  await touch(`document.querySelector('.ink-canvas')`, { x: 500, y: 300, dy: -150, size: 14, id: 44 });
  assert.ok(await js(`return document.querySelector('.ink-scroll').scrollTop`) > top0 + 50, 'a fingertip scrolls with the pen away');
  await js(`document.querySelector('.ink-scroll').scrollTop = 0`);

  await js(`const b = [...document.querySelectorAll('.ink-pad .btn-ink')].find(b => b.textContent === 'Done'); b.dispatchEvent(new PointerEvent('pointermove', { pointerType: 'pen', bubbles: true })); b.click();`); await wait(300);
  assert.equal((await js(`return WellWriteInk.decode(body.querySelector('img[data-ink]').getAttribute('data-ink'))`)).strokes.length, 6, 'the cancelled stroke was kept, the hand drew nothing, and the long line was rubbed through in two places');
  // just after Done, the hand lands on Settings: it doesn't open
  await touch(`document.querySelector('#settingsBtn')`, { click: true, id: 45 });
  await wait(300);
  assert.equal(await js(`return !document.querySelector('#dlg').open`), true, 'a hand landing just after writing doesn’t open Settings');
  await wait(1700);
  await touch(`document.querySelector('#settingsBtn')`, { click: true, id: 46 });
  await wait(400);
  assert.equal(await js(`return document.querySelector('#dlg').open`), true, 'a real tap later does');
  await js(`document.querySelector('#dlg').close()`); await wait(300);
  assert.equal(await js(`return state.current.kind === 'note' && !!body.querySelector('img[data-ink]')`), true);
  await js(`await saveNow()`);
  await click('#noteBack'); await wait(600);
  assert.equal(await js(`return document.querySelectorAll('.nv-card').length`), 2);
  assert.equal(await js(`return document.querySelectorAll('.nv-chip').length`), 3, 'All, Prayer, Work');
  await shot('n4-journal-two-notes');

  // a handwritten note started and cancelled leaves nothing behind
  await click('#noteInk'); await wait(400);
  await js(`[...document.querySelectorAll('.ink-pad button')].find(b => b.textContent === 'Cancel').click()`); await wait(500);
  assert.equal(await js(`return state.mode`), 'notes', 'back to the list');
  assert.equal(await js(`return state.metas.filter(m => m.kind === 'note').length`), 2);

  // filter by category
  await js(`[...document.querySelectorAll('.nv-chip')].find(b => b.textContent.includes('Work')).click()`); await wait(300);
  assert.equal(await js(`return document.querySelectorAll('.nv-card').length`), 1, 'only Work');
  assert.match(await text('.nv-cat'), /Work/, 'new notes go in the category you are looking at');
  await js(`[...document.querySelectorAll('.nv-chip')].find(b => b.textContent.startsWith('All')).click()`); await wait(300);

  // ---- the Diary leaves the notes alone ----
  await click('.modeswitch [data-mode="journal"]'); await wait(500);
  assert.equal(await js(`return state.current && state.current.id`), diaryId, 'the Diary opens on its own page for today');
  assert.equal(await text('#topTitle'), 'Diary');
  assert.equal(await js(`return document.querySelector('#noteBack').hidden && !document.querySelector('#sheet').classList.contains('is-note')`), true);
  assert.match(await js(`return [...document.querySelectorAll('#list .item')].map(i => i.textContent).join(' | ')`), /Journal/, 'notes are marked in the sidebar list');

  // ---- the day before, a note there, and back to today ----
  await click('.modeswitch [data-mode="notes"]'); await wait(300);
  await js(`document.querySelector('.nv-step').click()`); await wait(300);
  assert.notEqual(await text('.nv-date'), 'Today');
  assert.match(await text('.nv-empty'), /No notes on this day/);
  await click('#noteType'); await wait(300);
  await js(`body.focus(); exec('insertText', 'Remembered this yesterday.'); await saveNow();`);
  assert.equal(await js(`return state.current.date < todayISO()`), true, 'the note is dated the day you were looking at');
  await click('#noteBack'); await wait(400);
  assert.notEqual(await text('.nv-date'), 'Today', 'back to that day');
  await js(`document.querySelector('.nv-today').click()`); await wait(300);
  const todayCards = () => js(`const e = document.querySelector('.nv-earlier'); return [...document.querySelectorAll('.nv-card')].filter(c => !e || (e.compareDocumentPosition(c) & Node.DOCUMENT_POSITION_PRECEDING)).length`);
  assert.equal(await todayCards(), 2, 'today has its own two');
  assert.equal(await text('.nv-earlier'), 'Earlier', 'earlier notes are listed under today’s');
  assert.equal(await text('.nv-dayhead'), 'Yesterday');
  assert.match(await js(`return [...document.querySelectorAll('.nv-card')].pop().textContent`), /Remembered this yesterday/, 'yesterday’s note is there without going back a day');
  // gone back a day, then away and back to the Journal: it opens on today again
  await js(`document.querySelector('.nv-dayhead').click()`); await wait(300);
  assert.equal(await text('.nv-dayhead'), null, 'just that day');
  assert.notEqual(await text('.nv-date'), 'Today');
  await click('.modeswitch [data-mode="journal"]'); await wait(400);
  await click('.modeswitch [data-mode="notes"]'); await wait(400);
  assert.equal(await text('.nv-date'), 'Today', 'the Journal tab always opens on today');
  // a stale day left from before midnight never files new notes under it
  await js(`state.notesDay = todayISO(); renderNotesView();`); await wait(200);
  assert.equal(await text('.nv-date'), 'Today');

  // ---- delete a note: back to its day ----
  await js(`document.querySelectorAll('.nv-card')[0].click()`); await wait(400);
  await js(`document.querySelector('#deleteBtn').click()`); await wait(300);
  await js(`[...document.querySelectorAll('#dlg button')].find(b => /Delete note/.test(b.textContent)).click()`); await wait(600);
  assert.equal(await js(`return state.mode`), 'notes');
  assert.equal(await todayCards(), 1);

  // ---- the notes stay notes after locking and unlocking ----
  await js(`lockNow()`); await wait(600);
  await js(`document.querySelector('#unlockPw').value = 'river-stone'; document.querySelector('#unlockForm').requestSubmit();`); await wait(2000);
  assert.equal(await js(`return state.metas.filter(m => m.kind === 'note').length`), 2, 'still two notes (one today, one yesterday)');

  // ---- phone size ----
  win.setMinimumSize(300, 500); win.setContentSize(380, 800); await wait(800);
  assert.ok(Math.abs(await js(`return innerWidth`) - 380) <= 2, 'phone width');
  assert.equal(await js(`return getComputedStyle(document.querySelector('#tabbar')).display !== 'none'`), true, 'the phone tab bar shows');
  const tabFit = await js(`return [...document.querySelectorAll('#tabbar button')].map(b => { const r = b.getBoundingClientRect(), s = b.querySelector('span'); return { w: Math.round(r.width), fits: !s || s.scrollWidth <= s.clientWidth + 1, right: r.right }; })`);
  assert.ok(tabFit.every(t => t.fits && t.right <= 381), 'every tab label fits: ' + JSON.stringify(tabFit));
  await click('.tabbar [data-mode="notes"]'); await wait(500);
  const over = await js(`return [...document.querySelectorAll('.nv-wrap *')].filter(n => n.getBoundingClientRect().right > innerWidth + 1).length`);
  assert.equal(over, 0, 'nothing off the side on a phone');
  await shot('n5-phone-journal');
  await js(`document.querySelector('.nv-card').click()`); await wait(500);
  await shot('n6-phone-note');

  const real = errors.filter(e => !/Autofill|dbus|DevTools|favicon/i.test(e || ''));
  assert.deepEqual(real, [], 'no errors in the page');
  console.log('notes e2e passed; screenshots in', OUT);
  app.exit(0);
}).catch(e => { console.error(e); app.exit(1); });
