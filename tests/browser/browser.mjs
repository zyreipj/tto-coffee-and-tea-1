/**
 * Opens an installed Chrome or Edge and uses it like a person: it finds things by the words on them, scrolls to them,
 * and taps, clicks or types. No packages: it talks to the browser through its own DevTools connection.
 * The browser gets an empty profile that is deleted afterwards, and can reach nothing but this computer.
 */
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const PROGRAMS = {
  chrome: ['C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe'],
  edge: ['C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Microsoft/Edge/Application/msedge.exe'],
};
export const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

/** Only this computer: anything else is refused before a request is made. */
export function onlyHere(address) {
  const u = new URL(address);
  if (u.protocol !== 'http:' || !['127.0.0.1', 'localhost', '[::1]'].includes(u.hostname)) {
    throw new Error(`Refused: ${u.origin} isn't this computer.`);
  }
  return u;
}

/** Runs in the page: the visible things a person could mean. `what` is a CSS selector, or words, or both. */
function findInPage(what) {
  const norm = (s) => (s || '').replace(/\s+/g, ' ').trim();
  const seen = (e) => {
    const r = e.getBoundingClientRect(), c = getComputedStyle(e);
    return r.width > 0 && r.height > 0 && c.visibility !== 'hidden' && c.display !== 'none' && !e.closest('[hidden]');
  };
  const { css = 'a[href],button,summary,label,input[type=submit]', text = null, within = null, nth = 0 } = typeof what === 'string' ? { text: what } : what;
  let roots = [document];
  if (within) {
    const [sel, words] = Array.isArray(within) ? within : [within, null];
    roots = [...document.querySelectorAll(sel)].filter((e) => seen(e) && (!words || norm(e.textContent).includes(words)));
  }
  let all = roots.flatMap((r) => [...r.querySelectorAll(css)]).filter(seen);
  if (text !== null) {
    const name = (e) => norm(e.getAttribute('aria-label') || e.innerText || e.textContent);
    const exact = all.filter((e) => name(e) === text || norm(e.innerText) === text);
    all = exact.length ? exact : all.filter((e) => name(e).includes(text));
  }
  return all.at(nth) || null;
}

export class Page {
  constructor(browser, sid, name, size, base) {
    Object.assign(this, { browser, sid, name, size, base, loads: 0, problems: [], allowed: [], requests: new Map() });
  }

  send(method, params = {}) { return this.browser.send(method, params, this.sid); }

  /** Runs a function in the page. */
  async run(fn, ...args) {
    const r = await this.send('Runtime.evaluate', {
      expression: `(${fn})(...${JSON.stringify(args)})`, awaitPromise: true, returnByValue: true, userGesture: false,
    });
    if (r.exceptionDetails) throw new Error(`${this.name}: ${r.exceptionDetails.exception?.description || r.exceptionDetails.text}`);
    return r.result.value;
  }

  async open(path) {
    const u = onlyHere(new URL(path, this.base));
    const before = this.loads;
    const r = await this.send('Page.navigate', { url: u.href });
    if (r.errorText) throw new Error(`${this.name}: ${path}: ${r.errorText}`);
    if (r.loaderId) await this.loaded(before); // without one, only the #part changed
  }

  /** Waits until another page has finished loading, with its fonts. */
  async loaded(before) {
    await this.until(() => this.loads > before, 'the next page', 20000);
    await this.run(async () => { await document.fonts.ready; });
  }

  /** Waits for something, never for a number of seconds. A function without arguments runs here, words or a selector in the page. */
  async until(what, say = JSON.stringify(what), ms = 15000) {
    const end = Date.now() + ms;
    for (;;) {
      try {
        const ok = typeof what === 'function' ? await what() : await this.has(what);
        if (ok) return ok;
      } catch (e) { if (!/context|navigated|Cannot find/i.test(e.message)) throw e; }
      if (Date.now() > end) throw new Error(`${this.name}: waited ${ms / 1000} s for ${say} on ${await this.path()}`);
      await sleep(60);
    }
  }

  path() { return this.run(() => location.pathname + location.search); }

  /** Whether these words are on the page, as a person sees them, or this selector is visible. */
  has(what) {
    if (typeof what === 'object') return this.run(`(w) => !!(${findInPage})(w)`, what);
    return this.run((w) => !!document.body && document.body.innerText.replace(/\s+/g, ' ').toLowerCase().includes(w.toLowerCase()), what);
  }

  text(css) { return this.run((c) => { const e = document.querySelector(c); return e && e.innerText.replace(/\s+/g, ' ').trim(); }, css); }

