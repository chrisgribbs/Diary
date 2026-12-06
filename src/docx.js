'use strict';
/**
 * The book as a Word document (.docx): a title page, then each chapter on a new page with its heading and passage,
 * and the writing with its formatting, in the book's layout (font, spacing, indents, page size and margins). Built by hand (a .docx is a zip of a few XML files),
 * so it needs nothing installed. Phone-safe like the rest of src/.
 */
const zlib = require('zlib');
const Book = require('./book');

// ---------- a small zip writer (deflate, with CRC-32) ----------
const CRC = (() => { const t = new Int32Array(256); for (let n = 0; n < 256; n++) { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1; t[n] = c; } return t; })();
function crc32(buf) { let c = -1; for (let i = 0; i < buf.length; i++) c = CRC[(c ^ buf[i]) & 0xFF] ^ (c >>> 8); return (c ^ -1) >>> 0; }
function zip(files) {
  const parts = [], central = []; let off = 0;
  for (const [name, text] of files) {
    const data = Buffer.isBuffer(text) ? text : Buffer.from(text, 'utf8'), packed = zlib.deflateRawSync(data), nm = Buffer.from(name), crc = crc32(data);
    const h = Buffer.alloc(30);
    h.writeUInt32LE(0x04034b50, 0); h.writeUInt16LE(20, 4); h.writeUInt16LE(0x0800, 6); h.writeUInt16LE(8, 8);
    h.writeUInt32LE(crc, 14); h.writeUInt32LE(packed.length, 18); h.writeUInt32LE(data.length, 22); h.writeUInt16LE(nm.length, 26);
    const c = Buffer.alloc(46);
    c.writeUInt32LE(0x02014b50, 0); c.writeUInt16LE(20, 4); c.writeUInt16LE(20, 6); c.writeUInt16LE(0x0800, 8); c.writeUInt16LE(8, 10);
    c.writeUInt32LE(crc, 16); c.writeUInt32LE(packed.length, 20); c.writeUInt32LE(data.length, 24); c.writeUInt16LE(nm.length, 28); c.writeUInt32LE(off, 42);
    parts.push(h, nm, packed); central.push(c, nm); off += 30 + nm.length + packed.length;
  }
  const cd = Buffer.concat(central), end = Buffer.alloc(22);
  end.writeUInt32LE(0x06054b50, 0); end.writeUInt16LE(files.length, 8); end.writeUInt16LE(files.length, 10); end.writeUInt32LE(cd.length, 12); end.writeUInt32LE(off, 16);
  return Buffer.concat([...parts, cd, end]);
}

