// A pretend OpenRouter for testing the plugin: checks a key, and "writes" a study that tests every check.
const http = require('http');
const seen = []; let pending = null; let apiCalls = 0; let slow = 0;
http.createServer((req, res) => {
  let body = '';
  req.on('data', d => body += d);
  req.on('end', () => {
    if (req.url === '/_seen') { res.end(JSON.stringify(seen)); return; }
    if (req.url.startsWith('/_slow?')) { slow = +req.url.split('=')[1] || 0; res.end('ok'); return; }   // /_slow?ms=2000: wait before writing, and write slowly
    // A pretend API.Bible (point the site at it with WWBS_APIBIBLE_BASE = http://127.0.0.1:8898/apibible).
    if (req.url.startsWith('/apibible/')) {
      const json = (code, o) => { res.writeHead(code, { 'content-type': 'application/json' }); res.end(JSON.stringify(o)); };
      if (req.headers['api-key'] !== 'test-apibible-key1') return json(401, { error: 'bad key' });
      const bibles = [['aaaa1111', 'New International Version', 'NIV'], ['bbbb2222', 'English Standard Version', 'ESV'], ['cccc3333', 'Berean Standard Bible', 'BSB'], ['dddd4444', 'Obscure Old Version', 'OOV'], ['eeee5555', 'New Living Translation', 'NLT']];
      if (req.url.startsWith('/apibible/bibles?')) return json(200, { data: bibles.map(([id, name, abbr]) => ({ id, nameLocal: name, abbreviationLocal: abbr })) });
      const m = req.url.match(/^\/apibible\/bibles\/(\w+)\/chapters\/(\w+)\.(\d+)\?/);
      const b = m && bibles.find(x => x[0] === m[1]);
      if (!b) return json(404, { error: 'not found' });
      apiCalls++;
      return json(200, { data: { copyright: `${b[1]}. Copyright the pretend publisher. Used by permission.`, content: [{ name: 'para', type: 'tag', attrs: { style: 'p' }, items: [{ text: `This is ${b[2]} ${m[2]} ${m[3]} verse one. `, type: 'text', attrs: { verseId: `${m[2]}.${m[3]}.1` } }, { text: 'And verse two.', type: 'text', attrs: { verseId: `${m[2]}.${m[3]}.2` } }] }] }, meta: { fumsToken: 'fums-token-' + apiCalls } });
    }
    if (req.url === '/_apicalls') { res.end(String(apiCalls)); return; }
    // Signing in: the "Authorize" page sends the browser straight back with a code; the exchange checks the PKCE secret.
    if (req.url.startsWith('/auth?')) {
      const q = new URL(req.url, 'http://x').searchParams; pending = { challenge: q.get('code_challenge'), method: q.get('code_challenge_method') };
      const back = new URL(q.get('callback_url')); back.searchParams.set('code', 'test-code-123'); if (q.get('state')) back.searchParams.set('state', process.env.BAD_STATE ? 'wrong' : q.get('state'));
      seen.push({ auth: Object.fromEntries(q) }); res.writeHead(302, { location: back.toString() }); res.end(); return;
    }
    if (req.url === '/auth/keys') {
      const j = JSON.parse(body || '{}');
      const ok = pending && j.code === 'test-code-123' && j.code_challenge_method === 'S256' && require('crypto').createHash('sha256').update(j.code_verifier || '').digest('base64url') === pending.challenge;
      pending = null; res.writeHead(ok ? 200 : 403, { 'content-type': 'application/json' }); res.end(ok ? '{"key":"sk-or-v1-testkey0000000000"}' : '{"error":{"message":"Invalid code or code_verifier"}}'); return;
    }
    if (req.headers.authorization !== 'Bearer sk-or-v1-testkey0000000000') { res.writeHead(401, { 'content-type': 'application/json' }); res.end('{"error":{"message":"bad key"}}'); return; }
    if (req.url === '/key') { res.writeHead(200, { 'content-type': 'application/json' }); res.end('{"data":{"label":"test key","limit":10,"usage":1.5}}'); return; }
    const j = JSON.parse(body); seen.push(j);
    const user = j.messages.filter(m => m.role === 'user').map(m => m.content).join('\n');
    const last = j.messages[j.messages.length - 1].content;
    const src1 = (user.match(/\[S1\][^\n]*\n(?:Caveat:[^\n]*\n)?"""\n([\s\S]*?)\n"""/) || [])[1] || '';
    const real = src1.split(/\s+/).slice(3, 12).join(' ').replace(/["“”]/g, '');
    let text;
    if (/Reply with exactly this JSON shape/.test(last) && /zzqx/.test(last)) text = '{"passages": [], "words": []}';
    else if (/Reply with exactly this JSON shape/.test(last)) text = 'Here you are:\n{"passages": ["Matthew 11:28-30", "Jeremiah 6:16", "Hezekiah 99:1", "John 3:16; DROP TABLE"], "words": ["yoke", "rest", "burden", "<script>"]}';
    else if (/searching the library of commentaries with this question/.test(last)) text = `# A Search Title\n\nThe library speaks to this [S1]. One source says "${real}" [S1], and another adds more [S2]. A made-up quotation, "nobody ever wrote these particular words down" [S2].\n`;
    else if (/broke the rules for questions/.test(last)) text = '1. What am I carrying today that no one has asked me to carry?\n2. Where in my life does rest feel least possible, and what does that place ask of me?';
    else if (/Sources \(the only material/.test(user) && j.messages.length > 2 && !/Write a /.test(last)) text = `The sources speak to this [S1]. One says "${real}" [S1]. Another view appears elsewhere [S44].`;
    else text = `# A Test Title\n\n## Understanding the passage\n\nThe passage opens plainly [S1]. As one writer has it, "${real}" [S1], and "this sentence was never written by anyone at all" [S2].\n\n## Historical and cultural background\n\n${'This long paragraph of background names no source at all and so should be noticed by the checks. '.repeat(3)}\n\nA cited one [S2, S9].\n\n## Greek and Hebrew words\n\nThe word ζζζζζ is important, as is *xyzzyword* here [S1].\n\n## What the passage teaches\n\n**(i) First.** A lesson [S1].\n\n## Living it today\n\nLive it.\n\n## Questions for reflection\n\n1. Do you trust God more now?\n2. What am I holding on to?\n\n## Closing prayer\n\nMay you rest.\n`;
    if (!j.stream) { res.writeHead(200, { 'content-type': 'application/json' }); res.end(JSON.stringify({ model: 'test/model', choices: [{ message: { content: text }, finish_reason: 'stop' }], usage: { prompt_tokens: 10, completion_tokens: 10, cost: 0.001 } })); return; }
    res.writeHead(200, { 'content-type': 'text/event-stream' });
    res.write(': OPENROUTER PROCESSING\n\n');
    const pieces = text.match(/[\s\S]{1,40}/g); let i = 0;
    const beat = setInterval(() => res.write(': OPENROUTER PROCESSING\n\n'), 1000);
    setTimeout(() => { clearInterval(beat); const t = setInterval(() => {
      if (i < pieces.length) { res.write('data: ' + JSON.stringify({ model: 'test/model', choices: [{ delta: { content: pieces[i++] } }] }) + '\n\n'); return; }
      clearInterval(t);
      res.write('data: ' + JSON.stringify({ choices: [{ delta: {}, finish_reason: 'stop' }], usage: { prompt_tokens: 100, completion_tokens: 200, cost: 0.0123 } }) + '\n\n');
      res.end('data: [DONE]\n\n');
    }, slow ? 120 : 15); }, slow);
  });
}).listen(8898, '127.0.0.1');
