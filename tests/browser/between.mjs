/**
 * The go-between: a bad connection on purpose, for one window (docs/testing/TEST_PLAN.md). It stands between the browser
 * and the site, and can make the connection slow, cut it, never give an answer, or lose an answer after the server has
 * saved. For testing only: it listens on this computer, passes everything on to one address on this computer, and
 * writes down what went through.
 */
import http from 'node:http';
import { sleep } from './browser.mjs';

const BYTES_PER_SECOND = 1_500_000 / 8, DELAY_MS = 500, PIECE = 4096;

export class Between {
  static async start(port, to) {
    const b = Object.assign(new Between(), { port, to, base: `http://127.0.0.1:${port}`, log: [], rules: [], isSlow: false, isCut: false, free: 0, sockets: new Set() });
    b.server = http.createServer((req, res) => b.pass(req, res).catch(() => req.socket.destroy()));
    b.server.on('connection', (s) => {
      if (b.isCut) { s.destroy(); return; }
      b.sockets.add(s);
      s.on('error', () => {}).on('close', () => b.sockets.delete(s));
    });
    await new Promise((ok, no) => { b.server.once('error', () => no(new Error(`Port ${port} is taken.`))); b.server.listen(port, '127.0.0.1', ok); });
    return b;
  }

  /** About 1.5 Mbit/s with half a second of delay. */
  slow() { this.isSlow = true; }

  /** No connection at all, also for what is on its way. */
  cut() { this.isCut = true; for (const s of this.sockets) s.destroy(); }

  /** The question never reaches the server and no answer ever comes, like Wi-Fi without internet. */
  never(what = {}) { this.rules.push({ how: 'never', times: Infinity, ...what }); }

  /** The server gets it and saves, but the answer never comes. */
  hold(what = {}) { this.rules.push({ how: 'held', times: Infinity, ...what }); }

  /** The server gets it and saves, then the connection breaks. */
  lose(what = {}) { this.rules.push({ how: 'lost', times: Infinity, ...what }); }

  /** Normal again. What was held stays held: its answer never comes. */
  again() { this.isSlow = this.isCut = false; this.rules = []; }

  /** What the server answered since a moment: `{ method: 'POST', path: /pay$/ }`. */
  seen(what = {}, since = 0) { return this.log.filter((l) => l.at >= since && this.fits(what, l)); }

  fits(what, l) { return (!what.method || what.method === l.method) && (!what.path || what.path.test(l.path)); }

  async pass(req, res) {
    const l = { at: Date.now(), method: req.method, path: req.url, how: 'passed', status: null };
    this.log.push(l);
    const parts = [];
    for await (const d of req) parts.push(d);
    const body = Buffer.concat(parts);
    const rule = this.rules.find((r) => r.times > 0 && this.fits(r, l));
    if (rule) { rule.times--; l.how = rule.how; }
    if (l.how === 'never') return;
    if (this.isSlow) { await sleep(DELAY_MS / 2); await this.turn(body.length); }
    const { status, headers, bytes } = await this.ask(req, body);
    l.status = status;
    if (l.how === 'held') return;
    if (l.how === 'lost' || this.isCut) { req.socket.destroy(); return; }
    if (this.isSlow) await sleep(DELAY_MS / 2);
    res.writeHead(status, headers);
    if (!this.isSlow) { res.end(bytes); return; }
    for (let i = 0; i < bytes.length && !res.destroyed; i += PIECE) {
      await this.turn(Math.min(PIECE, bytes.length - i));
      res.write(bytes.subarray(i, i + PIECE));
    }
    res.end();
  }

  /** Everything shares one connection: waits until these bytes have had their time on it. */
  async turn(bytes) {
    this.free = Math.max(this.free, Date.now()) + (bytes / BYTES_PER_SECOND) * 1000;
    const wait = this.free - Date.now();
    if (wait > 4) await sleep(wait);
  }

  ask(req, body) {
    return new Promise((ok, no) => {
      const u = new URL(this.to);
      http.request({ host: u.hostname, port: u.port, method: req.method, path: req.url, headers: { ...req.headers, connection: 'close' }, agent: false }, (r) => {
        const parts = [];
        r.on('data', (d) => parts.push(d)).on('end', () => ok({
          status: r.statusCode, bytes: Buffer.concat(parts),
          headers: r.rawHeaders.filter((_, i, h) => !/^(connection|keep-alive|transfer-encoding)$/i.test(h[i - (i % 2)])),
        })).on('error', no);
      }).on('error', no).end(body);
    });
  }

  stop() { this.isCut = true; this.server.close(); this.server.closeAllConnections(); }
}
