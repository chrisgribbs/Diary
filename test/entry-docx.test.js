'use strict';
// One entry as a Word document (src/docx.js entryDocx): title and date, the writing, and with `pictures` the
// handwriting and photos as pictures.
const assert = require('assert');
const zlib = require('zlib');
const { entryDocx, entryFileName, longDate, pictureOf } = require('../src/docx');
const { unzip } = require('../scripts/library/parsers/common');

// a 30×20 PNG and a 40×10 JPEG header, as an entry keeps them
function png(w, h) {
  const chunk = (type, data) => { const b = Buffer.alloc(12 + data.length); b.writeUInt32BE(data.length, 0); b.write(type, 4); data.copy(b, 8); return b; };
  const ihdr = Buffer.alloc(13); ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 6;
  const raw = Buffer.alloc((w * 4 + 1) * h);
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk('IHDR', ihdr), chunk('IDAT', zlib.deflateSync(raw)), chunk('IEND', Buffer.alloc(0))]);
}
const jpeg = Buffer.from([0xFF, 0xD8, 0xFF, 0xE0, 0, 16, 74, 70, 73, 70, 0, 1, 1, 0, 0, 1, 0, 1, 0, 0, 0xFF, 0xC0, 0, 17, 8, 0, 10, 0, 40, 3, 1, 34, 0, 2, 17, 1, 3, 17, 1, 0xFF, 0xD9]);
const inkSrc = 'data:image/png;base64,' + png(1500, 600).toString('base64');
const photoSrc = 'data:image/jpeg;base64,' + jpeg.toString('base64');

assert.deepEqual([pictureOf(inkSrc).w, pictureOf(inkSrc).h], [1500, 600]);
assert.deepEqual([pictureOf(photoSrc).w, pictureOf(photoSrc).h], [40, 10]);
assert.equal(pictureOf('data:image/webp;base64,AAAA'), null);
assert.equal(longDate('2026-12-06'), 'Sunday 6 December 2026');
assert.equal(entryFileName({ title: 'Prayer: for Sarah & "Mum"?' , date: '2026-12-06' }), 'Prayer for Sarah Mum.docx');
assert.equal(entryFileName({ title: '', date: '2026-12-06' }), 'Journal 2026-12-06.docx');

const entry = {
  title: 'Monday walk', date: '2026-12-07', tags: ['prayer'],
  html: `<img src="${inkSrc}" data-ink="v1:AAAA" alt="Handwritten page"><p>Thank you Lord for <b>Sarah</b> &amp; the walk.</p><ul><li>Mum</li><li>the youth group</li></ul><p><img src="${photoSrc}" alt=""></p><h2>Later</h2><p>Still grateful.</p>`,
};

// typed text only: no pictures at all
const plain = unzip(entryDocx(entry));
const doc1 = plain['word/document.xml'].toString();
assert.match(doc1, /Monday walk/);
assert.match(doc1, /Monday 7 December 2026/);
assert.match(doc1, /Thank you Lord for /);
assert.match(doc1, /<w:b\/><\/w:rPr><w:t xml:space="preserve">Sarah/);
assert.match(doc1, /&amp; the walk/);
assert.match(doc1, /• <\/w:t>.*Mum/);
assert.match(doc1, /Heading2.*Later/);
assert.match(doc1, /#prayer/);
assert.ok(!/w:drawing/.test(doc1), 'no pictures');
assert.ok(!Object.keys(plain).some(n => n.startsWith('word/media/')));

// with pictures: the handwriting the width of the text, the photo at its own size, both in order
const full = unzip(entryDocx(entry, { pictures: true }));
const doc2 = full['word/document.xml'].toString();
assert.equal((doc2.match(/<w:drawing>/g) || []).length, 2);
assert.ok(doc2.indexOf('Handwriting') < doc2.indexOf('Thank you') && doc2.indexOf('Thank you') < doc2.indexOf('name="Photo"'), 'in the entry’s order');
const ext = [...doc2.matchAll(/<wp:extent cx="(\d+)" cy="(\d+)"/g)].map(m => [+m[1], +m[2]]);
assert.equal(ext[0][0], Math.round((21 - 2 * 2.54) * 360000), 'handwriting spans the text width');
assert.equal(Math.round(ext[0][0] / ext[0][1] * 10), 25, 'keeps its shape');
assert.equal(ext[1][0], Math.round(40 / 96 * 2.54 * 360000), 'photo at its own size');
assert.ok(full['word/media/image1.png'] && full['word/media/image2.jpeg']);
assert.match(full['[Content_Types].xml'].toString(), /Extension="png" ContentType="image\/png".*Extension="jpeg"/);
assert.match(full['word/_rels/document.xml.rels'].toString(), /rIdImg2.*media\/image2\.jpeg/);
assert.match(full['word/styles.xml'].toString(), /styleId="Picture"/);
assert.ok(!/w:before="2400"/.test(full['word/styles.xml'].toString()), 'title at the top of the page, not a title page');
require('fs').writeFileSync(require('os').tmpdir() + '/entry-test.docx', entryDocx(entry, { pictures: true }));
const dated = unzip(entryDocx({ title: 'Sunday, December 6, 2026', date: '2026-12-06', html: '<p>x</p>' }))['word/document.xml'].toString();
assert.ok(!/Subtitle/.test(dated), 'no second date under a date title');
console.log('entry docx tests passed');
