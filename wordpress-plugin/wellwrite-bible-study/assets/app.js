/* WellWrite: the reader, the commentaries and the studies. Plain JavaScript, no build step. */
(function () {
  'use strict';
  var C = window.WWBS, root = document.getElementById('wwbs-app');
  if (!C || !root) return;

  // ---------- small helpers ----------
  function h(tag, attrs, kids) {
    var el = document.createElement(tag);
    for (var k in attrs || {}) {
      if (attrs[k] == null || attrs[k] === false) continue;
      if (k === 'text') el.textContent = attrs[k];
      else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), attrs[k]);
      else if (k === 'class') el.className = attrs[k];
      else el.setAttribute(k, attrs[k] === true ? '' : attrs[k]);
    }
    (Array.isArray(kids) ? kids : kids == null ? [] : [kids]).forEach(function (c) { if (c != null) el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return el;
  }
  function clear(el) { while (el.firstChild) el.removeChild(el.firstChild); return el; }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  // The site's address for a request. (Without "pretty" permalinks the address already has a "?", so ours becomes "&".)
  function url(path) { return C.rest + (C.rest.indexOf('?') >= 0 ? path.replace('?', '&') : path); }
  function headers(json) { var hd = { 'X-WP-Nonce': C.nonce, 'X-WWBS-Post': String(C.post || 0) }; if (json) hd['Content-Type'] = 'application/json'; return hd; }
  function api(path, opts) {
    opts = opts || {};
    return fetch(url(path), {
      method: opts.method || 'GET', credentials: 'same-origin',
      headers: headers(!!opts.body),
      body: opts.body ? JSON.stringify(opts.body) : undefined
    }).then(function (r) {
      return r.json().catch(function () { return null; }).then(function (j) {
        if (!r.ok) throw new Error((j && j.message) || (r.status === 403 ? 'Your session has ended. Reload the page and log in again.' : 'Something went wrong. Please try again.'));
        return j;
      });
    });
  }
  function qs(o) { return Object.keys(o).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(o[k]); }).join('&'); }
  function when(iso) { try { return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }); } catch (e) { return ''; } }
  function remember(k, v) { try { if (v === undefined) return localStorage.getItem('wwbs.' + k); localStorage.setItem('wwbs.' + k, v); } catch (e) { return null; } }

  // ---------- Markdown, as the studies use it (headings, bold, italics, lists), with source labels made into buttons ----------
  function inline(s) {
    return esc(s)
      .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
      .replace(/(^|[^*\w])\*([^*\n]+)\*(?!\*)/g, '$1<em>$2</em>')
      .replace(/\[(S\d+(?:\s*,\s*S\d+)*)\]/g, function (_, list) {
        return list.split(/\s*,\s*/).map(function (l) { return '<button type="button" class="wwbs-cite" data-s="' + l.slice(1) + '" title="Show this source">' + l + '</button>'; }).join('');
      });
  }
  function markdown(md) {
    var out = [], list = null, para = [];
    function flush() {
      if (para.length) { out.push('<p>' + inline(para.join(' ')) + '</p>'); para = []; }
      if (list) { out.push('<' + list.tag + '>' + list.items.map(function (i) { return '<li>' + inline(i) + '</li>'; }).join('') + '</' + list.tag + '>'); list = null; }
    }
    String(md || '').split('\n').forEach(function (line) {
      var m;
      if (!line.trim()) { flush(); return; }
      if ((m = line.match(/^(#{1,3})\s+(.+)$/))) { flush(); out.push('<h' + (m[1].length + 1) + '>' + inline(m[2]) + '</h' + (m[1].length + 1) + '>'); return; }
      if ((m = line.match(/^\s*(\d+)[.)]\s+(.+)$/))) { if (para.length || (list && list.tag !== 'ol')) flush(); list = list || { tag: 'ol', items: [] }; list.items.push(m[2]); return; }
      if ((m = line.match(/^\s*[-*•]\s+(.+)$/))) { if (para.length || (list && list.tag !== 'ul')) flush(); list = list || { tag: 'ul', items: [] }; list.items.push(m[1]); return; }
      if ((m = line.match(/^>\s?(.*)$/))) { flush(); out.push('<blockquote>' + inline(m[1]) + '</blockquote>'); return; }
      if (list) { list.items[list.items.length - 1] += ' ' + line.trim(); return; }
      para.push(line.trim());
    });
    flush();
    return out.join('');
  }

  // ---------- state ----------
  var S = {
    v: (C.versions.some(function (x) { return x.id === remember('v'); }) && remember('v')) || (C.versions.some(function (x) { return x.id === C.version; }) ? C.version : 'web'),
    b: C.start[0], c: C.start[1], sel: C.start[2] ? [C.start[2], C.start[4] || C.start[2]] : null,
    tab: 'commentary', mode: remember('mode') || C.modes[0].id, length: remember('length') || 'standard',
    study: null, answer: null, writing: false, writingTab: '', left: C.left, narrow: undefined
  };
  if (!C.modes.some(function (m) { return m.id === S.mode; })) S.mode = C.modes[0].id;
  if (!C.lengths.some(function (l) { return l.id === S.length; })) S.length = 'standard';
  function ref() { return S.sel ? [S.b, S.c, S.sel[0], S.c, S.sel[1]] : [S.b, S.c, 0, S.c, 0]; }
  function label() {
    var n = C.books[S.b].name.replace(/^Psalms$/, 'Psalm');
    return !S.sel ? n + ' ' + S.c : n + ' ' + S.c + ':' + S.sel[0] + (S.sel[1] !== S.sel[0] ? '–' + S.sel[1] : '');
  }

  // ---------- layout ----------
  var bookSel = h('select', { 'aria-label': 'Book', onchange: function () { go(+bookSel.value, 1); } }, C.books.map(function (b, i) { return h('option', { value: i, text: b.name }); }));
  var chapSel = h('select', { 'aria-label': 'Chapter', onchange: function () { go(S.b, +chapSel.value); } });
  var verSel = h('select', { class: 'wwbs-version', 'aria-label': 'Bible version', onchange: function () { S.v = verSel.value; remember('v', S.v); loadChapter(); saveState(); } }, C.versions.map(function (v) { return h('option', { value: v.id, text: v.abbr && v.abbr !== v.name ? v.abbr + ': ' + v.name : v.name }); }));
  var goBox = h('input', { type: 'search', placeholder: 'Go to… e.g. Rom 8:28', 'aria-label': 'Go to a passage', class: 'wwbs-go' });
  var goForm = h('form', { class: 'wwbs-goform', onsubmit: function (e) {
    e.preventDefault();
    if (!goBox.value.trim()) return;
    api('/ref?' + qs({ text: goBox.value })).then(function (r) { goBox.value = ''; goRef(r.ref, r.last); if (S.narrow && S.tab !== 'bible') show('bible'); }).catch(function (e2) { note(e2.message); });
  } }, [goBox, h('button', { type: 'submit', text: 'Go' })]);
  var noteEl = h('div', { class: 'wwbs-note', role: 'status' });
  function note(t) { noteEl.textContent = t || ''; if (t) setTimeout(function () { if (noteEl.textContent === t) noteEl.textContent = ''; }, 6000); }
  var textEl = h('div', { class: 'wwbs-text', tabindex: '0' });
  var selBar = h('div', { class: 'wwbs-selbar' });
  var copyEl = h('p', { class: 'wwbs-copyright' });
  var reader = h('section', { class: 'wwbs-reader', 'aria-label': 'Bible' }, [
    h('div', { class: 'wwbs-bar' }, [
      h('button', { type: 'button', class: 'wwbs-nav', 'aria-label': 'Previous chapter', text: '‹', onclick: function () { step(-1); } }),
      bookSel, chapSel, verSel,
      h('button', { type: 'button', class: 'wwbs-nav', 'aria-label': 'Next chapter', text: '›', onclick: function () { step(1); } }),
      goForm
    ]),
    noteEl, selBar, textEl, copyEl
  ]);
  // Wide: the Bible on the left, and Commentaries / Study / AI search / My studies as tabs on the right.
  // Narrow (a phone, a pop-up, a slim column): one thing at a time, with the Bible as the first tab, and the tabs
  // across the very top so every option is in view without scrolling. "Narrow" goes by the room the plugin has been
  // given on the page, not the width of the screen.
  var tabBar = h('div', { class: 'wwbs-tabs', role: 'tablist' });
  var panel = h('div', { class: 'wwbs-panel' });
  var side = h('section', { class: 'wwbs-side' }, [tabBar, panel]);
  var cols = h('div', { class: 'wwbs-cols' }, [reader, side]);
  root.appendChild(cols);
  verSel.value = S.v;

  function tabList() {
    var t = [['commentary', 'Commentaries'], ['study', 'Study'], ['ask', 'AI search'], ['mine', 'My studies']];
    return S.narrow ? [['bible', 'Bible']].concat(t) : t;
  }
  function show(tab) { S.tab = tab; drawTabs(); drawPanel(); if (S.narrow && root.scrollIntoView) root.scrollIntoView({ block: 'start' }); }
  function drawTabs() {
    clear(tabBar);
    tabList().forEach(function (t) {
      tabBar.appendChild(h('button', { type: 'button', role: 'tab', 'aria-selected': S.tab === t[0] ? 'true' : 'false', class: S.tab === t[0] ? 'on' : '', text: t[1], onclick: function () { show(t[0]); } }));
    });
    root.classList.toggle('wwbs-on-bible', S.tab === 'bible');
  }
  function layout() {
    var narrow = root.clientWidth > 0 && root.clientWidth < 860;
    if (narrow === S.narrow) return;
    S.narrow = narrow;
    root.classList.toggle('wwbs-narrow', narrow);
    if (narrow) { root.insertBefore(tabBar, cols); if (!S.writing && !S.study && !S.answer) S.tab = 'bible'; }
    else { side.insertBefore(tabBar, panel); if (S.tab === 'bible') S.tab = 'commentary'; }
    if (!S.ready) return;
    drawTabs(); drawSel();
    if (!S.writing) drawPanel();
  }
  /** The colour behind the plugin (the first ancestor that has one), so bars that stay in view aren't see-through. */
  function backdrop() {
    for (var el = root; el && el.nodeType === 1; el = el.parentNode) {
      var c = getComputedStyle(el).backgroundColor;
      if (c && c !== 'transparent' && !/rgba\(\s*\d+\s*,\s*\d+\s*,\s*\d+\s*,\s*0\s*\)/.test(c)) { root.style.setProperty('--wwbs-bg', c); return; }
    }
  }

  // ---------- the reader ----------
  function step(d) {
    var b = S.b, c = S.c + d;
    if (c < 1) { if (b === 0) return; b--; c = C.books[b].chapters; }
    else if (c > C.books[b].chapters) { if (b === C.books.length - 1) return; b++; c = 1; }
    go(b, c);
  }
  /** Open a stored reference. One that runs into a later chapter opens to the end of its first, with a button to go on. */
  function goRef(r, last) {
    note('');
    var on = r[3] > r[1];
    last = last || (C.books[r[0]].verses || [])[r[1] - 1] || r[2];
    go(r[0], r[1], r[2] ? [r[2], on ? Math.max(r[2], last) : r[4]] : null, on ? { c: r[1] + 1, to: r[3], v: r[4] } : null);
  }
  function go(b, c, sel, more) {
    S.b = b; S.c = c; S.sel = sel || null; S.more = more || null;
    loadChapter(); saveState();
  }
  var fumsSession = Math.random().toString(16).slice(2, 18);
  function fums(token) {   // API.Bible's fair-use report for a passage shown, as their terms ask
    if (!token) return;
    var d = remember('device'); if (!d) { d = Math.random().toString(16).slice(2, 18); remember('device', d); }
    new Image().src = 'https://fums.api.bible/f3?' + qs({ t: token, dId: d, sId: fumsSession });
  }
  var chapterSeq = 0;
  function loadChapter() {
    var seq = ++chapterSeq;
    bookSel.value = S.b;
    clear(chapSel);
    for (var i = 1; i <= C.books[S.b].chapters; i++) chapSel.appendChild(h('option', { value: i, text: String(i) }));
    chapSel.value = S.c;
    textEl.setAttribute('aria-busy', 'true');
    api('/chapter?' + qs({ v: S.v, b: S.b, c: S.c })).then(function (ch) {
      if (seq !== chapterSeq) return;
      drawChapter(ch);
      fums(ch.fums);
    }).catch(function (e) {
      if (seq !== chapterSeq) return;
      clear(textEl).appendChild(h('p', { class: 'wwbs-empty', text: e.message }));
      if (S.v !== 'web') { S.v = 'web'; verSel.value = 'web'; }
    }).then(function () { textEl.removeAttribute('aria-busy'); });
    drawSel();
    if (S.tab === 'commentary') drawPanel(); else if (S.tab === 'study' && !S.writing && !S.study) drawPanel();
  }
  function drawChapter(ch) {
    clear(textEl);
    textEl.appendChild(h('h2', { class: 'wwbs-chapter', text: ch.label }));
    (ch.blocks || []).forEach(function (b) {
      if (b[0] === 'h') { textEl.appendChild(h('h3', { class: 'wwbs-heading', text: b[1] })); return; }
      var p = h('p', { class: b[0] === 'q' ? 'wwbs-poetry' : '' });
      b[1].forEach(function (vt, i) {
        var span = h('span', { class: 'wwbs-v', 'data-v': vt[0] }, [vt[0] ? h('sup', { text: String(vt[0]) }) : null, vt[1]]);
        p.appendChild(span);
        p.appendChild(b[0] === 'q' && i < b[1].length - 1 ? h('br') : document.createTextNode(' '));
      });
      textEl.appendChild(p);
    });
    if (!(ch.blocks || []).length) textEl.appendChild(h('p', { class: 'wwbs-empty', text: 'This chapter isn’t in this version.' }));
    copyEl.textContent = ch.copyright || '';
    paintSel();
    var first = S.sel && textEl.querySelector('.wwbs-v.sel');
    if (first && first.scrollIntoView) first.scrollIntoView({ block: 'center' });
  }
  textEl.addEventListener('click', function (e) {
    var el = e.target.closest ? e.target.closest('.wwbs-v') : null;
    var v = el ? +el.getAttribute('data-v') : 0;
    if (!v) return;
    S.more = null;
    if (!S.sel || S.sel[0] !== S.sel[1]) S.sel = [v, v];            // start a new choice
    else if (v === S.sel[0]) S.sel = null;                           // tap the same verse again: clear
    else S.sel = [Math.min(v, S.sel[0]), Math.max(v, S.sel[0])];     // second tap: the range between
    paintSel(); drawSel(); saveState();
    if (S.tab === 'commentary' || (S.tab === 'study' && !S.writing && !S.study)) drawPanel();
  });
  function paintSel() {
    Array.prototype.forEach.call(textEl.querySelectorAll('.wwbs-v'), function (el) {
      var v = +el.getAttribute('data-v');
      el.classList.toggle('sel', !!S.sel && v >= S.sel[0] && v <= S.sel[1]);
    });
  }
  function drawSel() {
    clear(selBar);
    if (S.sel) {
      selBar.appendChild(h('strong', { text: label() }));
      selBar.appendChild(h('button', { type: 'button', class: 'wwbs-link', text: 'Whole chapter', onclick: function () { S.sel = null; paintSel(); drawSel(); drawPanel(); } }));
    } else {
      selBar.appendChild(h('span', { class: 'wwbs-hint', text: 'Tap a verse, then another, to choose a passage.' }));
    }
    if (S.more) {   // the passage goes on into the next chapter
      var m = S.more, end = m.c === m.to ? m.v : 0, n = (C.books[S.b].verses || [])[m.c - 1] || end || 1;
      selBar.appendChild(h('button', { type: 'button', class: 'wwbs-link', text: 'The passage goes on: ' + C.books[S.b].name.replace(/^Psalms$/, 'Psalm') + ' ' + m.c + (end ? ':1–' + end : ''), onclick: function () { go(S.b, m.c, [1, end || n], m.c < m.to ? { c: m.c + 1, to: m.to, v: m.v } : null); } }));
    }
    // What can be done with the passage, right where it is chosen.
    selBar.appendChild(h('span', { class: 'wwbs-do' }, [
      h('button', { type: 'button', class: 'wwbs-primary', text: S.sel ? 'Study these verses' : 'Study this chapter', onclick: function () { if (!S.writing) S.study = null; show('study'); } }),
      h('button', { type: 'button', text: 'Commentaries', onclick: function () { show('commentary'); } })
    ]));
  }

  // ---------- the panel ----------
  function drawPanel() {
    clear(panel);
    saveState();
    if (S.tab === 'bible') return;
    if (S.writing && S.tab === S.writingTab && liveBox) { panel.appendChild(liveBox); return; }
    if (S.tab === 'commentary') commentaryTab();
    else if (S.tab === 'study') studyTab();
    else if (S.tab === 'ask') askTab();
    else mineTab();
  }
  function setupNote() {
    return h('p', { class: 'wwbs-empty' }, ['The library of commentaries hasn’t been installed on this site yet. ', C.admin ? h('a', { href: C.admin, text: 'Install it in the WellWrite panel of the dashboard.' }) : 'Please ask the site’s administrator.']);
  }

  // A commentary passage in a list: opens to its full text, with its credit.
  function passageItem(it) {
    var body = h('div', { class: 'wwbs-full' });
    var d = h('details', { class: 'wwbs-item' }, [
      h('summary', null, [h('span', { class: 'wwbs-item-title', text: (it.section || it.work) + (it.parts > 1 ? ', extract ' + it.part + ' of ' + it.parts : '') }), h('span', { class: 'wwbs-snippet', text: it.snippet })]),
      body
    ]);
    d.addEventListener('toggle', function () {
      if (!d.open || body.firstChild) return;
      body.textContent = 'Opening…';
      api('/passage?' + qs({ id: it.id })).then(function (p) {
        clear(body);
        p.text.split(/\n{2,}/).forEach(function (t) { if (t.trim()) body.appendChild(para(t)); });
        body.appendChild(credit(p));
      }).catch(function (e) { body.textContent = e.message; });
    });
    return d;
  }
  /** A paragraph of a commentary: its words as printed, with the bold some works mark their headwords in. */
  function para(t) { var p = h('p'); p.innerHTML = esc(t.trim()).replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>'); return p; }
  function credit(p) {
    return h('div', null, [p.scanned ? h('p', { class: 'wwbs-caveat', text: 'This was scanned from a printed book, so a few words or verse numbers may be misread. Open the Source to check the page before you quote it.' }) : null, p.caveat ? h('p', { class: 'wwbs-caveat' }, [h('strong', { text: 'A note on this source: ' }), p.caveat]) : null, creditLine(p)]);
  }
  function creditLine(p) {
    return h('p', { class: 'wwbs-credit' }, [p.credit || (p.author + ', ' + p.work + (p.year ? ' (' + p.year + ')' : '')), p.url ? ' ' : null, p.url ? h('a', { href: p.url, target: '_blank', rel: 'noopener', text: 'Source' }) : null]);
  }
  function grouped(items) {   // by work, in the order the works first appear
    var order = [], by = {};
    items.forEach(function (it) { var k = it.author + '|' + it.work; if (!by[k]) { by[k] = []; order.push(k); } by[k].push(it); });
    return order.map(function (k) {
      var first = by[k][0], seen = {};
      // Several extracts of one long section carry the same heading: number them, so they don't look like repeats.
      by[k].forEach(function (it) { var t = it.section || it.work; seen[t] = (seen[t] || 0) + 1; it.part = seen[t]; });
      by[k].forEach(function (it) { it.parts = seen[it.section || it.work]; });
      return h('div', { class: 'wwbs-work' }, [h('h4', null, [first.author === 'Tyndale House Publishers' ? first.work : first.author + ', ', first.author === 'Tyndale House Publishers' ? null : h('em', { text: first.work }), first.year ? ' (' + first.year + ')' : '']), h('div', null, by[k].map(passageItem))]);
    });
  }
  var commentSeq = 0;
  function commentaryTab() {
    if (!C.hasPacks) { panel.appendChild(setupNote()); return; }
    var seq = ++commentSeq, list = h('div', { class: 'wwbs-list', 'aria-live': 'polite' });
    var box = h('input', { type: 'search', placeholder: 'Search the commentaries…', 'aria-label': 'Search the commentaries' });
    panel.appendChild(h('form', { class: 'wwbs-search', onsubmit: function (e) {
      e.preventDefault();
      if (box.value.trim().length < 3) { onVerses(); return; }
      seq = ++commentSeq; clear(list).appendChild(h('p', { class: 'wwbs-empty', text: 'Searching…' }));
      api('/search?' + qs({ q: box.value })).then(function (r) {
        if (seq !== commentSeq) return;
        clear(list).appendChild(h('h3', { text: 'In the library: “' + box.value.trim() + '”' }));
        if (!r.items.length) list.appendChild(h('p', { class: 'wwbs-empty', text: 'Nothing found. Try other words.' }));
        grouped(r.items).forEach(function (g) { list.appendChild(g); });
        list.appendChild(h('button', { type: 'button', class: 'wwbs-link', text: 'Back to ' + label(), onclick: function () { box.value = ''; onVerses(); } }));
      }).catch(function (e2) { clear(list).appendChild(h('p', { class: 'wwbs-empty', text: e2.message })); });
    } }, [box, h('button', { type: 'submit', text: 'Search' })]));
    panel.appendChild(list);
    function onVerses() {
      seq = ++commentSeq; clear(list).appendChild(h('p', { class: 'wwbs-empty', text: 'Looking in the library…' }));
      var r = ref();
      api('/commentary?' + qs({ b: r[0], c: r[1], v1: r[2], v2: r[4], seen: 1 })).then(function (res) {
        if (seq !== commentSeq) return;
        clear(list).appendChild(h('h3', { text: 'On ' + res.label }));
        if (!res.items.length) list.appendChild(h('p', { class: 'wwbs-empty', text: S.sel ? 'No commentary in the library is tagged to these verses. Try the whole chapter, or search.' : 'No commentary in the library is tagged to this chapter. Try searching.' }));
        var near = res.items.filter(function (it) { return !it.wide; }), wide = res.items.filter(function (it) { return it.wide; });
        if (!near.length && wide.length) list.appendChild(h('p', { class: 'wwbs-empty', text: 'Nothing in the library is only about ' + (S.sel ? 'these verses' : 'this chapter') + '.' }));
        grouped(near).forEach(function (g) { list.appendChild(g); });
        if (wide.length) {
          list.appendChild(h('h3', { class: 'wwbs-wide', text: S.sel ? 'On the wider chapter or book' : 'On more than this chapter' }));
          list.appendChild(h('p', { class: 'wwbs-about', text: S.sel ? 'Useful for the setting. These may be mostly about other verses.' : 'Useful for the setting.' }));
          grouped(wide).forEach(function (g) { list.appendChild(g); });
        }
      }).catch(function (e) { if (seq === commentSeq) clear(list).appendChild(h('p', { class: 'wwbs-empty', text: e.message })); });
    }
    onVerses();
  }

  // ---------- studies ----------
  function leftText() {
    if (!S.left || S.left.studies == null) return '';
    return S.left.studies + (S.left.studies === 1 ? ' study' : ' studies') + ' left today';
  }
  // ---------- AI search: a question or topic, answered from the library ----------
  function askTab() {
    if (S.answer) { showStudy(S.answer); return; }
    if (!C.hasPacks) { panel.appendChild(setupNote()); return; }
    if (!C.ai) { panel.appendChild(h('p', { class: 'wwbs-empty' }, ['AI isn’t set up on this site yet. ', C.admin ? h('a', { href: C.admin, text: 'Connect OpenRouter in the WellWrite panel of the dashboard.' }) : 'The Bible and the commentaries are here to read meanwhile.'])); return; }
    var none = S.left && S.left.studies === 0;
    var q = h('textarea', { id: 'wwbs-askq', rows: '3', maxlength: '600', placeholder: 'e.g. What does it mean to abide in Christ?  ·  forgiveness  ·  Why did Jesus teach in parables?' });
    var hintEl = h('span', { class: 'wwbs-hint', role: 'status', text: S.writing ? 'Something is still being written. You can search when it has finished.' : none ? 'You’ve used today’s studies and searches. You can ask more tomorrow.' : leftText() });
    panel.appendChild(h('form', { class: 'wwbs-start', onsubmit: function (e) {
      e.preventDefault();
      if (q.value.trim().length < 3) { hintEl.textContent = 'Type a question or a topic first.'; q.focus(); return; }
      run('ask', q.value.trim(), '/answer', { question: q.value.trim() });
    } }, [
      h('h3', { text: 'AI search' }),
      h('p', { class: 'wwbs-about', text: 'Ask a question or name a topic. The AI finds what the commentaries in this library say about it and answers from those alone, with its sources listed so you can check them. If the library has nothing on it, you’ll be told so.' }),
      h('p', { class: 'wwbs-about', text: 'The library is made up of Bible commentaries, a Bible dictionary and devotional classics. For church history, people’s lives or today’s issues, use other good sources.' }),
      h('label', { for: 'wwbs-askq', text: 'Your question or topic' }), q,
      h('div', { class: 'wwbs-actions' }, [h('button', { type: 'submit', class: 'wwbs-primary', disabled: none || S.writing, text: 'Search with AI' }), hintEl]),
      h('p', { class: 'wwbs-about', text: 'To study a particular passage instead, choose its verses in the Bible and press Study. To look through the commentaries yourself, use the search box under Commentaries.' })
    ]));
  }
  function studyTab() {
    if (S.study) { showStudy(S.study); return; }
    if (!C.hasPacks) { panel.appendChild(setupNote()); return; }
    if (!C.ai) { panel.appendChild(h('p', { class: 'wwbs-empty' }, ['AI studies aren’t set up on this site yet. ', C.admin ? h('a', { href: C.admin, text: 'Connect OpenRouter in the WellWrite panel of the dashboard.' }) : 'The Bible and the commentaries are here to read meanwhile.'])); return; }
    var modeSel = h('select', { id: 'wwbs-mode', onchange: function () { S.mode = modeSel.value; remember('mode', S.mode); about.textContent = modeOf(S.mode).about; } }, C.modes.map(function (m) { return h('option', { value: m.id, text: m.label }); }));
    var lenSel = h('select', { id: 'wwbs-len', onchange: function () { S.length = lenSel.value; remember('length', S.length); } }, C.lengths.map(function (l) { return h('option', { value: l.id, text: l.label + ' (about ' + l.words + ' words)' }); }));
    modeSel.value = S.mode; lenSel.value = S.length;
    var about = h('p', { class: 'wwbs-about', text: modeOf(S.mode).about });
    var none = S.left && S.left.studies === 0;
    panel.appendChild(h('div', { class: 'wwbs-start' }, [
      h('h3', { text: 'Study ' + label() }),
      h('p', { class: 'wwbs-about', text: 'A study is written by AI from what the commentaries in this library say on the passage, and nothing else. Its sources are listed with it so you can check them.' }),
      h('label', { for: 'wwbs-mode', text: 'Kind of study' }), modeSel, about,
      h('label', { for: 'wwbs-len', text: 'Length' }), lenSel,
      h('div', { class: 'wwbs-actions' }, [
        h('button', { type: 'button', class: 'wwbs-primary', disabled: none || S.writing, text: 'Write the study', onclick: function () { run('study', label(), '/study', { ref: ref(), mode: S.mode, length: S.length }); } }),
        h('span', { class: 'wwbs-hint', text: S.writing ? 'Something is still being written. You can start another when it has finished.' : none ? 'You’ve written today’s studies. You can write more tomorrow.' : leftText() })
      ])
    ]));
  }
  function modeOf(id) { return C.modes.filter(function (m) { return m.id === id; })[0] || C.modes[0]; }

  /** A streamed request: calls on.phase/delta/start as they arrive, resolves with the 'done' data. */
  function stream(path, body, on) {
    return fetch(url(path), { method: 'POST', credentials: 'same-origin', headers: headers(true), body: JSON.stringify(body) }).then(function (res) {
      var type = res.headers.get('content-type') || '';
      if (type.indexOf('text/event-stream') < 0) {
        return res.json().catch(function () { return null; }).then(function (j) { throw new Error((j && j.message) || 'Something went wrong. Please try again.'); });
      }
      var done = null, failed = null, buf = '', dec = new TextDecoder();
      function handle(block) {
        var ev = 'message', data = '';
        block.split('\n').forEach(function (l) { if (l.indexOf('event:') === 0) ev = l.slice(6).trim(); else if (l.indexOf('data:') === 0) data += l.slice(5).trim(); });
        if (!data) return;
        var j; try { j = JSON.parse(data); } catch (e) { return; }
        if (ev === 'done') done = j; else if (ev === 'error') failed = new Error(j.message); else if (on[ev]) on[ev](j);
      }
      function finish() {
        if (failed) throw failed;
        if (done) return done;
        var e = new Error('The connection dropped before it finished.'); e.dropped = true; throw e;
      }
      if (!res.body || !res.body.getReader) return res.text().then(function (t) { t.split('\n\n').forEach(handle); return finish(); });
      var reader = res.body.getReader();
      function pump() {
        return reader.read().then(function (r) {
          if (r.done) { if (buf.trim()) handle(buf); return finish(); }
          buf += dec.decode(r.value, { stream: true });
          var i; while ((i = buf.indexOf('\n\n')) >= 0) { handle(buf.slice(0, i)); buf = buf.slice(i + 2); }
          return pump();
        }, function () { return finish(); });
      }
      return pump();
    });
  }
  // ---------- while the AI works: what it is doing, what it is reading, how long it has been ----------
  var liveBox = null;
  function clock(sec) { return Math.floor(sec / 60) + ':' + ('0' + (sec % 60)).slice(-2); }

  /**
   * Write a study or answer an AI search, showing each step as it happens. kind: 'study' | 'ask'.
   * resume: { id, began } when picking up one that was started before the page was left (then nothing new is asked
   * for: the site is already writing it, and the page follows along).
   */
  function run(kind, title, path, body, resume) {
    if (S.writing) return;
    S.writing = true; S.writingTab = kind;
    var began = resume && resume.began ? resume.began * 1000 : Date.now();
    var steps = h('ol', { class: 'wwbs-live-steps', 'aria-live': 'polite' });
    var timer = h('p', { class: 'wwbs-timer' });
    var reading = h('details', { class: 'wwbs-reading', hidden: true });
    var live = h('div', { class: 'wwbs-study wwbs-live' });
    liveBox = h('div', { class: 'wwbs-working' }, [
      h('h3', { text: kind === 'ask' ? 'AI search' : 'Study: ' + title }),
      kind === 'ask' ? h('p', { class: 'wwbs-q', text: title }) : null,
      steps, timer, reading, live
    ]);
    var shown = 0, text = '', id = resume ? resume.id : 0, paintTimer = null, over = false;
    function addStep(t) {
      if (steps.lastChild) steps.lastChild.className = 'done';
      steps.appendChild(h('li', { class: 'now', text: t }));
    }
    // "shown" counts the steps the site has reported, so that following along adds only the ones not yet on screen.
    function setSteps(list) { for (var i = shown; i < (list || []).length; i++) { addStep(list[i]); shown++; } }
    function setSources(list) {
      if (!list || !list.length || reading.firstChild) return;
      reading.hidden = false;
      reading.appendChild(h('summary', { text: 'What it is reading (' + list.length + ' extract' + (list.length === 1 ? '' : 's') + ' from the library)' }));
      reading.appendChild(h('ul', null, list.map(function (x) {
        return h('li', null, [h('strong', { text: x.author === 'Tyndale House Publishers' ? x.work : x.author + ', ' + x.work }), x.section ? ': ' + x.section : '']);
      })));
    }
    function setText(t) { if (t && t.length > text.length) { text = t; live.innerHTML = markdown(text); } }
    function tick() {
      if (over) return;
      var sec = Math.max(0, Math.round((Date.now() - began) / 1000));
      timer.textContent = 'Working for ' + clock(sec) + '. ' + (kind === 'ask' ? 'An answer usually takes about a minute.' : 'A study usually takes one to three minutes.') + ' You can leave this page: it carries on, and will be here when you come back.';
      setTimeout(tick, 1000);
    }
    /** Follow along by asking the site how it is going (after a dropped connection, or on coming back to the page). */
    function follow(tries) {
      return new Promise(function (resolve) { setTimeout(resolve, tries ? 3000 : 200); }).then(function () { return api('/study/' + id); }).then(function (st) {
        if (st.status === 'done') return { study: st };
        if (st.status === 'error') throw new Error(st.error || 'It didn’t finish. Please try again.');
        if (st.progress) { setSteps(st.progress.phases); setSources(st.progress.sources); }
        setText(st.md);
        if (tries > 200) throw new Error('This is taking too long. Look in My studies in a few minutes.');
        return follow((tries || 0) + 1);
      });
    }
    if (resume) liveBox.insertBefore(h('p', { class: 'wwbs-about', text: 'This was started before you left the page. It carried on, and is shown here as it goes.' }), steps);
    tick();
    S.tab = kind; drawTabs(); drawPanel();
    var going = resume ? follow(0) : stream(path, body, {
      start: function (j) { id = j.id; },
      phase: function (t) { addStep(t); shown++; },
      sources: setSources,
      delta: function (piece) { text += piece; if (!paintTimer) paintTimer = setTimeout(function () { paintTimer = null; live.innerHTML = markdown(text); }, 250); }
    }).catch(function (e) {
      if (e.dropped && id) { addStep('The connection dropped; still working, and following along'); return follow(0); }
      throw e;
    });
    going.then(function (r) {
      over = true; S.writing = false; liveBox = null;
      if (kind === 'ask') S.answer = r.study; else S.study = r.study;
      if (r.left) S.left = r.left;
      if (S.tab === kind) drawPanel(); else note((kind === 'ask' ? 'Your AI search is ready: open the AI search tab.' : 'Your study is ready: open the Study tab.'));
      if (!r.left) api('/studies').then(function (x) { S.left = x.left; }).catch(function () {});
      saveState();
    }).catch(function (e) {
      over = true; S.writing = false; liveBox = null;
      if (S.tab !== kind) { note(e.message); return; }
      clear(panel);
      panel.appendChild(h('p', { class: 'wwbs-error', role: 'alert', text: e.message }));
      panel.appendChild(h('button', { type: 'button', class: 'wwbs-link', text: 'Back', onclick: drawPanel }));
    });
  }

  // ---------- where the student was: kept with their account, so the page opens there next time ----------
  var stateTimer = null, lastState = '';
  function saveState() {
    if (!S.ready) return;
    var st = { ref: ref(), v: S.v, tab: S.tab, study: S.study ? S.study.id : 0, answer: S.answer ? S.answer.id : 0 }, now = JSON.stringify(st);
    if (now === lastState) return;
    lastState = now;
    clearTimeout(stateTimer);
    stateTimer = setTimeout(function () { api('/state', { method: 'POST', body: st }).catch(function () {}); }, 1500);
  }

  var FLAG = { quote: 'Quotation marks were removed from wording that couldn’t be found in the sources: ', word: 'Not found in the sources: ', label: '', cut: '', uncited: '', questions: '' };
  function flagList(flags) {
    flags = (flags || []).filter(function (f) { return f.kind !== 'questions'; });
    if (!flags.length) return null;
    return h('div', { class: 'wwbs-flags' }, [h('strong', { text: 'Checked against the sources. Take care with:' }), h('ul', null, flags.map(function (f) { return h('li', { text: (FLAG[f.kind] || '') + (f.kind === 'quote' ? '“' + f.text + '”' : f.text) }); }))]);
  }
  /** The sources of a study or an answer: each opens to the exact extract the AI was given. */
  function sourceList(sources, open) {
    var wrap = h('details', { class: 'wwbs-sources', open: !!open }, [h('summary', { text: 'Sources (' + sources.length + ')' })]);
    sources.forEach(function (s, i) {
      var d = h('details', { class: 'wwbs-item', id: null, 'data-n': i + 1 }, [
        h('summary', null, [h('span', { class: 'wwbs-tag', text: 'S' + (i + 1) }), ' ', s.author === 'Tyndale House Publishers' ? s.work : s.author + ', ' + s.work, s.year ? ' (' + s.year + ')' : '', s.section ? ': ' + s.section : '']),
        h('div', { class: 'wwbs-full' }, s.text.split(/\n{2,}/).filter(function (t) { return t.trim(); }).map(para).concat([credit(s)]))
      ]);
      wrap.appendChild(d);
    });
    if (!sources.length) wrap.appendChild(h('p', { class: 'wwbs-empty', text: 'No commentary in the library covers this passage, so this keeps to the Bible text alone.' }));
    return wrap;
  }
  /** Rendered AI text whose [S2] labels open source 2 in the list beside it. */
  function cited(md, list) {
    var el = h('div', { class: 'wwbs-study' });
    el.innerHTML = markdown(md);
    el.addEventListener('click', function (e) {
      var n = e.target && e.target.getAttribute && e.target.getAttribute('data-s');
      var item = n && list.querySelector('.wwbs-item[data-n="' + n + '"]');
      if (!item) return;
      list.open = true; item.open = true;
      if (item.scrollIntoView) item.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      item.classList.add('flash'); setTimeout(function () { item.classList.remove('flash'); }, 1600);
    });
    return el;
  }
  function showStudy(s) {
    var search = s.mode === 'search';
    clear(panel);
    var list = sourceList(s.sources || []);
    var works = {}; (s.sources || []).forEach(function (x) { works[x.author === 'Tyndale House Publishers' ? x.work : x.author] = 1; });
    var names = Object.keys(works);
    panel.appendChild(h('div', { class: 'wwbs-studyhead' }, [
      h('button', { type: 'button', class: 'wwbs-link', text: search ? '‹ New search' : '‹ New study', onclick: function () { if (search) S.answer = null; else S.study = null; drawPanel(); } }),
      h('button', { type: 'button', class: 'wwbs-link', text: 'Print or save as PDF', onclick: function () { document.body.classList.add('wwbs-printing'); window.print(); setTimeout(function () { document.body.classList.remove('wwbs-printing'); }, 500); } })
    ]));
    var art = h('article', { class: 'wwbs-article' });
    art.appendChild(h('p', { class: 'wwbs-meta', text: (search ? '' : s.label + ' · ') + s.modeLabel + ' · ' + when(s.at) }));
    if (search) art.appendChild(h('p', { class: 'wwbs-q', text: s.label }));
    if (search && (s.looked || []).length) {
      art.appendChild(h('p', { class: 'wwbs-looked' }, [h('span', { text: 'Looked in the commentaries on: ' })].concat(s.looked.map(function (l) {
        return h('button', { type: 'button', title: 'Open ' + l.label + ' in the Bible', text: l.label, onclick: function () { goRef(l.ref); if (S.narrow) show('bible'); } });
      }))));
    }
    art.appendChild(h('p', { class: 'wwbs-ai' }, [h('strong', { text: 'Written by AI' }), names.length ? ' from ' + (s.sources.length) + ' extracts of ' + names.join(', ') + ', and from nothing else. Tap a label like ' : ' from the Bible text alone. ', names.length ? h('span', { class: 'wwbs-tag', text: 'S1' }) : null, names.length ? ' to read the extract a statement rests on. AI can still misread a source, so check anything you rely on.' : 'AI can still be wrong, so weigh it against the passage.']));
    var fl = flagList(s.flags); if (fl) art.appendChild(fl);
    if (!search) art.appendChild(h('blockquote', { class: 'wwbs-passage' }, s.passageText.split('\n').map(function (l) { return h('p', { text: l }); }).concat([h('cite', { text: s.label + ' (World English Bible)' })])));
    art.appendChild(cited(s.md, list));
    art.appendChild(list);
    if (s.barclay) art.appendChild(h('p', { class: 'wwbs-credit' }, ['Compare with William Barclay’s Daily Study Bible on ', h('a', { href: s.barclay.url, target: '_blank', rel: 'noopener', text: s.barclay.label + ' at StudyLight' }), ' (opens their site; not used in this study).']));
    panel.appendChild(art);

    // the conversation
    var thread = h('div', { class: 'wwbs-thread' });
    function addTurn(t) {
      if (t.role === 'user') { thread.appendChild(h('p', { class: 'wwbs-q', text: t.content })); return; }
      var l = sourceList(t.sources || []);
      var box = h('div', { class: 'wwbs-a' }, [cited(t.content, l)]);
      var f = flagList(t.flags); if (f) box.appendChild(f);
      box.appendChild(l);
      thread.appendChild(box);
    }
    (s.thread || []).forEach(addTurn);
    var q = h('textarea', { rows: '2', maxlength: '1500', placeholder: search ? 'Ask a follow-up question…' : 'Ask a question about this passage…', 'aria-label': search ? 'Ask a follow-up question' : 'Ask a question about this passage' });
    var askBtn = h('button', { type: 'submit', class: 'wwbs-primary', text: 'Ask' });
    var askNote = h('span', { class: 'wwbs-hint', role: 'status' });
    var form = h('form', { class: 'wwbs-ask', onsubmit: function (e) {
      e.preventDefault();
      var question = q.value.trim();
      if (!question || askBtn.disabled) return;
      askBtn.disabled = true;
      addTurn({ role: 'user', content: question });
      var live = h('div', { class: 'wwbs-a wwbs-live' }); thread.appendChild(live);
      var text = '';
      stream('/study/' + s.id + '/ask', { question: question }, {
        phase: function (t) { askNote.textContent = t; },
        delta: function (p) { text += p; live.innerHTML = markdown(text); askNote.textContent = 'Writing…'; }
      }).then(function (r) {
        thread.removeChild(live);
        s.thread = (s.thread || []).concat([{ role: 'user', content: question }, r.answer]);
        addTurn(r.answer); q.value = ''; askNote.textContent = ''; if (r.left) S.left = r.left;
      }).catch(function (e2) {
        thread.removeChild(live); thread.removeChild(thread.lastChild);
        askNote.textContent = e2.dropped ? 'The connection dropped. Reopen this study from My studies in a minute to see the answer.' : e2.message;
      }).then(function () { askBtn.disabled = false; });
    } }, [q, h('div', { class: 'wwbs-actions' }, [askBtn, askNote])]);
    panel.appendChild(h('section', { class: 'wwbs-talk' }, [h('h3', { text: search ? 'Ask a follow-up' : 'Ask about this passage' }), h('p', { class: 'wwbs-about', text: (search ? 'Answers come from the commentaries only.' : 'Answers come from the passage and the commentaries only.') + ' If they don’t cover your question, the answer will say so.' }), thread, form]));
  }

  function mineTab() {
    panel.appendChild(h('p', { class: 'wwbs-empty', text: 'Opening your studies…' }));
    api('/studies').then(function (r) {
      S.left = r.left; clear(panel);
      panel.appendChild(h('h3', { text: 'My studies' }));
      if (!r.items.length) { panel.appendChild(h('p', { class: 'wwbs-empty', text: 'Studies you write are kept here. Other students can’t see them. This site’s administrators can.' })); return; }
      var ul = h('ul', { class: 'wwbs-mine' });
      r.items.forEach(function (it) {
        var li = h('li', null, [
          h('button', { type: 'button', class: 'wwbs-open', onclick: function () {
            api('/study/' + it.id + '?reopen=1').then(function (s) { if (s.mode === 'search') { S.answer = s; show('ask'); } else { S.study = s; show('study'); } }).catch(function (e) { note(e.message); });
          } }, [h('strong', { text: it.title || it.label }), h('span', { text: it.label + ' · ' + it.modeLabel + ' · ' + when(it.at) })]),
          h('button', { type: 'button', class: 'wwbs-link', 'aria-label': 'Remove ' + (it.title || it.label) + ' from my list', text: 'Remove', onclick: function () {
            if (!window.confirm('Remove this study from your list? You won’t be able to open it again. It stays in the record that this site’s administrators can read.')) return;
            api('/study/' + it.id, { method: 'DELETE' }).then(function () { if (S.study && S.study.id === it.id) S.study = null; if (S.answer && S.answer.id === it.id) S.answer = null; ul.removeChild(li); }).catch(function (e) { note(e.message); });
          } })
        ]);
        ul.appendChild(li);
      });
      panel.appendChild(ul);
    }).catch(function (e) { clear(panel).appendChild(h('p', { class: 'wwbs-error', text: e.message })); });
  }

  // Back where this student was last time (unless the page itself names a passage).
  var was = C.state;
  if (was && was.ref && !C.fixed && C.books[was.ref[0]]) {
    S.b = was.ref[0]; S.c = was.ref[1]; S.sel = was.ref[2] ? [was.ref[2], was.ref[1] === was.ref[3] ? was.ref[4] : was.ref[2]] : null; S.more = null;
  }
  if (was && !remember('v') && C.versions.some(function (x) { return x.id === was.v; })) { S.v = was.v; verSel.value = S.v; }
  backdrop();
  layout();
  if (was && was.tab && (was.tab !== 'bible' || S.narrow)) S.tab = was.tab;
  S.ready = true;
  drawTabs();
  loadChapter();
  // loadChapter only draws the tabs that follow the passage; the others need drawing when the page opens on them.
  if (!panel.firstChild) drawPanel();
  root.appendChild(h('details', { class: 'wwbs-guide' }, [h('summary', { text: 'How to use WellWrite' }), h('ol', null, [
    'Choose a Bible version, then open your passage: type it in the “Go to” box, or pick the book and chapter.',
    'Read what comes before and after it.',
    'Tap the first verse you want, then the last. Open Commentaries to see what different writers say.',
    'Compare at least two writers. Check who wrote each one and when, and open its Source link.',
    'Write what you think the passage means, in your own words, before you ask the AI anything.',
    'If you use Study or AI search, treat it as a helper that can be wrong. Open its sources and check what it says. It isn’t your answer to an assessment, so follow your course’s rules on using AI and say when you have used it.',
    'To cite a commentary, give the writer, the title, the year and the passage. For example: F. B. Meyer, Through the Bible Day by Day (1914), on John 10:19–30, read in WellWrite.'
  ].map(function (t) { return h('li', { text: t }); }))]));
  if (C.notice) root.appendChild(h('p', { class: 'wwbs-recorded', text: C.notice }));
  if (was && (was.study || was.answer) && !C.writing) {
    [['study', was.study], ['answer', was.answer]].forEach(function (pair) {
      if (!pair[1]) return;
      api('/study/' + pair[1]).then(function (st) { if (st.status !== 'done') return; S[pair[0]] = st; if (S.tab === (pair[0] === 'answer' ? 'ask' : 'study') && !S.writing) drawPanel(); }).catch(function () {});
    });
  }
  // Something was still being written when the page was left: follow it to the end.
  if (C.writing) {
    api('/study/' + C.writing.id).then(function (st) {
      if (st.status === 'writing') run(st.mode === 'search' ? 'ask' : 'study', st.label, '', null, { id: st.id, began: st.began });
      else if (st.status === 'done') { if (st.mode === 'search') { S.answer = st; show('ask'); } else { S.study = st; show('study'); } }
    }).catch(function () {});
  }
  if (window.ResizeObserver) new ResizeObserver(layout).observe(root); else window.addEventListener('resize', layout);
})();