  /** Taps or clicks the middle of something, after checking that nothing covers it. */
  async click(what, { load = false, times = 1 } = {}) {
    const at = await this.until(() => this.run(`async (w) => {
      const e = (${findInPage})(w);
      if (!e) return null;
      e.scrollIntoView({ block: 'center', inline: 'center', behavior: 'instant' });
      await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
      if (e.disabled || e.getAttribute('aria-disabled') === 'true') return null;
      const r = [...e.getClientRects()].find((q) => q.width && q.height) || e.getBoundingClientRect();
      const x = r.left + r.width / 2, y = r.top + r.height / 2, top = document.elementFromPoint(x, y);
      const same = top && (e.contains(top) || top.contains(e) && top.closest('a,button,label') === e.closest('a,button,label'));
      return same ? { x, y } : { covered: top ? top.outerHTML.slice(0, 120) : 'nothing there' };
    }`, what), `${JSON.stringify(what)} to click`);
    if (at.covered) throw new Error(`${this.name}: ${JSON.stringify(what)} is covered by ${at.covered}`);
    const before = this.loads, sent = [];
    for (let n = 1; n <= times; n++) { // a double tap doesn't wait for the page in between
      if (this.size.touch) {
        sent.push(this.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: at.x, y: at.y }] }));
        sent.push(this.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] }));
      } else {
        for (const type of ['mouseMoved', 'mousePressed', 'mouseReleased']) {
          sent.push(this.send('Input.dispatchMouseEvent', { type, x: at.x, y: at.y, button: type === 'mouseMoved' ? 'none' : 'left', clickCount: type === 'mouseMoved' ? 0 : n }));
        }
      }
    }
    await Promise.all(sent);
    if (load) await this.loaded(before);
  }

  /** Clicks into a field, empties it, and types. */
  async type(css, text) {
    await this.click({ css });
    await this.until(() => this.run((c) => document.activeElement === document.querySelector(c), css), `${css} to have the cursor`);
    await this.run(() => document.activeElement.select?.());
    await this.send('Input.insertText', { text });
  }

  /** One key, like Tab, Enter, Space, ArrowDown or a letter. */
  async key(name, { shift = false, ctrl = false } = {}) {
    const known = { Tab: [9, 'Tab'], Enter: [13, 'Enter', '\r'], Space: [32, 'Space', ' '], ArrowDown: [40, 'ArrowDown'], ArrowUp: [38, 'ArrowUp'], ArrowRight: [39, 'ArrowRight'], ArrowLeft: [37, 'ArrowLeft'], Escape: [27, 'Escape'] }[name];
    const [code, id, text] = known || [name.toUpperCase().charCodeAt(0), `Key${name.toUpperCase()}`];
    const e = { key: name === 'Space' ? ' ' : name, code: id, windowsVirtualKeyCode: code, modifiers: (ctrl ? 2 : 0) + (shift ? 8 : 0), ...(ctrl && name === 'a' ? { commands: ['selectAll'] } : {}) };
    await this.send('Input.dispatchKeyEvent', { ...e, type: text ? 'keyDown' : 'rawKeyDown', ...(text ? { text } : {}) });
    await this.send('Input.dispatchKeyEvent', { ...e, type: 'keyUp' });
  }

  /** What the browser complained about since the last time. `allowed` are patterns for the answers a page is meant to give, like 404. */
  taken(allowed = []) {
    const all = this.problems.splice(0);
    return all.filter((p) => !allowed.some((a) => a.test(p)));
  }

  /** A picture as JPEG. The whole page when `full`; `width` is how wide the file gets. */
  async picture(file, { full = false, width = 480, quality = 62, most = 2400 } = {}) {
    const m = await this.run(() => ({ w: innerWidth, h: innerHeight, all: document.documentElement.scrollHeight, x: scrollX, y: scrollY }));
    const clip = full ? { x: 0, y: 0, width: m.w, height: Math.min(m.all, most) } : { x: m.x, y: m.y, width: m.w, height: m.h };
    const r = await this.send('Page.captureScreenshot', { format: 'jpeg', quality, captureBeyondViewport: full, clip: { ...clip, scale: Math.min(1, width / m.w) } });
    writeFileSync(file, Buffer.from(r.data, 'base64'));
  }

  async pdf(file) {
    const r = await this.send('Page.printToPDF', { preferCSSPageSize: false, printBackground: true, paperWidth: 80 / 25.4, paperHeight: 200 / 25.4 });
    writeFileSync(file, Buffer.from(r.data, 'base64'));
  }

  async resize(size) {
    this.size = size;
    const { width, height, mobile = false, touch = false, scale = 1 } = size;
    await this.send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: scale, mobile });
    await this.send('Emulation.setTouchEmulationEnabled', { enabled: touch, maxTouchPoints: touch ? 5 : 1 });
  }

  close() { this.browser.pages.delete(this.sid); return this.browser.send('Target.disposeBrowserContext', { browserContextId: this.context }); }
}

