/**
 * T'TO in a real browser (docs/testing/TEST_PLAN.md):  node tests/browser/run.mjs [part] [part] ...
 * Without a name it does all of them. Screens: runs (three complete runs), pages (every page at every size), hard
 * (difficult content), keys (only the keyboard) and paper (the order slip). Bad connections and several people at once:
 * slow, cut, stuck, lost, twice, old, asleep, many and offline, see bad.mjs. Security: safe. "open" checks nothing: it fills the café and
 * keeps the site running until Ctrl+C, to look around by hand.
 *
 *   --browser=chrome,edge        which installed browsers, one after the other (both, unless given)
 *   --site=http://127.0.0.1:8123 where to start the site. Refused when it isn't this computer
 *   --pictures=folder            where the pictures go (BROWSER_WORK/pictures, unless given)
 *
 * DB_TEST_NAME, DB_TEST_PORT, DB_TEST_USER and DB_TEST_PASS name a throwaway database, which is emptied many times, and
 * BROWSER_WORK a folder outside the project. tto_local is refused. The exit code is 1 when something is wrong.
 */
import { spawn, spawnSync } from 'node:child_process';
import http from 'node:http';
import { mkdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { dirname, extname, join, normalize, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Between } from './between.mjs';
import { Browser, onlyHere, sleep } from './browser.mjs';
import * as parts from './parts.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const options = Object.fromEntries(process.argv.slice(2).filter((a) => a.startsWith('--')).map((a) => a.slice(2).split('=')));
const wanted = process.argv.slice(2).filter((a) => !a.startsWith('--'));
const names = ['runs', 'pages', 'hard', 'keys', 'paper', 'slow', 'cut', 'stuck', 'lost', 'twice', 'old', 'asleep', 'many', 'offline', 'safe'];
const stop = (why) => { console.error(why); process.exit(1); };

const unknown = wanted.find((w) => !names.includes(w) && w !== 'open');
if (unknown) stop(`There is no part "${unknown}". Choose from: ${names.join(', ')}.`);
const work = process.env.BROWSER_WORK || '';
if (!work || !statSync(work, { throwIfNoEntry: false })?.isDirectory()) stop('BROWSER_WORK must be a folder outside the project.');
let site;
try { site = onlyHere(options.site || 'http://127.0.0.1:8123'); } catch (e) { stop(e.message); }
const now = new Date();
if (now.getHours() === 23) stop('Start again after midnight: the day changes during the checks, and the daily summary with it.');
const past = ['pages', 'hard', 'paper', 'safe']; // their café has orders of up to 50 minutes ago, which must be today
if (now.getHours() === 0 && now.getMinutes() < 51 && (!wanted.length || wanted.some((w) => past.includes(w)))) stop(`Start ${past.join(', ')} again after 0:51: their café needs orders from up to 50 minutes ago, and just after midnight it was closed then.`);

const env = { ...process.env, BROWSER_SITE: site.origin };
/** Asks cafe.php, which refuses the site's own database. */
function cafe(...args) {
  const r = spawnSync('php', [join(here, 'cafe.php'), ...args], { env, encoding: 'utf8', maxBuffer: 1 << 26 });
  if (r.status !== 0) throw new Error(`cafe.php ${args.join(' ')}: ${r.stderr.trim() || r.stdout.trim() || r.error}`);
  return JSON.parse(r.stdout);
}

try { cafe('new'); } catch (e) { stop(e.message); }
/**
 * PHP's own test server answers one request at a time, drops connections when several windows ask at once, and now and then
 * stalls on a style file. So a few of them stand side by side, each request goes to a free one, and files come from here.
 */
const files = join(here, '../../public');
const kinds = { '.css': 'text/css; charset=utf-8', '.js': 'text/javascript; charset=utf-8', '.svg': 'image/svg+xml', '.png': 'image/png', '.jpg': 'image/jpeg', '.webp': 'image/webp', '.avif': 'image/avif', '.woff2': 'font/woff2', '.ico': 'image/x-icon' };
function file(path) {
  const at = normalize(join(files, decodeURIComponent(path.split('?')[0])));
  const kind = kinds[extname(at)];
  return kind && at.startsWith(files + sep) && statSync(at, { throwIfNoEntry: false })?.isFile() ? { kind, bytes: readFileSync(at) } : null;
}
const free = [], queue = [];
const php = [1, 2, 3, 4].map((n) => {
  const port = Number(site.port || 80) + n;
  free.push(port);
  return spawn('php', ['-S', `127.0.0.1:${port}`, '-t', files, join(here, 'router.php')], { env, stdio: 'ignore' });
});
const next = () => { while (free.length && queue.length) queue.shift()(free.shift()); };
const front = http.createServer((req, res) => {
  const f = file(req.url);
  if (f) { res.writeHead(200, { 'Content-Type': f.kind, 'Content-Length': f.bytes.length, 'Cache-Control': 'max-age=600' }); res.end(f.bytes); return; }
  const body = [];
  req.on('data', (d) => body.push(d));
  req.on('end', () => {
    let tries = 0;
    const send = (port) => {
      const done = () => { if (port) free.push(port); port = null; next(); };
      const ask = http.request({ host: '127.0.0.1', port, method: req.method, path: req.url, headers: { ...req.headers, connection: 'close' }, agent: false }, (r) => {
        const parts = [];
        r.on('data', (d) => parts.push(d));
        r.on('end', () => {
          done();
          if (res.headersSent) return;
          const all = Buffer.concat(parts);
          // About 1 in 400 pages comes from PHP's test server without its text. Asked again, unless something may have been saved.
          if (!all.length && ![204, 303, 304].includes(r.statusCode) && (req.method === 'GET' || r.statusCode === 403) && tries++ < 3) { queue.push(send); next(); return; }
          const head = r.rawHeaders.filter((_, i, h) => !/^(connection|host|content-length|transfer-encoding)$/i.test(h[i - (i % 2)]));
          if (r.statusCode !== 304 && r.statusCode !== 204) head.push('Content-Length', String(all.length));
          res.writeHead(r.statusCode, head);
          res.end(all);
        });
      });
      ask.on('error', (e) => {
        done();
        if (res.headersSent) return;
        if (req.method === 'GET' && tries++ < 3) { queue.push(send); next(); return; } // PHP's test server dropped it
        res.writeHead(502);
        res.end(e.message);
      });
      ask.end(Buffer.concat(body));
    };
    queue.push(send);
    next();
  });
});
const close = () => { front.close(); front.closeAllConnections(); php.forEach((p) => p.kill()); };
process.on('exit', () => php.forEach((p) => p.kill()));
for (const s of ['SIGINT', 'SIGTERM']) process.on(s, () => process.exit(1));

let wrong = 0, lastPort = Number(site.port || 80) + 4;
const between = [];
try {
  await new Promise((ok, no) => { front.once('error', () => no(new Error(`${site.origin} is taken.`))); front.listen(Number(site.port || 80), site.hostname.replace(/[[\]]/g, ''), ok); });
  for (let i = 0, ready = 0; ready < 8; i++) {
    if (php.some((p) => p.exitCode !== null)) throw new Error(`The site didn't start. Are the four ports after ${site.port} taken?`);
    ready = (await fetch(site.origin)).ok ? ready + 1 : 0;
    if (i > 100) throw new Error('The site gave no answer.');
    if (!ready) await sleep(100);
  }
  if (wanted.includes('open')) {
    console.log(JSON.stringify(cafe('full'), null, 1));
    console.log(`Open at ${site.origin}`);
    await new Promise(() => {});
  }
  for (const kind of (options.browser || 'chrome,edge').split(',')) {
    const browser = await Browser.start(kind, site.origin, work);
    const pictures = join(options.pictures || join(work, 'pictures'), kind);
    mkdirSync(pictures, { recursive: true });
    const results = { browser: `${kind} ${browser.version}`, started: new Date().toISOString(), checks: [], findings: {}, measured: 0 };
    console.log(results.browser);
    const t = {
      browser, cafe, pictures, results, work, kind,
      /** A go-between of its own, on the next port. */
      async wire() { const b = await Between.start(++lastPort, site.origin); between.push(b); return b; },
      /** The go-betweens of a part that is over. */
      unwire() { between.splice(0).forEach((b) => b.stop()); },
      check(name, ok, detail = '', listed = []) {
        results.checks.push({ name, ok, detail, listed });
        if (!ok) wrong++;
        console.log(`  ${ok ? 'ok     ' : 'WRONG  '} ${name}${ok || !detail ? '' : `\n          ${detail}`}`);
        for (const l of listed) console.log(`          listed for the Owner: ${l}`);
      },
      /** A part broke off: says where, and keeps a picture of every window that is still open. */
      async failed(name, e) {
        t.check(`${name} was finished`, false, e.stack.split('\n').filter((l) => !/node:/.test(l)).slice(0, 5).join('\n          '));
        for (const p of browser.pages.values()) {
          try { await p.picture(join(pictures, `failed-${name}-${p.name}.jpg`.toLowerCase().replace(/[^a-z0-9.]+/g, '-')), { width: 800 }); await p.close(); } catch { /* it is gone */ }
        }
        browser.pages.clear();
      },
    };
    for (const part of names.filter((n) => wanted.length === 0 || wanted.includes(n))) {
      try { await parts[part](t); } catch (e) { await t.failed(part, e); }
      t.unwire();
    }
    results.finished = new Date().toISOString();
    writeFileSync(join(work, `results-${kind}-${wanted.join('-') || 'all'}.json`), JSON.stringify(results, null, 1));
    await browser.stop();
  }
} catch (e) {
  wrong++;
  console.error(e.message);
} finally {
  close();
}
console.log(wrong ? `${wrong} wrong` : 'Nothing wrong');
process.exit(wrong ? 1 : 0);
