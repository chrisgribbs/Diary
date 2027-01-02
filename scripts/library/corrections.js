'use strict';
/**
 * Corrections to the references in the library packs (release library-v1), for the WordPress plugin.
 *
 *   node scripts/library/corrections.js <folder of unpacked packs> wordpress-plugin/corrections.json
 *
 * Two kinds of fault are put right, without rebuilding the packs:
 *  1. Scanned books whose verse numbers were misread ("John 10:19–80" for 10:19–30). Each was checked against the
 *     readings either side of it, the text itself and, where the author quotes the verse, the Bible's own words.
 *  2. Expositions of a whole chapter in one long text, all tagged with the whole chapter. Where the author quotes
 *     the verses at the head of each part ("… (MARK x. 46-52)"), each extract is tagged with the part it belongs to.
 *
 * Output: { pack: { passage number: { was: old section, section: new section, refs: [stored refs] } } }. The plugin
 * only applies an entry when the passage still has the old section, so a rebuilt pack is never changed by mistake.
 */
const fs = require('fs');
const path = require('path');
const refs = require('../../src/study/refs');

const DIR = process.argv[2], OUT = process.argv[3];
const P = t => { const r = refs.parse(t); if (!r) throw new Error('bad reference ' + t); return r; };

// [pack, old reference in the section's name, right reference, and optionally the words to show instead]
const MISREAD = [
  ['devotional', 'Genesis 85:1–15', 'Genesis 35:1-15'], ['devotional', 'Genesis 41:14–86', 'Genesis 41:14-36'],
  ['devotional', 'Genesis 42:18–88', 'Genesis 42:18-38'], ['devotional', 'Exodus 9:13–85', 'Exodus 9:13-35'],
  ['devotional', 'Exodus 80:1–10', 'Exodus 30:1-10'], ['devotional', 'Exodus 85:1–19', 'Exodus 35:1-19'],
  ['devotional', 'Exodus 89:32–43', 'Exodus 39:32-43'], ['devotional', 'Exodus 40:17–88', 'Exodus 40:17-38'],
  ['devotional', 'Leviticus 23:15–82', 'Leviticus 23:15-32'], ['devotional', 'Numbers 85:16–34', 'Numbers 35:16-34'],
  ['devotional', 'Deuteronomy 5:22–83', 'Deuteronomy 5:22-33'], ['devotional', 'Joshua 8:80–85', 'Joshua 8:30-35'],
  ['devotional', 'Joshua 24:16–83', 'Joshua 24:16-33'], ['devotional', '1 Samuel 25:82', '1 Samuel 25:32'],
  ['devotional', '1 Kings 2:1–9:1', '1 Kings 2:1-9'],
  ['devotional', '2 Kings 18:26–387', '2 Kings 18:26-37'], ['devotional', '2 Kings 19:25–87', '2 Kings 19:25-37'],
  ['devotional', '2 Kings 28:5–14', '2 Kings 23:5-14'], ['devotional', '2 Kings 23:26–87', '2 Kings 23:26-37'],
  ['devotional', '2 Kings 25:22–80', '2 Kings 25:22-30'], ['devotional', '2 Chronicles 32:24–83', '2 Chronicles 32:24-33'],
  ['devotional', '2 Chronicles 33:1–138', '2 Chronicles 33:1-13'], ['devotional', '2 Chronicles 84:12–21', '2 Chronicles 34:12-21'],
  ['devotional', 'Hosea 18:1–14', 'Hosea 13:1-14'], ['devotional', 'Matthew 5:27–87', 'Matthew 5:27-37'],
  ['devotional', 'Matthew 8:28–84', 'Matthew 8:28-34'], ['devotional', 'Matthew 9:27–84', 'Matthew 9:27-34'],
  ['devotional', 'Matthew 12:38–59', 'Matthew 12:38-50'], ['devotional', 'Matthew 15:1–9', 'Matthew 13:1-9'],
  ['devotional', 'Matthew 19:25–50', 'Matthew 19:23-30'], ['devotional', 'Matthew 21:23–82', 'Matthew 21:23-32'],
  ['devotional', 'Matthew 22:384', 'Matthew 22:34-46'], ['devotional', 'Matthew 25:14–80', 'Matthew 25:14-30'],
  ['devotional', 'Mark 7:24–87', 'Mark 7:24-37'], ['devotional', 'Luke 1:26–388', 'Luke 1:26-38'],
  ['devotional', 'Luke 4:381', 'Luke 4:31-44'], ['devotional', 'Luke 11:383', 'Luke 11:33-44'],
  ['devotional', 'Luke 18:1–9', 'Luke 13:1-9', 'Fruitfulness Required'], ['devotional', 'Luke 22:24–84', 'Luke 22:24-34'],
  ['devotional', 'John 6:80', 'John 6:30-40'], ['devotional', 'John 7:382', 'John 7:32-39'],
  ['devotional', 'John 8:389', 'John 8:39-47'], ['devotional', 'John 10:19–80', 'John 10:19-30'],
  ['devotional', 'John 12:380', 'John 12:30-41'], ['devotional', 'John 138:21–80', 'John 13:21-30'],
  ['devotional', 'John 16:25–83', 'John 16:25-33'], ['devotional', 'Acts 20:28–88', 'Acts 20:28-38'],
  ['devotional', 'Romans 15:22–83', 'Romans 15:22-33'], ['devotional', '1 Corinthians 11:23–84', '1 Corinthians 11:23-34'],
  ['devotional', '2 Corinthians 11:22–383', '2 Corinthians 11:22-33'], ['devotional', 'Hebrews 10:26–89', 'Hebrews 10:26-39'],
  ['devotional', '1 John 8:18–24', '1 John 3:13-24'],
  ['maclaren', 'Galatians 6:25', 'Galatians 6:2-5'], ['maclaren', '1 Samuel 99:1–14', '1 Samuel 3:1-14'],
  ['maclaren', 'Mark 55:9', 'Mark 16:9'], ['maclaren', 'Luke 3:144', 'Luke 3:1-14'], ['maclaren', 'Luke 8:60', 'Luke 8:50'],
  ['maclaren', 'Romans 8:18', 'Romans 8:16', 'The Witness of the Spirit'], ['maclaren', '2 Corinthians 1:23', '2 Corinthians 1:22', 'Seal and Earnest'],
  ['maclaren', '2 Corinthians 5:2', '2 Corinthians 5:9', 'Pleasing Christ'], ['maclaren', 'Matthew 5:2', 'Matthew 5:3', 'The First Beatitude'],
  ['maclaren', 'Matthew 8:14', 'Matthew 8:1-4', 'The Touch That Cleanses'], ['maclaren', 'Isaiah 13:16', 'Isaiah 42:16', 'The Blind Man'],
  ['maclaren', 'Isaiah 3:3', 'Isaiah 52:3', 'A Paradox of Selling'], ['maclaren', 'John 15:14', 'John 15:1-4', 'The True Vine'],
  ['expositors', '2 Kings 5:31', 'Jeremiah 1:1-5:31'],
  ['expositors', 'Hosea 14:2–10', 'Hosea 14:1-9'],   // the author numbers the verses as the Hebrew Bible does
  ['commentary', 'Luke 21:109', 'Luke 21:19'], ['commentary', 'Genesis 3:34', 'Genesis 3:24'],
];
// One wrong reference among several right ones: drop it, keep the passage and its other verses.
const DROP = [['history', 747, [39, 11, 27, 11, 31]]];