export class Browser {
  static async start(kind, base, work) {
    onlyHere(base);
    const program = (PROGRAMS[kind] || []).find(existsSync);
    if (!program) throw new Error(`${kind} isn't installed.`);
    const b = new Browser();
    Object.assign(b, { kind, base, next: 1, waiting: new Map(), pages: new Map(), profile: mkdtempSync(join(work, `${kind}-`)) });
    b.process = spawn(program, ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${b.profile}`, '--no-first-run', '--no-default-browser-check',
      '--disable-extensions', '--disable-sync', '--disable-background-networking', '--disable-component-update', '--mute-audio',
      '--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE 127.0.0.1 , EXCLUDE localhost', 'about:blank'], { stdio: 'ignore' });
    process.on('exit', () => b.process.kill());
    const portFile = join(b.profile, 'DevToolsActivePort');
    for (let i = 0; !existsSync(portFile) || !readFileSync(portFile, 'utf8').includes('\n'); i++) {
      if (i > 200) throw new Error(`${kind} didn't start.`);
      await sleep(100);
    }
    const [port, path] = readFileSync(portFile, 'utf8').trim().split('\n');
    b.socket = new WebSocket(`ws://127.0.0.1:${port}${path}`);
    await new Promise((ok, no) => { b.socket.onopen = ok; b.socket.onerror = () => no(new Error(`${kind} gave no connection.`)); });
    b.socket.onmessage = (m) => b.heard(JSON.parse(m.data));
    b.version = (await b.send('Browser.getVersion')).product;
    return b;
  }

  send(method, params = {}, sessionId = undefined) {
    const id = this.next++;
    return new Promise((ok, no) => {
      const late = setTimeout(() => { this.waiting.delete(id); no(new Error(`${method}: no answer from the browser in 60 s`)); }, 60000);
      this.waiting.set(id, { ok, no, method, late });
      this.socket.send(JSON.stringify({ id, method, params, sessionId }));
    });
  }

  heard(m) {
    if (m.id) {
      const w = this.waiting.get(m.id);
      if (!w) return; // too late
      clearTimeout(w.late);
      this.waiting.delete(m.id);
      return m.error ? w.no(new Error(`${w.method}: ${m.error.message}`)) : w.ok(m.result);
    }
    const p = this.pages.get(m.sessionId);
    if (!p) return undefined;
    const d = m.params;
    if (m.method === 'Page.loadEventFired') p.loads++;
    else if (m.method === 'Page.javascriptDialogOpening') { p.problems.push(`message box: ${d.message}`); p.send('Page.handleJavaScriptDialog', { accept: true }); }
    else if (m.method === 'Runtime.exceptionThrown') p.problems.push(`script error: ${d.exceptionDetails.exception?.description || d.exceptionDetails.text}`);
    else if (m.method === 'Runtime.consoleAPICalled' && ['error', 'warning', 'assert'].includes(d.type)) p.problems.push(`console: ${d.args.map((a) => a.value ?? a.description).join(' ')}`);
    else if (m.method === 'Log.entryAdded' && ['error', 'warning'].includes(d.entry.level)) p.problems.push(`${d.entry.source}: ${d.entry.text} ${d.entry.url || ''}`);
    else if (m.method === 'Network.requestWillBeSent') p.requests.set(d.requestId, d.request.url);
    else if (m.method === 'Network.responseReceived' && d.response.status >= 500) p.problems.push(`answer ${d.response.status}: ${d.response.url}`);
    else if (m.method === 'Network.loadingFailed' && !d.canceled) p.problems.push(`not loaded: ${p.requests.get(d.requestId)} ${d.errorText}`);
    return undefined;
  }

  /** A window of its own, with its own cookies, like another device. `base` is where its connection starts, `beside` another window whose cookies it shares, and `kept` one that uses the profile on disk. */
  async window(name, size, { base = this.base, beside = null, kept = false } = {}) {
    onlyHere(base);
    const browserContextId = kept ? undefined : beside?.context ?? (await this.send('Target.createBrowserContext')).browserContextId;
    const { targetId } = await this.send('Target.createTarget', { url: 'about:blank', browserContextId, newWindow: kept || !!beside || undefined, width: size.width, height: size.height });
    const { sessionId } = await this.send('Target.attachToTarget', { targetId, flatten: true });
    const p = new Page(this, sessionId, name, size, base);
    p.context = browserContextId;
    p.target = targetId;
    this.pages.set(sessionId, p);
    for (const d of ['Page', 'Runtime', 'Log', 'Network']) await p.send(`${d}.enable`);
    await p.resize(size);
    return p;
  }

  async stop({ keep = false } = {}) {
    const gone = new Promise((r) => this.process.once('exit', r));
    await Promise.race([this.send('Browser.close').catch(() => {}), sleep(3000)]);
    await Promise.race([gone, sleep(5000)]);
    this.process.kill();
    if (!keep) await this.forget();
  }

  /** Deletes the profile. */
  async forget() {
    for (let i = 0; i < 20; i++) {
      try { rmSync(this.profile, { recursive: true, force: true }); return; } catch { await sleep(250); }
    }
  }
}
