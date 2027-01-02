'use strict';
/**
 * Builds the data the WordPress plugin ships with, from the app's own files, so the two never drift apart:
 *   data/books.json        the 66 books, their chapter counts, how many verses each chapter has, and the abbreviations people type
 *   data/web/NN.json       the World English Bible, one file per book (so a page loads one book, not the whole Bible)
 *   data/kjv/NN.json       the King James Version, the same way
 *   data/web-flat.txt      the WEB as plain lower-case words, for checking that a quotation really is Scripture
 *   data/corrections.json  misread references in the library, put right (made by scripts/library/corrections.js)
 *   data/classics.json     the 147 classics of Christian formation (the app's built-in pack)
 * Then writes dist/update.json (what sites read to find a newer version) and zips the plugin as dist/wellwrite-bible-study.zip (needs the `zip` command; skipped with --no-zip).
 *
 *   node wordpress-plugin/build.js
 */
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const root = path.join(__dirname, '..');
const out = path.join(__dirname, 'wellwrite-bible-study', 'data');
const { BOOKS } = require(path.join(root, 'src', 'bible-books'));
const { deaccent, NOT_WORD } = require(path.join(root, 'src', 'study', 'text'));

// The abbreviation table lives inside src/bible.js; read it from the source so there is one copy.
const src = fs.readFileSync(path.join(root, 'src', 'bible.js'), 'utf8');
const m = src.match(/const ABBR = (\{[\s\S]*?\n\});/);
if (!m) throw new Error('ABBR not found in src/bible.js');
const ABBR = (0, eval)('(' + m[1] + ')');

fs.rmSync(out, { recursive: true, force: true });
fs.mkdirSync(out, { recursive: true });
const pad = n => String(n).padStart(2, '0');
let flat = '';
const counts = [], verses = [];   // verses[book][chapter - 1]: the last verse, in whichever of the two Bibles goes further
for (const id of ['web', 'kjv']) {
  const t = JSON.parse(fs.readFileSync(path.join(root, 'bible', id + '.json'), 'utf8'));
  fs.mkdirSync(path.join(out, id));
  t.books.forEach((b, i) => {
    fs.writeFileSync(path.join(out, id, pad(i) + '.json'), JSON.stringify(b.chapters));
    verses[i] = b.chapters.map((ch, c) => ch.reduce((n, block) => block[0] === 'h' ? n : Math.max(n, ...block[1].map(v => v[0])), (verses[i] && verses[i][c]) || 0));
    if (id !== 'web') return;
    counts[i] = b.chapters.length;
    for (const ch of b.chapters) for (const block of ch) if (block[0] !== 'h') for (const [, text] of block[1]) flat += ' ' + text;
  });
}
fs.writeFileSync(path.join(out, 'books.json'), JSON.stringify({ books: BOOKS.map((b, i) => ({ name: b.name, chapters: counts[i], verses: verses[i] })), abbr: ABBR }));
fs.writeFileSync(path.join(out, 'web-flat.txt'), deaccent(flat).toLowerCase().replace(/[‘’`´]/g, "'").replace(NOT_WORD, ' ').replace(/\s+/g, ' ').trim());
fs.copyFileSync(path.join(__dirname, 'corrections.json'), path.join(out, 'corrections.json'));
const classics = JSON.parse(fs.readFileSync(path.join(root, 'src', 'readings', 'classics.json'), 'utf8'));
fs.writeFileSync(path.join(out, 'classics.json'), JSON.stringify({ version: classics.version || 1, items: (classics.items || []).filter(it => it.text && it.author).map(({ text, author, source, themes }) => ({ text, author, source, themes })) }));
console.log('data written to', path.relative(root, out));

// update.json: what a site reads to learn there is a newer version (see includes/class-wwbs-updater.php).
// The version comes from the plugin's header, and the notes from the Changelog in readme.txt.
const dist = path.join(__dirname, 'dist');
fs.mkdirSync(dist, { recursive: true });
const main = fs.readFileSync(path.join(__dirname, 'wellwrite-bible-study', 'wellwrite-bible-study.php'), 'utf8');
const readme = fs.readFileSync(path.join(__dirname, 'wellwrite-bible-study', 'readme.txt'), 'utf8');
const head = k => ((main.match(new RegExp('^ \\* ' + k + ':\\s*(.+)$', 'm')) || readme.match(new RegExp('^' + k + ':\\s*(.+)$', 'm')) || [])[1] || '').trim();
const version = head('Version');
if (!/^\d+\.\d+\.\d+$/.test(version)) throw new Error('No version in the plugin header');
if (!main.includes(`define( 'WWBS_VERSION', '${version}' );`) || head('Stable tag') !== version) throw new Error('The version in the header, WWBS_VERSION and readme.txt’s Stable tag must all be ' + version);
const changes = [];
for (const part of (readme.split(/^== Changelog ==$/m)[1] || '').split(/^= /m).slice(1)) {
  const [first, ...rest] = part.split('\n');
  changes.push({ version: first.replace(/\s*=\s*$/, '').trim(), notes: rest.filter(l => /^\*\s+/.test(l)).map(l => l.replace(/^\*\s+/, '').trim()) });
}
if (!changes.length || changes[0].version !== version) throw new Error('readme.txt’s Changelog needs an entry for ' + version + ' at the top');
fs.writeFileSync(path.join(dist, 'update.json'), JSON.stringify({
  version,
  package: 'https://github.com/chrisgribbs/Diary/releases/download/wp-plugin/wellwrite-bible-study.zip',
  requires: head('Requires at least'), requires_php: head('Requires PHP'), tested: head('Tested up to'),
  released: new Date().toISOString().slice(0, 10), changes
}, null, 1));
console.log('update.json for version', version);

if (!process.argv.includes('--no-zip')) {
  const zip = path.join(dist, 'wellwrite-bible-study.zip');
  fs.rmSync(zip, { force: true });
  execFileSync('zip', ['-rqX', zip, 'wellwrite-bible-study', '-x', '*.DS_Store'], { cwd: __dirname });
  console.log('zipped', path.relative(root, zip), (fs.statSync(zip).size / 1048576).toFixed(1) + ' MB');
}