// ---------- the writing (the editor's HTML) as Word paragraphs ----------
const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const ENT = { nbsp: ' ', amp: '&', lt: '<', gt: '>', quot: '"', '#39': "'", apos: "'" };
const unent = s => s.replace(/&(#\d+|#x[0-9a-f]+|\w+);/gi, (m, e) => e[0] === '#' ? String.fromCodePoint(e[1].toLowerCase() === 'x' ? parseInt(e.slice(2), 16) : +e.slice(1)) : (ENT[e] ?? m));

// Classes the Book editor puts on a paragraph (renderer/book.js keeps only these).
const ALIGN = { 'al-l': 'left', 'al-c': 'center', 'al-r': 'right', 'al-j': 'both' };
const classesOf = attrs => ((/\bclass\s*=\s*"([^"]*)"/i.exec(attrs || '') || [])[1] || '').split(/\s+/).filter(Boolean);

/**
 * [{ style, runs: [{ text, b, i, u, s, sup, sub }], align, ind, first, br }] from a chapter's HTML.
 * `first` marks a paragraph that opens a section (after a heading, a quotation, a list, a break or the start),
 * which a book sets without a first-line indent. `br: 'page'` is a page break, style 'Break' a scene break.
 */
function paragraphs(html, { images = false } = {}) {
  const out = [];
  let cur = null, style = 'Normal', list = [], quoteCls = [], after = true;   // `after`: the next paragraph opens a section
  const fmt = { b: 0, i: 0, u: 0, s: 0, sup: 0, sub: 0 };
  const start = (s, cls = []) => {
    const st = s || style;
    if (!cur || cur.runs.length) { cur = { style: st, runs: [] }; out.push(cur); } else cur.style = st;
    const all = st === 'Quote' ? [...quoteCls, ...cls] : cls;
    cur.align = all.map(c => ALIGN[c]).filter(Boolean).pop() || '';
    cur.ind = Math.max(0, ...all.map(c => (/^ind([1-4])$/.exec(c) || [0, 0])[1] | 0));
    if (all.includes('poem')) cur.style = 'Poem';
    cur.first = cur.style === 'Normal' && after;
  };
  const end = () => { if (cur && cur.runs.length) after = cur.style !== 'Normal'; cur = null; };
  for (const m of String(html || '').matchAll(/<(\/?)([a-z0-9]+)([^>]*)>|([^<]+)/gi)) {
    if (m[4] != null) {
      const text = unent(m[4]).replace(/\s+/g, ' ');
      if (!text.trim() && !cur) continue;
      if (!cur) start();
      cur.runs.push({ text, b: fmt.b > 0, i: fmt.i > 0, u: fmt.u > 0, s: fmt.s > 0, sup: fmt.sup > 0, sub: fmt.sub > 0 });
      continue;
    }
    const close = m[1] === '/', tag = m[2].toLowerCase(), cls = close ? [] : classesOf(m[3]);
    if (/^(b|strong)$/.test(tag)) fmt.b += close ? -1 : 1;
    else if (/^(i|em|cite)$/.test(tag)) fmt.i += close ? -1 : 1;
    else if (tag === 'u') fmt.u += close ? -1 : 1;
    else if (/^(s|strike|del)$/.test(tag)) fmt.s += close ? -1 : 1;
    else if (tag === 'sup') fmt.sup += close ? -1 : 1;
    else if (tag === 'sub') fmt.sub += close ? -1 : 1;
    else if (tag === 'br') { if (cur) cur.runs.push({ br: true }); }
    else if (tag === 'img') {
      if (!images || close) continue;
      const src = (/\bsrc\s*=\s*"([^"]*)"/i.exec(m[3]) || [])[1] || '';
      end(); out.push({ style: 'Picture', runs: [], image: { src, ink: /\bdata-ink\s*=/i.test(m[3]) } }); after = true;
    }
    else if (tag === 'hr') {
      end();
      out.push(cls.includes('pb') ? { style: 'Normal', runs: [{ page: true }], pageBreak: true } : { style: 'Break', runs: [{ text: '*   *   *' }] });
      after = true;
    }
    else if (/^h[1-3]$/.test(tag)) { if (close) { end(); after = true; } else start(tag === 'h3' ? 'Heading3' : 'Heading2', cls); }
    else if (tag === 'blockquote') { end(); style = close ? 'Normal' : 'Quote'; quoteCls = close ? [] : cls; if (close) after = true; }
    else if (tag === 'ul' || tag === 'ol') { if (close) { list.pop(); after = true; } else list.push({ kind: tag, n: 0 }); end(); }
    else if (tag === 'li') {
      if (close) { end(); continue; }
      const l = list[list.length - 1] || { kind: 'ul', n: 0 }; l.n++;
      start('ListParagraph', cls); cur.runs.push({ text: l.kind === 'ol' ? `${l.n}. ` : '• ' });
    }
    else if (/^(p|div)$/.test(tag)) { if (close) end(); else start(null, cls); }
  }
  for (const p of out) {   // tidy the edges of each paragraph
    while (p.runs.length && p.runs[p.runs.length - 1].br) p.runs.pop();   // the editor's trailing <br>
    if (!p.runs.length && p.style === 'Poem') p.runs.push({ text: '' });   // an empty line: a stanza break
    const r = p.runs.filter(x => !x.br && !x.page);
    if (r.length) { r[0].text = r[0].text.replace(/^\s+/, ''); r[r.length - 1].text = r[r.length - 1].text.replace(/\s+$/, ''); }
  }
  const kept = out.filter(p => p.image || p.pageBreak || p.style === 'Poem' || p.runs.some(r => r.br || r.text));
  kept.forEach((p, n) => { if (p.style === 'Poem' && (!kept[n + 1] || kept[n + 1].style !== 'Poem')) p.endPoem = true; });   // space after a poem's last line
  return kept;
}

const cmTw = cm => Math.round(cm * 567);   // twentieths of a point
const run = r => {
  if (r.br) return '<w:r><w:br/></w:r>';
  if (r.page) return '<w:r><w:br w:type="page"/></w:r>';
  const pr = (r.b ? '<w:b/>' : '') + (r.i ? '<w:i/>' : '') + (r.s ? '<w:strike/>' : '') + (r.u ? '<w:u w:val="single"/>' : '')
    + (r.sup ? '<w:vertAlign w:val="superscript"/>' : r.sub ? '<w:vertAlign w:val="subscript"/>' : '');
  return `<w:r>${pr ? `<w:rPr>${pr}</w:rPr>` : ''}<w:t xml:space="preserve">${esc(r.text)}</w:t></w:r>`;
};
function para(style, runs, p = {}, layout = Book.LAYOUT) {
  const ind = [];
  if (p.ind) ind.push(`w:left="${(style === 'Quote' ? 720 : style === 'ListParagraph' ? 720 : 0) + p.ind * 720}"`);
  if (p.first && layout.indent) ind.push('w:firstLine="0"');
  const pPr = `<w:pStyle w:val="${style}"/>${p.endPoem ? `<w:spacing w:after="${Math.round(layout.after * 20)}"/>` : ''}${p.align ? `<w:jc w:val="${p.align}"/>` : ''}${ind.length ? `<w:ind ${ind.join(' ')}/>` : ''}`;
  return `<w:p><w:pPr>${pPr}</w:pPr>${runs.map(run).join('')}</w:p>`;
}
const plain = (style, text) => para(style, [{ text }]);

function documentXml(book) {
  const L = book.info.layout, body = [];
  body.push(plain('Title', book.info.title));
  if (book.info.subtitle) body.push(plain('Subtitle', book.info.subtitle));
  const chapters = Book.ordered(book);
  chapters.forEach((c, n) => {
    body.push(plain('Heading1', c.title || `Chapter ${n + 1}`));
    if (c.passage) body.push(plain('Passage', c.passage));
    for (const p of paragraphs(c.html)) body.push(para(p.style, p.runs, p, L));
  });
  const [w, h] = Book.PAGES[L.page], m = cmTw(Book.MARGINS[L.margins]);
  return `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>${body.join('')}<w:sectPr><w:pgSz w:w="${cmTw(w)}" w:h="${cmTw(h)}"/><w:pgMar w:top="${m}" w:right="${m}" w:bottom="${m}" w:left="${m}" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr></w:body></w:document>`;
}

/** The styles, from the book's layout: the font, size, line and paragraph spacing, first-line indent and justification. */
function stylesXml(L) {
  const font = esc(L.font), hp = n => Math.round(n * 2);   // Word sizes are in half-points
  const body = Math.round(L.size * 2), noFirst = '<w:ind w:firstLine="0"/>', left = L.justify ? '<w:jc w:val="left"/>' : '';
  return `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="${font}" w:hAnsi="${font}" w:cs="${font}" w:eastAsia="${font}"/><w:sz w:val="${body}"/><w:szCs w:val="${body}"/><w:lang w:val="en-AU"/></w:rPr></w:rPrDefault>
<w:pPrDefault><w:pPr><w:spacing w:after="${Math.round(L.after * 20)}" w:line="${Math.round(L.line * 240)}" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>
<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/><w:pPr><w:widowControl/>${L.indent ? `<w:ind w:firstLine="${cmTw(L.indent)}"/>` : ''}${L.justify ? '<w:jc w:val="both"/>' : ''}</w:pPr></w:style>
<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:spacing w:before="2400" w:after="240"/>${noFirst}<w:jc w:val="center"/></w:pPr><w:rPr><w:sz w:val="${hp(L.size * 2.33)}"/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="Subtitle"><w:name w:val="Subtitle"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr>${noFirst}<w:jc w:val="center"/></w:pPr><w:rPr><w:i/><w:sz w:val="${hp(L.size * 1.25)}"/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:pageBreakBefore/><w:spacing w:before="1200" w:after="120"/>${noFirst}${left}<w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:sz w:val="${hp(L.size * 1.67)}"/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:spacing w:before="360" w:after="120"/>${noFirst}${left}<w:outlineLvl w:val="1"/></w:pPr><w:rPr><w:b/><w:sz w:val="${hp(L.size * 1.17)}"/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="Heading3"><w:name w:val="heading 3"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:spacing w:before="240" w:after="80"/>${noFirst}${left}<w:outlineLvl w:val="2"/></w:pPr><w:rPr><w:b/><w:i/><w:sz w:val="${body}"/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="Passage"><w:name w:val="Passage"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:pPr><w:spacing w:after="480"/>${noFirst}${left}</w:pPr><w:rPr><w:i/><w:color w:val="666666"/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="Quote"><w:name w:val="Quote"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:ind w:left="720" w:right="720" w:firstLine="0"/></w:pPr><w:rPr><w:i/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="Poem"><w:name w:val="Poem"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:spacing w:after="0"/>${noFirst}${left}</w:pPr></w:style>
<w:style w:type="paragraph" w:styleId="Break"><w:name w:val="Scene break"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:before="240" w:after="240"/>${noFirst}<w:jc w:val="center"/></w:pPr></w:style>
<w:style w:type="paragraph" w:styleId="ListParagraph"><w:name w:val="List Paragraph"/><w:basedOn w:val="Normal"/><w:pPr><w:ind w:left="720" w:hanging="360" w:firstLine="0"/>${left}<w:spacing w:after="80"/></w:pPr></w:style>
</w:styles>`;
}

function bookDocx(book) {
  book = Book.cleanBook(book);
  return zip([
    ['[Content_Types].xml', `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>`],
    ['_rels/.rels', `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>`],
    ['docProps/core.xml', `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>${esc(book.info.title)}</dc:title><dc:creator>WellWrite</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">${new Date().toISOString().slice(0, 19)}Z</dcterms:created></cp:coreProperties>`],
    ['word/_rels/document.xml.rels', `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>`],
    ['word/styles.xml', stylesXml(book.info.layout)],
    ['word/document.xml', documentXml(book)],
  ]);
}

// ---------- one journal entry or note as a Word document ----------
// Its title and date, then the writing with its formatting. With `pictures`, handwritten pages and photos go in as
// pictures too; without, only the text (including any typed copy of the handwriting) is kept.
const EMU_CM = 360000;
/** A picture from a data: URL → { bytes, ext, mime, w, h } (pixels), or null if Word can't show it. */
function pictureOf(src) {
  const m = /^data:image\/(png|jpe?g|gif);base64,([A-Za-z0-9+/=]+)$/i.exec(String(src || ''));
  if (!m) return null;
  const bytes = Buffer.from(m[2], 'base64'), kind = m[1].toLowerCase().replace('jpg', 'jpeg');
  let w = 0, h = 0;
  if (kind === 'png' && bytes.length > 24 && bytes.readUInt32BE(12) === 0x49484452) { w = bytes.readUInt32BE(16); h = bytes.readUInt32BE(20); }
  else if (kind === 'gif' && bytes.length > 10) { w = bytes.readUInt16LE(6); h = bytes.readUInt16LE(8); }
  else if (kind === 'jpeg') {
    for (let i = 2; i + 9 < bytes.length;) {
      if (bytes[i] !== 0xFF) { i++; continue; }
      const mk = bytes[i + 1];
      if (mk >= 0xC0 && mk <= 0xCF && mk !== 0xC4 && mk !== 0xC8 && mk !== 0xCC) { h = bytes.readUInt16BE(i + 5); w = bytes.readUInt16BE(i + 7); break; }
      if (mk === 0xD8 || mk === 0x01 || (mk >= 0xD0 && mk <= 0xD7)) { i += 2; continue; }
      i += 2 + bytes.readUInt16BE(i + 2);
    }
  }
  if (!w || !h) return null;
  return { bytes, ext: kind === 'jpeg' ? 'jpeg' : kind, mime: 'image/' + kind, w, h };
}
const NS = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';
function drawing(n, rid, cx, cy, name) {
  return `<w:p><w:pPr><w:pStyle w:val="Picture"/></w:pPr><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="${cx}" cy="${cy}"/><wp:docPr id="${n}" name="${esc(name)}"/><wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="${n}" name="${esc(name)}"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="${rid}"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="${cx}" cy="${cy}"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>`;
}
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
/** "Sunday 6 December 2026" from "2026-12-06" (no Intl: the phone's engine has no locale data). */
function longDate(iso) {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso || ''));
  if (!m) return '';
  const d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
  return `${DAYS[d.getUTCDay()]} ${+m[3]} ${MONTHS[+m[2] - 1]} ${m[1]}`;
}