const packs = {};
for (const id of fs.readdirSync(DIR)) packs[id] = { meta: JSON.parse(fs.readFileSync(path.join(DIR, id, 'meta.json'), 'utf8')), text: fs.readFileSync(path.join(DIR, id, 'text.bin')) };
const textOf = (id, i) => { const m = packs[id].meta[i]; return packs[id].text.subarray(m[3], m[3] + m[4]).toString('utf8'); };
const out = {};
const put = (id, i, section, list) => { (out[id] = out[id] || {})[i] = { was: packs[id].meta[i][5], section, refs: list }; };

for (const [id, from, to, title] of MISREAD) {
  let n = 0;
  packs[id].meta.forEach((m, i) => {
    if (!m[5].endsWith(`(${from})`) || (title && !m[5].includes(title))) return;
    const r = P(to);
    put(id, i, m[5].replace(`(${from})`, `(${refs.label(r)})`), [r]); n++;
  });
  if (!n) throw new Error(`not found: ${id} ${from} ${title || ''}`);
}
for (const [id, i, bad] of DROP) {
  const m = packs[id].meta[i], keep = m[2].filter(r => JSON.stringify(r) !== JSON.stringify(bad));
  if (keep.length === m[2].length) throw new Error('not found: ' + id + ' ' + i);
  put(id, i, m[5], keep);
}

// Whole-chapter expositions: the verses quoted at the head of each part.
const meta = packs.expositors.meta;
const CITE = /(?:[(\[]|[—–]|--)\s?([1-3I]{0,3}\s?[A-Z]{3,}\.?\s[ivxlc]+\.\s?\d{1,3}(?:\s?[-–]\s?\d{1,3})?)(?=[\s.,;)(])/g;
let parts = 0;
for (let i = 0; i < meta.length;) {
  let j = i; while (j < meta.length && meta[j][5] === meta[i][5]) j++;
  const r = meta[i][2].length === 1 ? meta[i][2][0] : null;
  if (r && r[2] === 0 && r[1] === r[3]) {
    const heads = [];   // per passage: [{ at, ref }], for quotations from this very chapter that open a part
    for (let k = i; k < j; k++) {
      const t = textOf('expositors', k);
      heads.push([...t.matchAll(CITE)].map(m => ({ m, ref: refs.parse(m[1]) }))
        .filter(x => x.ref && x.ref[0] === r[0] && x.ref[1] === r[1] && x.ref[3] === r[1] && x.ref[4] > x.ref[2] && /[”"’.!?]\s*$/.test(t.slice(0, x.m.index)))
        .map(x => { const q = x.m[0][0] === '[' ? -1 : t.lastIndexOf('“', x.m.index); return { at: q >= 0 && x.m.index - q < 2500 ? q : x.m.index, ref: x.ref }; }));
    }
    const distinct = new Set(heads.flat().map(x => String(x.ref)));
    const flat = heads.flat();
    const inOrder = flat.every((x, n) => !n || x.ref[2] >= flat[n - 1].ref[2]);
    if (distinct.size >= 2 && inOrder) {
      let now = null;
      for (let k = i; k < j; k++) {
        const list = [];
        const first = heads[k - i][0];
        if (now && (!first || first.at > 400)) list.push(now);
        for (const x of heads[k - i]) { now = x.ref; if (!list.some(y => String(y) === String(now))) list.push(now); }
        if (!list.length) continue;
        const span = [r[0], r[1], list[0][2], r[1], list[list.length - 1][4]];
        const title = meta[k][5].replace(/\s*\([^()]*\)$/, '');
        const [who, what] = title.includes(': ') ? [title.slice(0, title.indexOf(': ')), title.slice(title.indexOf(': ') + 2)] : ['', title];
        put('expositors', k, `${who ? who + ': ' : ''}${refs.label(span)} (in the chapter “${what}”)`, list); parts++;
      }
    }
  }
  i = j;
}
fs.writeFileSync(OUT, JSON.stringify(out));
for (const id in out) console.log(id, Object.keys(out[id]).length);
console.log('parts of chapters', parts);
