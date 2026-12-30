// What the app's own engine chooses for a passage, to compare with the plugin's PHP port.
const path = require('path'); const root = path.join(__dirname, '..', '..');
const { Library } = require(root + '/src/study/library'); const { retrieve } = require(root + '/src/study/retrieve');
const refs = require(root + '/src/study/refs'); const bible = require(root + '/src/bible'); const { BOOKS } = require(root + '/src/bible-books');
const lib = new Library({ dir: process.env.WWBS_PACKS, fetch: null, builtinFile: root + '/src/readings/classics.json' });
const cases = JSON.parse(process.argv[2]);
(async () => {
  const out = [];
  for (const [text, mode, length, question] of cases) {
    const r = refs.parse(text); const name = BOOKS[r[0]].name;
    const v = bible.verseText(`${name} ${r[1]}:${r[2] || 1}-${r[2] ? r[4] : 200}`, 'web');
    const list = await retrieve(lib, null, { ref: r, passageText: v.text, question: question || '', mode, length });
    out.push({ label: refs.label(r), len: v.text.length, ids: list.map(x => x.id), byRef: lib.byRef(r, 80).length });
  }
  console.log(JSON.stringify(out));
})();
