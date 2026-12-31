/** Security in a real browser session (docs/phases/PHASE-10.md, Part E): who gets in, cookies, sign-in and out, planted scripts, a shared tablet, and made-up addresses. */
import { sleep } from './browser.mjs';
import { DESK, PHONE, TABLET, customerSignIn, tablet, teamSignIn } from './runs.mjs';

const REFUSED = "Your role can't open this page";
const PLANTED = '"><img src=x onerror="window.planted=1"><b class=planted>Zed'; // up to 60 characters fit in a name

/** Asks for addresses from inside the page, with its cookies, like a link or a form there would. */
const ask = (p, list) => p.run(async (all, refused) => {
  const token = document.querySelector('[name=_csrf]')?.value || '';
  const out = [];
  while (all.length) {
    out.push(...await Promise.all(all.splice(0, 6).map(async ([method, path, form = { x: '1' }, withToken = true]) => {
      const r = await fetch(path, method === 'GET' ? {} : { method, body: new URLSearchParams({ ...form, ...(withToken ? { _csrf: token } : {}) }) });
      const text = await r.text();
      return { method, path, status: r.status, to: new URL(r.url).pathname, refused: text.includes(refused), again: text.includes('Please try again') };
    })));
  }
  return out;
}, list, REFUSED);

const cookies = async (p) => (await p.send('Network.getCookies', { urls: [p.base] })).cookies;
const session = async (p) => (await cookies(p)).find((c) => c.name === 'tto_browser_check');
const signOut = async (p) => { await p.click('Sign out'); await p.until('Sign out of this tablet?'); await p.click({ css: '#sign-out [data-yes]' }, { load: true }); };

/** The Back button, wherever it ends: after signing out that must not be the page from before. */
async function back(p) {
  const { currentIndex, entries } = await p.send('Page.getNavigationHistory');
  await p.send('Page.navigateToHistoryEntry', { entryId: entries[currentIndex - 1].id });
  await sleep(1500);
  await p.until(async () => (await p.run(() => document.readyState)) === 'complete', 'the page after Back');
}