/** entry: { title, date, html, tags? }; pictures: include handwriting and photos. Returns the .docx as a Buffer. */
function entryDocx(entry, { pictures = false } = {}) {
  const L = { ...Book.LAYOUT };
  const [pw, ph] = Book.PAGES[L.page], margin = Book.MARGINS[L.margins];
  const maxW = (pw - 2 * margin) * EMU_CM, maxH = (ph - 2 * margin - 1) * EMU_CM;
  const date = longDate(entry.date);
  const title = String(entry.title || '').trim() || date || 'Journal entry';
  const body = [plain('Title', title)];
  // the date under the title, unless the title is the date already (an untitled entry's is, in any wording)
  const [y, mo] = String(entry.date || '').split('-');
  const titleIsDate = date && title.includes(y) && title.toLowerCase().includes(MONTHS[+mo - 1].toLowerCase());
  if (date && !titleIsDate) body.push(plain('Subtitle', date));
  const media = [];
  for (const p of paragraphs(entry.html, { images: pictures })) {
    if (!p.image) { body.push(para(p.style, p.runs, p, L)); continue; }
    const pic = pictureOf(p.image.src);
    if (!pic) continue;
    // a handwritten page is drawn the width of the page; a photo at its own size (96 per inch), never wider than the text
    let cx = p.image.ink ? maxW : Math.min(maxW, pic.w / 96 * 2.54 * EMU_CM);
    let cy = cx * pic.h / pic.w;
    if (cy > maxH) { cx *= maxH / cy; cy = maxH; }
    const n = media.length + 1, rid = 'rIdImg' + n;
    media.push({ name: `image${n}.${pic.ext}`, rid, pic });
    body.push(drawing(n, rid, Math.round(cx), Math.round(cy), p.image.ink ? 'Handwriting' : 'Photo'));
  }
  if (Array.isArray(entry.tags) && entry.tags.length) body.push(plain('Tags', entry.tags.map(t => '#' + t).join('  ')));
  const m = cmTw(margin);
  const documentXml = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document ${NS}><w:body>${body.join('')}<w:sectPr><w:pgSz w:w="${cmTw(pw)}" w:h="${cmTw(ph)}"/><w:pgMar w:top="${m}" w:right="${m}" w:bottom="${m}" w:left="${m}" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr></w:body></w:document>`;
  // the book's styles, but a journal page: the title at the top of the page, on the left
  const styles = stylesXml(L)
    .replace('<w:spacing w:before="2400" w:after="240"/><w:ind w:firstLine="0"/><w:jc w:val="center"/>', '<w:spacing w:before="0" w:after="60"/><w:ind w:firstLine="0"/>')
    .replace(/(w:styleId="Subtitle">.*?<w:pPr>)<w:ind w:firstLine="0"\/><w:jc w:val="center"\/>/, '$1<w:ind w:firstLine="0"/><w:spacing w:after="360"/>')
    .replace('</w:styles>', '<w:style w:type="paragraph" w:styleId="Picture"><w:name w:val="Picture"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:before="120" w:after="120" w:line="240" w:lineRule="auto"/><w:ind w:firstLine="0"/></w:pPr></w:style>'
      + '<w:style w:type="paragraph" w:styleId="Tags"><w:name w:val="Tags"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:before="360"/></w:pPr><w:rPr><w:color w:val="666666"/><w:sz w:val="20"/></w:rPr></w:style></w:styles>');
  const exts = [...new Set(media.map(x => x.pic.ext))];
  return zip([
    ['[Content_Types].xml', `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>${exts.map(e => `<Default Extension="${e}" ContentType="image/${e}"/>`).join('')}<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>`],
    ['_rels/.rels', `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>`],
    ['docProps/core.xml', `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>${esc(title)}</dc:title><dc:creator>WellWrite</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">${new Date().toISOString().slice(0, 19)}Z</dcterms:created></cp:coreProperties>`],
    ['word/_rels/document.xml.rels', `<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>${media.map(x => `<Relationship Id="${x.rid}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/${x.name}"/>`).join('')}</Relationships>`],
    ['word/styles.xml', styles],
    ['word/document.xml', documentXml],
    ...media.map(x => ['word/media/' + x.name, x.pic.bytes]),
  ]);
}
/** A file name for an entry's Word document: its title (or date), without characters Windows won't allow. */
function entryFileName(entry) {
  const t = String(entry.title || '').replace(/[\\/:*?"<>|#&%'’]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 70);
  return (t || `Journal ${String(entry.date || '').slice(0, 10)}`.trim()) + '.docx';
}

module.exports = { bookDocx, entryDocx, entryFileName, longDate, pictureOf, paragraphs, zip, crc32 };
