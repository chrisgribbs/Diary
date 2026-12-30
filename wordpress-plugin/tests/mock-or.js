// A pretend OpenRouter for testing the plugin: checks a key, and "writes" a study that tests every check.
const http = require('http');
const seen = [];
http.createServer((req, res) => {
  let body = '';
  req.on('data', d => body += d);
  req.on('end', () => {
    if (req.url === '/_seen') { res.end(JSON.stringify(seen)); return; }
    if (req.headers.authorization !== 'Bearer sk-or-v1-testkey0000000000') { res.writeHead(401, { 'content-type': 'application/json' }); res.end('{"error":{"message":"bad key"}}'); return; }
    if (req.url === '/key') { res.writeHead(200, { 'content-type': 'application/json' }); res.end('{"data":{"label":"test key","limit":10,"usage":1.5}}'); return; }
    const j = JSON.parse(body); seen.push(j);
    const user = j.messages.filter(m => m.role === 'user').map(m => m.content).join('\n');
    const last = j.messages[j.messages.length - 1].content;
    const src1 = (user.match(/\[S1\][^\n]*\n(?:Caveat:[^\n]*\n)?"""\n([\s\S]*?)\n"""/) || [])[1] || '';
    const real = src1.split(/\s+/).slice(3, 12).join(' ').replace(/["“”]/g, '');
    let text;
    if (/broke the rules for questions/.test(last)) text = '1. What am I carrying today that no one has asked me to carry?\n2. Where in my life does rest feel least possible, and what does that place ask of me?';
    else if (/Sources \(the only material/.test(user) && j.messages.length > 2 && !/Write a /.test(last)) text = `The sources speak to this [S1]. One says "${real}" [S1]. Another view appears elsewhere [S44].`;
    else text = `# A Test Title\n\n## Understanding the passage\n\nThe passage opens plainly [S1]. As one writer has it, "${real}" [S1], and "this sentence was never written by anyone at all" [S2].\n\n## Historical and cultural background\n\n${'This long paragraph of background names no source at all and so should be noticed by the checks. '.repeat(3)}\n\nA cited one [S2, S9].\n\n## Greek and Hebrew words\n\nThe word ζζζζζ is important, as is *xyzzyword* here [S1].\n\n## What the passage teaches\n\n**(i) First.** A lesson [S1].\n\n## Living it today\n\nLive it.\n\n## Questions for reflection\n\n1. Do you trust God more now?\n2. What am I holding on to?\n\n## Closing prayer\n\nMay you rest.\n`;
    if (!j.stream) { res.writeHead(200, { 'content-type': 'application/json' }); res.end(JSON.stringify({ model: 'test/model', choices: [{ message: { content: text }, finish_reason: 'stop' }], usage: { prompt_tokens: 10, completion_tokens: 10, cost: 0.001 } })); return; }
    res.writeHead(200, { 'content-type': 'text/event-stream' });
    res.write(': OPENROUTER PROCESSING\n\n');
    const pieces = text.match(/[\s\S]{1,40}/g); let i = 0;
    const t = setInterval(() => {
      if (i < pieces.length) { res.write('data: ' + JSON.stringify({ model: 'test/model', choices: [{ delta: { content: pieces[i++] } }] }) + '\n\n'); return; }
      clearInterval(t);
      res.write('data: ' + JSON.stringify({ choices: [{ delta: {}, finish_reason: 'stop' }], usage: { prompt_tokens: 100, completion_tokens: 200, cost: 0.0123 } }) + '\n\n');
      res.end('data: [DONE]\n\n');
    }, 15);
  });
}).listen(8898, '127.0.0.1');
