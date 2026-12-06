'use strict';
// Journal notes that synced to a device still on 1.37 (which didn't know about notes) lost their "note" mark there,
// so they sat in the Diary. Once that device updates, the next sync puts them back in the Journal.
// Run: node test/sync-notes.test.js
const assert = require('assert'), fs = require('fs'), os = require('os'), path = require('path');
const { Vault } = require('../src/vault');
const { Sync } = require('../src/sync');

const files = new Map(); let n = 0;
const drive = () => ({
  status: () => ({ available: true, connected: true, email: 'me@example.com' }),
  async syncFolderId() { return 'folder-1'; },
  async listFolder() { return [...files.values()].filter(f => !f.trashed).map(f => ({ id: f.id, name: f.name, version: String(f.version) })); },
  async putFile(_f, name, data, id) {
    if (id) { const f = files.get(id); f.data = Buffer.from(data); f.version++; return { id, version: String(f.version) }; }
    const f = { id: 'f' + (++n), name, data: Buffer.from(data), version: 1 }; files.set(f.id, f); return { id: f.id, version: '1' };
  },
  async readFile(id) { return files.get(id).data; },
  async trashFile(id) { files.get(id).trashed = true; },
});
const device = () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'ww-notes-'));
  const vault = new Vault(dir); vault.create('river-stone');
  return { dir, vault, sync: new Sync({ vault, drive: drive(), dataDir: dir, send: () => {} }) };
};

(async () => {
  const tablet = device(), phone = device();
  const note = tablet.vault.save({ kind: 'note', date: '2026-12-05', title: 'Prayer', html: '<p>For Sarah</p>', text: 'For Sarah' });
  const diary = tablet.vault.save({ date: '2026-12-05', title: 'Saturday', html: '<p>A day</p>', text: 'A day' });
  await tablet.sync.enable('river-stone');
  await phone.sync.enable('river-stone');
  assert.equal(phone.vault.list().find(m => m.id === note.id).kind, 'note', 'a note arrives as a note');

  // what 1.37 did on the phone: the same entry, same time, without the mark
  const e = phone.vault.get(note.id); delete e.kind;
  phone.vault.save({ ...e, keepUpdated: true });
  assert.notEqual(phone.vault.list().find(m => m.id === note.id).kind, 'note');
  await phone.sync.run();
  assert.notEqual(phone.vault.list().find(m => m.id === note.id).kind, 'note', 'nothing changed on Drive, so an ordinary sync leaves it');

  // the phone updates: the first sync with this version reads those entries again and mends them
  delete phone.sync.st.notesMended;
  const out = await phone.sync.run();
  const m = phone.vault.list().find(x => x.id === note.id);
  assert.equal(m.kind, 'note', 'back in the Journal');
  assert.equal(phone.vault.get(note.id).updated, note.updated, 'not counted as an edit');
  assert.equal(out.notesMended, 1);
  assert.notEqual(phone.vault.list().find(x => x.id === diary.id).kind, 'note', 'a Diary entry stays a Diary entry');
  // and it doesn't bounce back to the tablet as a change, or happen again
  await tablet.sync.run(); await phone.sync.run();   // settle anything else (quotes, study) first
  const puts = [...files.values()].reduce((a, f) => a + f.version, 0);
  const snap = new Map([...files.values()].map(f => [f.name, f.version]));
  await phone.sync.run(); await tablet.sync.run();
  assert.equal([...files.values()].reduce((a, f) => a + f.version, 0), puts, 'nothing sent: ' + [...files.values()].filter(f => snap.get(f.name) !== f.version).map(f => f.name));
  console.log('sync notes tests passed');
  for (const d of [tablet, phone]) fs.rmSync(d.dir, { recursive: true, force: true });
  process.exit(0);   // the sync timers would keep it running
})().catch(e => { console.error(e); process.exit(1); });