export async function safe(t) {
  let c = t.cafe('full');
  const pw = c.team_password;
  const { routes, roles } = t.cafe('routes');
  const listed = (off) => [off.length === 0, off.slice(0, 12).join('\n          ')];

  // Every route for every role, asked from a page where that person is signed in.
  const filled = (r) => r.pattern.replace('{id}', '1').replace('{token}', 'a'.repeat(64)).replace('{code}', 'AAAAAAAA').replace('{item}', '1').replace('{app}', 'tto');
  const skip = ['/team/logout', '/account/logout', '/account/delete', '/account/password']; // they would end the session that asks
  const mine = routes.filter((r) => (r.permission || r.customer) && !skip.includes(r.pattern));
  const people = { owner: '/admin', manager: '/admin', cashier: '/staff', kitchen: '/kds' };
  const w = {};
  let asked = 0;
  for (const who of ['nobody', 'customer', ...Object.keys(people)]) {
    const p = w[who] = await t.browser.window(who, DESK);
    if (people[who]) await teamSignIn(p, `${who}@example.test`, pw, people[who]);
    else if (who === 'customer') await customerSignIn(p, 'ben@example.test', c.customer_password);
    else await p.open('/account/login');
    const off = [];
    const order = [...mine].sort((a, b) => (a.method === 'GET' ? 0 : 1) - (b.method === 'GET' ? 0 : 1));
    const answers = await ask(p, order.map((r) => [r.method, filled(r)]));
    answers.forEach((a, i) => {
      const r = order[i], ok = r.customer ? who === 'customer' : !!people[who] && roles[who].includes(r.permission);
      const got = r.customer ? a.to !== '/account/login' : !a.refused && a.to !== '/team/login';
      if (got !== ok || a.status >= 500) off.push(`${r.method} ${r.pattern}: ${a.status} at ${a.to}`);
    });
    asked += answers.length;
    t.check(`${who}: ${answers.length} addresses open only as in the approved table`, ...listed(off));
  }
  const noToken = await ask(w.owner, routes.filter((r) => r.method === 'POST').map((r) => ['POST', filled(r), { x: '1' }, false]));
  t.check(`a form without its code is refused at all ${noToken.length} addresses, also for the owner`, ...listed(noToken.filter((a) => a.status !== 403 || !a.again).map((a) => `${a.path}: ${a.status}`)));
  console.log(`          ${asked} answers`);

  // What the browser is told about each kind of page.
  const heads = await w.owner.run(async (list) => Promise.all(list.map(async (path) => { const r = await fetch(path); return [path, Object.fromEntries(r.headers)]; })), ['/', '/order', '/admin', '/admin/team', '/pos', '/kds', '/account/login', '/team/login', '/nothing-here', c.links.reset, c.links.team_reset, c.orders.ready.link]);
  t.check('every page has its protecting headers, and none is kept by the browser', ...listed(heads.filter(([, h]) => !(h['content-security-policy'] || '').includes("frame-ancestors 'none'") || /unsafe|\*|http/.test(h['content-security-policy']) || h['x-frame-options'] !== 'DENY' || h['x-content-type-options'] !== 'nosniff' || !/no-store/.test(h['cache-control'] || '') || h['x-powered-by']).map(([path, h]) => `${path}: ${JSON.stringify(h)}`)));
  const inside = await w.owner.run(async () => {
    const blocked = []; document.addEventListener('securitypolicyviolation', (e) => blocked.push(e.effectiveDirective));
    const s = document.createElement('script'); s.textContent = 'window.planted = 1'; document.body.append(s);
    document.body.insertAdjacentHTML('beforeend', '<img src="/x" onerror="window.planted=1"><a href="javascript:window.planted=1" id="zz">x</a><iframe src="/admin" id="fr"></iframe>');
    document.getElementById('zz').click();
    await new Promise((r) => { const f = document.getElementById('fr'); f.onload = r; setTimeout(r, 3000); });
    let framed = null; try { framed = document.getElementById('fr').contentDocument?.body?.innerText ?? null; } catch { /* the browser's own page */ }
    return [window.planted ?? null, framed === null || !framed.includes('Sign out'), blocked.filter((b) => b.startsWith('script-src')).length];
  });
  t.check('even a script that got into a page would not run, and no page can be shown inside another', inside[0] === null && inside[1] && inside[2] >= 3, JSON.stringify(inside));

  // The owner's requests above also paused online orders, for example. So the rest starts with a fresh café.
  await Promise.all(Object.values(w).map((p) => p.close()));
  c = t.cafe('full');

  // Cookies, and a new session at every sign-in and sign-out.
  const d = await t.browser.window('Sign-in', TABLET);
  await d.send('Network.setCookie', { name: 'tto_browser_check', value: 'madeupbysomebodyelse000000', url: d.base });
  await d.open('/team/login');
  const first = await session(d);
  t.check("a session number that somebody else chose isn't used", first.value !== 'madeupbysomebodyelse000000');
  await teamSignIn(d, 'cashier@example.test', pw);
  const second = await session(d);
  t.check('signing in gives a new session number', second.value !== first.value);
  t.check('pages can\'t read any cookie', (await d.run(() => document.cookie)) === '' && (await cookies(d)).every((k) => k.httpOnly && k.sameSite === 'Lax'), JSON.stringify((await cookies(d)).map((k) => [k.name, k.httpOnly, k.sameSite])));
  await d.click('Sign out', { load: true });
  t.check('signing out gives a new session number', (await session(d)).value !== second.value);
  const thief = await t.browser.window('Old session', DESK);
  await thief.send('Network.setCookie', { name: 'tto_browser_check', value: second.value, url: thief.base });
  await thief.open('/staff');
  t.check('the old session number opens nothing after signing out', (await thief.path()).startsWith('/team/login'), await thief.path());

  // A tablet or phone that is shared: nothing of the last person comes back.
  const s = await tablet(t, 'Shared tablet', TABLET, '/pos', 'cashier', pw);
  t.check("the tablet's own cookie can't be read either", (await s.run(() => document.cookie)) === '' && (await cookies(s)).length === 2 && (await cookies(s)).every((k) => k.httpOnly));
  await s.click({ css: '.pos-item button', text: 'Butter Croissant' });
  await s.until('Pay ₱95');
  await s.open('/pos/orders');
  await signOut(s);
  for (const n of [1, 2]) {
    await back(s);
    t.check(`Back after signing out shows no team page (${n})`, (await s.path()).startsWith('/team/login') && !(await s.has('Carla Mendoza')), await s.path());
  }
  await teamSignIn(s, 'manager@example.test', pw, '/pos');
  t.check("the next person doesn't get the last one's half-made order", !(await s.has('Pay ₱')));
  const f = await t.browser.window('Shared phone', PHONE);
  await customerSignIn(f, 'ana@example.test', c.customer_password);
  await f.open('/account/messages');
  await f.open('/account');
  t.check('a customer sees the own orders', await f.has(c.orders.picked_up.number));
  await f.click('Sign out', { load: true });
  await back(f);
  t.check('Back after a customer signed out shows nothing of the account', !(await f.has(c.orders.picked_up.number)) && !(await f.has('Ana')), await f.path());
  const kept = await f.run(async () => { const all = []; for (const k of await caches.keys()) for (const r of await (await caches.open(k)).keys()) all.push(new URL(r.url).pathname); return JSON.stringify([{ ...localStorage }, { ...sessionStorage }, all]); });
  t.check('nothing about the person or the order stays on the phone', !/Ana|ana@|0917|TTO-|\/order\/|\/account/.test(kept), kept);

  // Scripts typed by a guest and a customer, on every screen where the team meets them, also when the screen loads itself again.
  const team = await t.browser.window('Orders screen', DESK), kitchen = await tablet(t, 'Kitchen 2', TABLET, '/kds', 'kitchen', pw);
  await teamSignIn(team, 'owner@example.test', pw, '/staff');
  await s.open('/pos/orders');
  const g = await t.browser.window('Guest', PHONE);
  await g.open('/menu');
  await g.click('Add Butter Croissant to your order');
  await g.until(async () => (await g.run(() => performance.getEntriesByType('resource').filter((e) => e.name.endsWith('/cart/add') && e.responseEnd > 0).length)) === 1, 'the answer to Add'); // the number on the button goes up before that
  await g.open('/order');
  await g.type('[name=name]', PLANTED);
  await g.type('[name=phone]', '0917 555 0000');
  await g.type('[name=note]', PLANTED);
  await g.click('Send order', { load: true });
  const link = await g.path(), number = await g.run(() => (document.body.innerText.match(/TTO-\d+/) || [])[0]);
  t.check('a guest can type such a name: it is only words', link.startsWith('/order/') && !!number, link);
  await Promise.all([team, kitchen, s].map((p) => p.until(number, 'the new order without loading the page again', 20000)));
  const clean = async (p) => p.run(() => window.planted === undefined && !document.querySelector('.planted, img[src=x]'));
  const off = [];
  for (const [p, paths] of [[g, [null, '/order']], [kitchen, [null]], [s, [null]], [team, [null, '/staff', '/admin', '/admin/payments', '/admin/activity', '/admin/summary']]]) {
    for (const path of paths) { if (path) await p.open(path); if (!(await clean(p))) off.push(`${p.name} ${path || 'by itself'}`); }
  }
  await team.open('/staff');
  t.check('and stays only words on the order page, the orders screen, the kitchen and the POS', off.length === 0 && await team.has('<b class=planted>Zed'), off.join(', '));

  // A made-up address in the request changes nothing: the limits count the real one.
  const x = await t.browser.window('Guessing', DESK);
  await x.open('/team/login');
  const made = await x.run(async (cashier, password) => {
    const token = document.querySelector('[name=_csrf]').value, at = (n) => ({ 'X-Forwarded-For': `198.51.100.${n}`, 'X-Real-IP': `198.51.100.${n}`, 'Client-IP': `198.51.100.${n}`, Forwarded: `for=198.51.100.${n}` });
    const sign = async (n, email, pass) => new URL((await fetch('/team/login', { method: 'POST', headers: at(n), body: new URLSearchParams({ email, password: pass, _csrf: token }) })).url).pathname;
    const status = await Promise.all(Array.from({ length: 40 }, async (_, n) => (await fetch(`/order/${'0'.repeat(64)}/status.json`, { headers: at(n) })).status));
    for (let n = 1; n <= 20; n++) await sign(n, `guess${n}@example.test`, 'wrong');
    return { limited: status.filter((q) => q === 429).length, after: await sign(99, cashier, password) };
  }, 'cashier@example.test', pw);
  t.check('forty quick questions with forty made-up addresses are still counted as one visitor', made.limited > 0, JSON.stringify(made));
  t.check('twenty wrong sign-ins with made-up addresses lock this address, so the right password waits too', made.after === '/team/login', JSON.stringify(made));
  await team.open('/staff');
  t.check('whoever is signed in already goes on working', (await team.path()) === '/staff');
  await Promise.all([d, thief, s, f, team, kitchen, g, x].map((p) => p.close()));
}
