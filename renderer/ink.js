'use strict';
// Handwriting: a page you write on with a pen (or a finger or mouse), kept in an entry as a picture of the page
// plus the pen strokes themselves. The strokes keep every point's position, pressure and timing, so the page can
// be re-opened and added to, and later turned into typed text.
//
// Stored on the entry's <img> as data-ink="v1:<base64 of deflated JSON>", where the JSON is
//   { v: 1, w: 1000, h, at, s: [stroke…] }
// w, h: the page size in page units (always 1000 wide); at: when writing began (ms since 1970).
// Each stroke is a flat array: [colour, size, start, x, y, p, dx, dy, dp, dt, dx, dy, dp, dt, …]
// colour: index into COLOURS; size: pen width in page units; start: ms after `at`;
// x, y: tenths of a page unit; p: pressure 0–100; then each next point as differences from the one before,
// dt in ms. A stroke from the eraser is never stored; erasing removes whole strokes.
(() => {
  const W = 1000;                 // page width, in page units
  const LINE = 50, TOP = 110;     // ruled lines: spacing, and the first line on each page
  const PAGE = 1300;              // one page; Add a page (or writing near the bottom) adds another
  const MAX_PAGES = 12;           // a canvas can only be so tall
  const COLOURS = ['#141414', '#1f4fa8', '#b3261e', '#2e7d4f'];      // black is a true, neutral black (a navy one looked blue)
  const COLOURS_DARK = ['#ededed', '#8fb3ff', '#ff9a8f', '#7fd1a1'];   // the same inks, readable on the dark page   // the same inks, readable on the dark page
  const COLOUR_NAMES = ['Black', 'Blue', 'Red', 'Green'];
  const SIZES = [3, 5, 8];
  const SIZE_NAMES = ['Fine', 'Medium', 'Bold'];
  const pageCount = h => Math.max(1, Math.ceil((h - 1) / PAGE));
  const PREFIX = 'v1:';

  /* ---------- storing ---------- */
  async function deflate(bytes) {
    const s = new Blob([bytes]).stream().pipeThrough(new CompressionStream('deflate-raw'));
    return new Uint8Array(await new Response(s).arrayBuffer());
  }
  async function inflate(bytes) {
    const s = new Blob([bytes]).stream().pipeThrough(new DecompressionStream('deflate-raw'));
    return new Uint8Array(await new Response(s).arrayBuffer());
  }
  function toB64(u8) { let s = ''; for (let i = 0; i < u8.length; i += 0x8000) s += String.fromCharCode.apply(null, u8.subarray(i, i + 0x8000)); return btoa(s); }
  function fromB64(b) { const s = atob(b); const u = new Uint8Array(s.length); for (let i = 0; i < s.length; i++) u[i] = s.charCodeAt(i); return u; }

  /** strokes: [{ c, s, t0, pts: [{x, y, p, t}] }] → the data-ink text. */
  async function encode(page) {
    const s = page.strokes.filter(k => k.pts.length).map(k => {
      const a = [k.c, k.s, Math.max(0, Math.round(k.pts[0].t - page.at))];
      let px = 0, py = 0, pp = 0, pt = k.pts[0].t;
      k.pts.forEach((q, i) => {
        const x = Math.round(q.x * 10), y = Math.round(q.y * 10), p = Math.round(q.p * 100);
        if (i === 0) a.push(x, y, p); else a.push(x - px, y - py, p - pp, Math.max(0, Math.round(q.t - pt)));
        px = x; py = y; pp = p; pt = q.t;
      });
      return a;
    });
    const json = JSON.stringify({ v: 1, w: W, h: Math.round(page.h), at: Math.round(page.at), s });
    return PREFIX + toB64(await deflate(new TextEncoder().encode(json)));
  }

  /** The data-ink text → { h, at, strokes }; throws if it isn't handwriting WellWrite can read. */
  async function decode(text) {
    if (!String(text).startsWith(PREFIX)) throw new Error('Unknown handwriting format');
    const d = JSON.parse(new TextDecoder().decode(await inflate(fromB64(text.slice(PREFIX.length)))));
    if (d.v !== 1 || !Array.isArray(d.s)) throw new Error('Unknown handwriting format');
    const strokes = d.s.map(a => {
      const k = { c: a[0] | 0, s: +a[1] || SIZES[1], pts: [] };
      let x = a[3], y = a[4], p = a[5], t = d.at + a[2];
      k.pts.push({ x: x / 10, y: y / 10, p: p / 100, t });
      for (let i = 6; i + 3 < a.length + 0; i += 4) {
        x += a[i]; y += a[i + 1]; p += a[i + 2]; t += a[i + 3];
        k.pts.push({ x: x / 10, y: y / 10, p: p / 100, t });
      }
      return k;
    });
    return { h: Math.max(PAGE, +d.h || PAGE), at: +d.at || Date.now(), strokes };
  }

  /* ---------- drawing ---------- */
  /** The pad's page: the journal's own paper colour and faint ruled lines, with a marked break between pages. */
  function paper(ctx, h, look) {
    ctx.fillStyle = look.paper; ctx.fillRect(0, 0, W, h);
    ctx.strokeStyle = look.rule; ctx.lineWidth = 1.2;
    ctx.beginPath();
    for (let p = 0; p * PAGE < h; p++) {
      for (let y = p * PAGE + TOP; y < Math.min(h, (p + 1) * PAGE) - 20; y += LINE) { ctx.moveTo(0, y); ctx.lineTo(W, y); }
    }
    ctx.stroke();
    ctx.fillStyle = look.pencil; ctx.font = '500 22px system-ui, sans-serif'; ctx.textAlign = 'right';
    for (let p = 1; p * PAGE < h; p++) {
      const y = p * PAGE;
      ctx.save(); ctx.strokeStyle = look.pencil; ctx.globalAlpha = .55; ctx.setLineDash([10, 10]); ctx.lineWidth = 1.5;
      ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(W, y); ctx.stroke(); ctx.restore();
      ctx.fillText('Page ' + (p + 1), W - 8, y + 36);
    }
  }
  /** The colours to draw with: the app's own, so the pad looks like the journal page (light or dark). */
  function looks() {
    const cs = getComputedStyle(document.documentElement), v = n => cs.getPropertyValue(n).trim();
    const dark = cs.colorScheme === 'dark' || v('color-scheme') === 'dark';
    return { paper: v('--paper') || '#f3f4ef', rule: v('--rule') || '#d5d8cf', pencil: v('--pencil') || '#6a7080', inks: dark ? COLOURS_DARK : COLOURS };
  }
  const width = (k, p) => k.s * (0.35 + 0.9 * p);
  const mid = (a, b) => ({ x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, p: (a.p + b.p) / 2 });
  /** Draw a stroke's points from index `from` on (smoothed through the midpoints). */
  function drawStroke(ctx, k, from = 0, inks = COLOURS) {
    const pts = k.pts;
    ctx.strokeStyle = ctx.fillStyle = inks[k.c] || inks[0];
    ctx.lineCap = 'round'; ctx.lineJoin = 'round';
    if (pts.length === 1 || (pts.length === 2 && from === 0 && Math.hypot(pts[1].x - pts[0].x, pts[1].y - pts[0].y) < 0.5)) {
      ctx.beginPath(); ctx.arc(pts[0].x, pts[0].y, width(k, pts[0].p) / 2, 0, Math.PI * 2); ctx.fill();
      return;
    }
    for (let i = Math.max(1, from); i < pts.length; i++) {
      const a = i === 1 ? pts[0] : mid(pts[i - 2], pts[i - 1]);
      const b = mid(pts[i - 1], pts[i]);
      ctx.lineWidth = width(k, pts[i - 1].p);
      ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.quadraticCurveTo(pts[i - 1].x, pts[i - 1].y, b.x, b.y); ctx.stroke();
    }
  }
  /** How far down the page the writing goes. */
  const inkBottom = strokes => strokes.reduce((m, k) => k.pts.reduce((n, q) => Math.max(n, q.y + k.s), m), 0);


  /** The picture kept in the entry: just the ink, on a clear background, cropped to the writing, so it sits on the
   *  journal page like the typed text does (no card, no ruled lines). Dark mode lightens it with CSS. */
  function picture(page) {
    // Bands of writing, top to bottom; a blank stretch between them (the rest of a page, say) is closed up to two lines.
    const spans = page.strokes.map(k => { const ys = k.pts.map(q => q.y); return [Math.min(...ys) - k.s - 16, Math.max(...ys) + k.s + 16, k]; })
      .sort((a, b) => a[0] - b[0]);
    const bands = [];
    for (const [a, b, k] of spans) {
      const last = bands[bands.length - 1];
      if (last && a <= last.b + LINE * 2) { last.b = Math.max(last.b, b); last.ks.push(k); }
      else bands.push({ a: Math.max(0, a), b, ks: [k] });
    }
    let y = 0;
    for (const band of bands) { band.shift = y - band.a; y += band.b - band.a + LINE; }
    const h = Math.max(LINE, y - LINE);
    const scale = 1.5;
    const c = document.createElement('canvas');
    c.width = W * scale; c.height = Math.round(h * scale);
    const ctx = c.getContext('2d');
    for (const band of bands) {
      ctx.setTransform(scale, 0, 0, scale, 0, band.shift * scale);
      band.ks.forEach(k => drawStroke(ctx, k));
    }
    return c.toDataURL('image/png');
  }
  /** The handwriting as an AI model should see it, to type it out: black ink on white, every colour black, blank
   *  stretches closed up, cut into pictures no taller than about a page where there's a gap between lines. */
  function scan(page) {
    if (!page.strokes.length) return [];
    const spans = page.strokes.map(k => { const ys = k.pts.map(q => q.y); return [Math.min(...ys) - k.s - 16, Math.max(...ys) + k.s + 16, k]; })
      .sort((a, b) => a[0] - b[0]);
    const bands = [];
    for (const [a, b, k] of spans) {
      const last = bands[bands.length - 1];
      if (last && a <= last.b + LINE) { last.b = Math.max(last.b, b); last.ks.push(k); }
      else bands.push({ a: Math.max(0, a), b, ks: [k] });
    }
    let y = 0;
    for (const band of bands) { band.shift = y - band.a; y += band.b - band.a + LINE / 2; }
    const scale = 1.2, H = Math.ceil(y * scale), Wpx = Math.round(W * scale);
    const c = document.createElement('canvas'); c.width = Wpx; c.height = H;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, Wpx, H);
    const black = COLOURS.map(() => '#000');
    for (const band of bands) { ctx.setTransform(scale, 0, 0, scale, 0, band.shift * scale); band.ks.forEach(k => drawStroke(ctx, k, 0, black)); }
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    // rows with no ink, where a cut won't go through writing
    const px = ctx.getImageData(0, 0, Wpx, H).data, blank = new Uint8Array(H);
    for (let r = 0; r < H; r++) { let ink = false; for (let i = r * Wpx * 4, e = i + Wpx * 4; i < e; i += 16) if (px[i] < 200) { ink = true; break; } blank[r] = ink ? 0 : 1; }
    const MAXH = Math.round(PAGE * scale), out = [];
    for (let top = 0; top < H;) {
      let end = Math.min(H, top + MAXH);
      if (end < H) { let cut = end; while (cut > top + MAXH / 2 && !blank[cut]) cut--; if (cut > top + MAXH / 2) end = cut; }
      const piece = document.createElement('canvas'); piece.width = Wpx; piece.height = end - top;
      piece.getContext('2d').drawImage(c, 0, top, Wpx, end - top, 0, 0, Wpx, end - top);
      out.push(piece.toDataURL('image/jpeg', 0.85));
      top = end;
    }
    return out;
  }
  /** Redraw a handwritten picture already in an entry (pages from before 1.37 were kept on ruled paper). */
  async function refresh(img) {
    try { const page = await decode(img.getAttribute('data-ink')); if (page.strokes.length) img.src = picture(page); } catch {}
  }

  /* ---------- the writing pad ---------- */
  let penSeen = false;
  try { penSeen = localStorage.getItem('wellwrite.penSeen') === '1'; } catch {}
  const svg = d => `<svg viewBox="0 0 20 20" aria-hidden="true">${d}</svg>`;
  const IC = {
    pen: svg('<path d="M4 16l1-4 8.5-8.5a1.4 1.4 0 0 1 2 0l1 1a1.4 1.4 0 0 1 0 2L8 15z"/><path d="M12 5l3 3"/>'),
    eraser: svg('<path d="M8.5 16.5h8"/><path d="M3.8 12.2l7.5-7.5a1.5 1.5 0 0 1 2.1 0l2.9 2.9a1.5 1.5 0 0 1 0 2.1l-6.9 6.8H7.6l-3.8-3.7a1.1 1.1 0 0 1 0-.6z"/><path d="M7.6 8.4l5 5"/>'),
    undo: svg('<path d="M7 5L3.5 8.5 7 12"/><path d="M4 8.5h7.5a4.5 4.5 0 0 1 0 9H9"/>'),
    redo: svg('<path d="M13 5l3.5 3.5L13 12"/><path d="M16 8.5H8.5a4.5 4.5 0 0 0 0 9H11"/>'),
    page: svg('<path d="M5 2.5h6.5L15 6v11.5H5z"/><path d="M11.5 2.5V6H15"/><path d="M10 9v6M7 12h6"/>'),
  };

  /**
   * Open the pad. existing: data-ink text of a page to carry on with, or null for a new page.
   * Resolves { dataUrl, ink } when you press Done, 'delete' if you delete the page, or null if you cancel.
   */
  function open(existing, { title = '' } = {}) {
    return new Promise(async resolve => {
      let page;
      try { page = existing ? await decode(existing) : null; }
      catch { resolve(null); throw new Error('This handwriting can’t be opened'); }
      if (!page) page = { h: PAGE, at: Date.now(), strokes: [] };
      const undoStack = [], redoStack = [];
      let colour = 0, size = 1, erasing = false, changed = false;

      const el = (tag, attrs = {}, ...kids) => {
        const n = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs)) { if (k === 'html') n.innerHTML = v; else if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else if (v != null && v !== false) n.setAttribute(k, v); }
        n.append(...kids.filter(k => k != null));
        return n;
      };
      const tool = (label, html, onclick, extra = {}) => el('button', { type: 'button', class: 'ink-btn', title: label, 'aria-label': label, html, onclick, ...extra });

      const swatches = COLOURS.map((c, i) => el('button', { type: 'button', class: 'ink-swatch', title: COLOUR_NAMES[i], 'aria-label': COLOUR_NAMES[i] + ' ink', style: `--c:${c}`, onclick: () => { colour = i; setErase(false); sync(); } }));
      const sizes = SIZES.map((s, i) => el('button', { type: 'button', class: 'ink-size', title: SIZE_NAMES[i], 'aria-label': SIZE_NAMES[i] + ' pen', onclick: () => { size = i; setErase(false); sync(); } }, el('span', { style: `width:${s + 3}px;height:${s + 3}px` })));
      const penBtn = tool('Pen', IC.pen, () => { setErase(false); sync(); });
      const eraseBtn = tool('Eraser: rub over writing to rub it out (or hold your pen’s side button)', IC.eraser, () => { setErase(!erasing); sync(); });
      const undoBtn = tool('Undo', IC.undo, undo);
      const redoBtn = tool('Redo', IC.redo, redo);
      const clearBtn = el('button', { type: 'button', class: 'ink-text', onclick: clearAll }, 'Clear');
      const pageBtn = el('button', { type: 'button', class: 'ink-text ink-page-btn', title: 'Add a page', onclick: () => addPage(true), html: IC.page + '<span>Add a page</span>' });
      const hint = el('span', { class: 'ink-hint' });
      // Done, then the handwriting is read by AI and typed out below it (app.js typeOut)
      const typeBtn = el('button', { type: 'button', class: 'ink-text ink-type-btn', title: 'Keep the handwriting and add a typed copy below it (uses your OpenRouter key)', onclick: () => finish('type') }, 'Type it out');
      const canvas = el('canvas', { class: 'ink-canvas', 'aria-label': 'Handwriting page' });
      const moreBtn = el('button', { type: 'button', class: 'ink-more', onclick: () => addPage(true), html: IC.page + '<span>Add a page</span>' });
      const head = title ? el('div', { class: 'ink-head' }, el('div', { class: 'ink-title' }, title), el('div', { class: 'ink-sub' }, 'Writing by hand')) : null;
      const sheet = el('div', { class: 'ink-sheet' }, head, canvas, moreBtn);
      const scroller = el('div', { class: 'ink-scroll' }, sheet);
      const overlay = el('div', { class: 'ink-pad', role: 'dialog', 'aria-label': 'Write by hand' },
        el('div', { class: 'ink-bar' },
          el('div', { class: 'ink-group' }, penBtn, eraseBtn),
          el('div', { class: 'ink-group' }, ...swatches),
          el('div', { class: 'ink-group' }, ...sizes),
          el('div', { class: 'ink-group' }, undoBtn, redoBtn, clearBtn),
          el('div', { class: 'ink-group' }, pageBtn),
          hint,
          el('div', { class: 'ink-group ink-end' },
            existing ? el('button', { type: 'button', class: 'ink-text danger', onclick: () => finish('delete') }, 'Delete page') : null,
            typeBtn,
            el('button', { type: 'button', class: 'btn-plain', onclick: () => finish(null) }, 'Cancel'),
            el('button', { type: 'button', class: 'btn-ink', onclick: () => finish('done') }, 'Done'))),
        scroller);
      document.body.append(overlay);
      // No text box may have the keyboard while the pad is open: on Android (and Windows) the system's own
      // pen-to-text starts over a focused text box, draws in blue and takes the pen away from the pad.
      if (document.activeElement && document.activeElement !== document.body && document.activeElement.blur) document.activeElement.blur();
      // Everything behind the pad is locked (inert: nothing there can be focused, typed into or tapped) until it closes
      const behind = [...document.body.children].filter(n => n !== overlay && !n.inert && n.tagName !== 'SCRIPT' && n.tagName !== 'DIALOG');
      behind.forEach(n => { n.inert = true; });
      try { window.getSelection().removeAllRanges(); } catch {}
      const penPad = on => { try { const w = window.wellwrite; if (w && w.penPad) w.penPad(on).catch(() => {}); } catch {} };
      penPad(true);

      function setErase(on) { erasing = on; }
      function sync() {
        penBtn.classList.toggle('on', !erasing); eraseBtn.classList.toggle('on', erasing);
        swatches.forEach((b, i) => { b.classList.toggle('on', i === colour && !erasing); b.style.setProperty('--c', look.inks[i]); });
        sizes.forEach((b, i) => b.classList.toggle('on', i === size && !erasing));
        undoBtn.disabled = !undoStack.length; redoBtn.disabled = !redoStack.length;
        clearBtn.disabled = typeBtn.disabled = !page.strokes.length;
        const n = pageCount(page.h), full = n >= MAX_PAGES;
        pageBtn.disabled = moreBtn.disabled = full;
        moreBtn.lastChild.textContent = full ? `${MAX_PAGES} pages is the most for one piece of handwriting. Press Done, then write by hand again to carry on.` : 'Add a page';
        hint.textContent = (n > 1 ? `${n} pages · ` : '') + (penSeen ? 'Write with your pen; rest your hand on the screen if you like · scroll with a finger' : 'Write with a pen, finger or mouse · two fingers to scroll');
      }

      // ---- sizing: the page fills the width; drawing is in page units ----
      let scale = 1;
      const ctx = canvas.getContext('2d');
      let look = looks();
      function layout() {
        // On a phone the page is wider than the screen (scroll sideways) so the lines are far enough apart to write between.
        const cssW = Math.max(640, Math.min(scroller.clientWidth - 32, 960));
        sheet.style.width = cssW + 'px';
        scale = cssW / W;
        const dpr = window.devicePixelRatio || 1;
        canvas.style.width = cssW + 'px'; canvas.style.height = Math.round(page.h * scale) + 'px';
        canvas.width = Math.round(cssW * dpr); canvas.height = Math.round(page.h * scale * dpr);
        redraw();
      }
      function redraw() {
        const dpr = window.devicePixelRatio || 1;
        ctx.setTransform(scale * dpr, 0, 0, scale * dpr, 0, 0);
        paper(ctx, page.h, look);
        page.strokes.forEach(k => drawStroke(ctx, k, 0, look.inks));
      }
      /** Another page under the last one; with `go`, scroll so its top is in view. */
      function addPage(go) {
        const n = pageCount(page.h);
        if (n >= MAX_PAGES) return false;
        page.h = (n + 1) * PAGE; layout(); sync();
        if (go) scroller.scrollTo({ top: canvas.offsetTop + n * PAGE * scale - 70, behavior: 'smooth' });
        return true;
      }
      function growIfNeeded(y) {
        if (y > page.h - 300) addPage(false);
      }
      /** Writing right at the bottom edge of the screen: move the page up a few lines, gently, so the next line is in
       *  reach. (Moving it half a screen made the writing seem to vanish.) Anywhere else, the page stays where it is. */
      function followWriting(y) {
        const below = canvas.getBoundingClientRect().top + y * scale - scroller.getBoundingClientRect().bottom;
        if (below > -50) scroller.scrollBy({ top: Math.round(LINE * 3 * scale), behavior: 'smooth' });
      }
      const scheme = window.matchMedia('(prefers-color-scheme: dark)');
      const onScheme = () => { look = looks(); redraw(); sync(); };
      scheme.addEventListener('change', onScheme);
      const ro = new ResizeObserver(() => layout());
      ro.observe(scroller);

      // ---- undo ----
      function record(action) { undoStack.push(action); redoStack.length = 0; changed = true; sync(); }
      function undo() {
        const a = undoStack.pop(); if (!a) return;
        if (a.add) page.strokes.splice(page.strokes.indexOf(a.add), 1);
        if (a.removed) a.removed.forEach(([k, i]) => page.strokes.splice(i, 0, k));
        if (a.cleared) page.strokes = a.cleared.slice();
        if (a.before) page.strokes = a.before.slice();
        redoStack.push(a); changed = true; redraw(); sync();
      }
      function redo() {
        const a = redoStack.pop(); if (!a) return;
        if (a.add) page.strokes.push(a.add);
        if (a.removed) a.removed.slice().reverse().forEach(([k]) => page.strokes.splice(page.strokes.indexOf(k), 1));
        if (a.cleared) page.strokes = [];
        if (a.after) page.strokes = a.after.slice();
        undoStack.push(a); changed = true; redraw(); sync();
      }
      function clearAll() {
        if (!page.strokes.length) return;
        record({ cleared: page.strokes.slice() }); page.strokes = []; redraw(); sync();
      }

      // ---- pointers ----
      let current = null;          // { id, stroke } while writing
      let erase = null;            // { id, before: strokes, hit } while rubbing out
      const touches = new Map();   // finger id → last { x, y }, for scrolling
      const at = e => { const r = canvas.getBoundingClientRect(); return { x: (e.clientX - r.left) / scale, y: (e.clientY - r.top) / scale }; };
      const pressure = e => e.pointerType === 'pen' ? Math.min(1, Math.max(0.05, e.pressure || 0.5)) : 0.5;
      // the pen's eraser end, or its side (barrel) button held down
      const isEraserEnd = e => e.pointerType === 'pen' && (e.button === 5 || e.button === 2 || (e.buttons & 32) || (e.buttons & 2));

      // ---- palm rejection: a hand resting on the screen while you write is not a finger ----
      // While the pen is on the screen or hovering near it (and for a moment after), every touch is ignored: it doesn't
      // draw, scroll or press buttons. A touch as big as a palm is always ignored. Fingers scroll only with the pen away.
      const PALM_MS = 1500, PALM_SIZE = 36;
      let penAt = 0, penDown = false, blockTouchClicksUntil = 0;
      const rejected = new Set();
      const penNear = () => penDown || Date.now() - penAt < PALM_MS;
      const palmSized = e => (e.width || 0) > PALM_SIZE || (e.height || 0) > PALM_SIZE;
      const notePen = e => { if (e.pointerType === 'pen') { penAt = Date.now(); if (e.type === 'pointerdown') penDown = true; else if (e.type === 'pointerup' || e.type === 'pointercancel') penDown = false; } };
      for (const t of ['pointerover', 'pointerenter', 'pointermove', 'pointerdown', 'pointerup', 'pointercancel']) overlay.addEventListener(t, notePen, true);
      overlay.addEventListener('pointerdown', e => {
        if (e.pointerType !== 'touch') return;
        if (penNear() || palmSized(e)) {
          rejected.add(e.pointerId); blockTouchClicksUntil = Date.now() + 1000;
          e.preventDefault(); e.stopPropagation();
          // a finger stroke that a palm landed beside: the palm wins, nothing is drawn
          if (current && current.touch) { page.strokes.pop(); current = null; redraw(); }
        }
      }, true);
      for (const t of ['pointermove', 'pointerup', 'pointercancel']) overlay.addEventListener(t, e => {
        if (!rejected.has(e.pointerId)) return;
        e.preventDefault(); e.stopPropagation();
        if (t !== 'pointermove') rejected.delete(e.pointerId);
      }, true);
      // a palm that brushes a button doesn't press it (Cancel, Clear, Done…)
      overlay.addEventListener('click', e => {
        if (e.pointerType !== 'touch') return;
        // With a pen, the ink colour, size, pen/eraser and Clear change only by the pen (or a mouse): a hand brushing the
        // swatches used to turn black ink blue mid-sentence
        const penOnly = penSeen && e.target.closest('.ink-swatch, .ink-size, .ink-btn[aria-label="Pen"], .ink-btn[aria-label^="Eraser"], .ink-text:not(.ink-page-btn):not(.danger)');
        if (penOnly || Date.now() < blockTouchClicksUntil || penNear()) { e.preventDefault(); e.stopPropagation(); }
      }, true);
      overlay.addEventListener('contextmenu', e => e.preventDefault());   // a long press with the pen or a hand
      // Fingers scroll from anywhere on the pad, not just the page (the pad takes all touch itself, so a resting hand
      // can't slide it about)
      const fingers = new Map();
      scroller.addEventListener('pointerdown', e => {
        if (e.pointerType !== 'touch' || e.target === canvas || e.target.closest('button')) return;
        fingers.set(e.pointerId, { x: e.clientX, y: e.clientY });
      });
      scroller.addEventListener('pointermove', e => {
        const p0 = fingers.get(e.pointerId); if (!p0) return;
        scroller.scrollTop -= (e.clientY - p0.y) / fingers.size; scroller.scrollLeft -= (e.clientX - p0.x) / fingers.size;
        fingers.set(e.pointerId, { x: e.clientX, y: e.clientY });
      });
      for (const t of ['pointerup', 'pointercancel']) scroller.addEventListener(t, e => fingers.delete(e.pointerId));

      /** Rub out the ink under the rubber, like a real one: only the part of a stroke you rub over goes, and the
       *  stroke is split where you went through it. (Strokes are never changed in place, so undo can put them back.) */
      const RUB = 16;
      const rubRing = el('div', { class: 'ink-rub', 'aria-hidden': 'true' });
      sheet.append(rubRing);
      function showRub(q) {
        if (!q) { rubRing.style.display = 'none'; return; }
        const d = RUB * 2 * scale;
        Object.assign(rubRing.style, { display: 'block', width: d + 'px', height: d + 'px', left: (canvas.offsetLeft + q.x * scale - d / 2) + 'px', top: (canvas.offsetTop + q.y * scale - d / 2) + 'px' });
      }
      function eraseAt(q) {
        showRub(q);
        let any = false;
        for (let i = page.strokes.length - 1; i >= 0; i--) {
          const k = page.strokes[i], reach = RUB + k.s / 2;
          if (!k.pts.some(p => Math.hypot(p.x - q.x, p.y - q.y) < reach + 12)) continue;
          // fill in the line between points that are far apart, so the rubber can't skip a gap
          const pts = [];
          k.pts.forEach((p, j) => {
            const a = k.pts[j - 1];
            if (a) { const d = Math.hypot(p.x - a.x, p.y - a.y), n = Math.floor(d / 4);
              for (let t = 1; t < n; t++) pts.push({ ...a, x: a.x + (p.x - a.x) * t / n, y: a.y + (p.y - a.y) * t / n }); }
            pts.push(p);
          });
          const parts = [];
          let part = [];
          for (const p of pts) {
            if (Math.hypot(p.x - q.x, p.y - q.y) < reach) { if (part.length) parts.push(part); part = []; }
            else part.push(p);
          }
          if (part.length) parts.push(part);
          const kept = parts.filter(seg => seg.length > 1 || k.pts.length === 1);
          if (kept.length === 1 && kept[0].length === pts.length) continue;   // only near, not touched
          page.strokes.splice(i, 1, ...kept.map(seg => ({ ...k, pts: seg })));
          any = true;
        }
        if (any) { erase.hit = true; redraw(); }
      }

      canvas.addEventListener('pointerdown', e => {
        if (e.pointerType === 'pen' && !penSeen) { penSeen = true; try { localStorage.setItem('wellwrite.penSeen', '1'); } catch {} sync(); }
        if (e.pointerType === 'touch') {
          touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
          // A finger scrolls when you write with a pen (so a resting palm leaves no marks), or when a second finger lands.
          if (penSeen || touches.size > 1) {
            if (current && current.touch) { page.strokes.pop(); current = null; redraw(); }
            return;
          }
        }
        if (e.pointerType === 'mouse' && e.button !== 0) return;
        e.preventDefault();
        try { canvas.setPointerCapture(e.pointerId); } catch {}
        const q = at(e);
        if (erasing || isEraserEnd(e)) { erase = { id: e.pointerId, before: page.strokes.slice(), hit: false }; eraseAt(q); return; }
        const k = { c: colour, s: SIZES[size], pts: [{ ...q, p: pressure(e), t: Date.now() }] };
        page.strokes.push(k);
        current = { id: e.pointerId, stroke: k, touch: e.pointerType === 'touch' };
        drawStroke(ctx, k, 0, look.inks);
      });
      canvas.addEventListener('pointermove', e => {
        if (e.pointerType === 'touch' && touches.has(e.pointerId) && (!current || current.id !== e.pointerId)) {
          if (penSeen || touches.size > 1) {
            const p0 = touches.get(e.pointerId), n = Math.max(1, touches.size);
            scroller.scrollTop -= (e.clientY - p0.y) / n;
            scroller.scrollLeft -= (e.clientX - p0.x) / n;
            touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
          }
          return;
        }
        if (erase && erase.id === e.pointerId) { eraseAt(at(e)); return; }
        if (!current || current.id !== e.pointerId) return;
        const evs = e.getCoalescedEvents ? e.getCoalescedEvents() : [e];
        const k = current.stroke, from = k.pts.length;
        for (const ev of (evs.length ? evs : [e])) {
          const q = at(ev), last = k.pts[k.pts.length - 1];
          if (Math.hypot(q.x - last.x, q.y - last.y) < 0.6) continue;
          k.pts.push({ ...q, p: pressure(ev), t: Date.now() });
        }
        if (k.pts.length > from) drawStroke(ctx, k, from, look.inks);
      });
      const end = e => {
        touches.delete(e.pointerId);
        if (erase && erase.id === e.pointerId) {
          showRub(null);
          if (erase.hit) record({ before: erase.before, after: page.strokes.slice() });
          erase = null; return;
        }
        if (!current || current.id !== e.pointerId) return;
        const k = current.stroke; current = null;
        // Windows can cancel a pen stroke part-way (press-and-hold, flicks, the pen leaving the screen): keep what was
        // drawn. Only a cancelled tap (a single point) is dropped.
        if (e.type === 'pointercancel' && k.pts.length < 3) { page.strokes.splice(page.strokes.indexOf(k), 1); redraw(); return; }
        record({ add: k });
        const low = k.pts.reduce((m, q) => Math.max(m, q.y), 0);
        growIfNeeded(low);
        if (e.pointerType !== 'touch' || penSeen) followWriting(low);
      };
      canvas.addEventListener('pointerup', end);
      canvas.addEventListener('pointercancel', end);
      canvas.addEventListener('contextmenu', e => e.preventDefault());

      const onKey = e => {
        if (e.key === 'Escape') { e.preventDefault(); finish(null); }
        else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') { e.preventDefault(); e.shiftKey ? redo() : undo(); }
        else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'y') { e.preventDefault(); redo(); }
      };
      document.addEventListener('keydown', onKey, true);

      let closing = false;
      async function finish(how) {
        if (closing) return;
        if (how === null && changed && page.strokes.length && !window.confirm('Discard this handwriting?')) return;
        closing = true;
        let result = null;
        if (how === 'delete') result = 'delete';
        else if (how === 'done' || how === 'type') {
          if (!page.strokes.length) result = existing ? 'delete' : null;
          else if (!changed && existing) result = how === 'type' ? { same: true } : null;
          else result = { dataUrl: picture(page), ink: await encode(page) };
          if (result && result !== 'delete' && how === 'type') result.typeOut = true;
        }
        ro.disconnect(); penPad(false); behind.forEach(n => { n.inert = false; });
        scheme.removeEventListener('change', onScheme);
        document.removeEventListener('keydown', onKey, true);
        overlay.remove();
        resolve(result);
      }

      sync();
      layout();
    });
  }

  window.WellWriteInk = { open, encode, decode, picture, scan, refresh, PREFIX, PAGE };
})();
