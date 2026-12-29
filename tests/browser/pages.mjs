/** Every page at every size of the plan: nothing wider than the screen, no text cut off, no browser error, and buttons of 44 px or more. */
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { customerSignIn, tablet, teamSignIn } from './runs.mjs';

const LAYOUT = readFileSync(join(dirname(fileURLToPath(import.meta.url)), 'layout.js'), 'utf8');
const phone = (width, height) => ({ width, height, mobile: true, touch: true, scale: 2 });
export const CUSTOMER = [phone(360, 740), phone(390, 844), phone(430, 932), phone(768, 1024)];
export const COUNTER = [phone(1024, 768), phone(1180, 820), phone(1280, 800), phone(820, 1180)];
export const TEAM = [phone(390, 844), phone(768, 1024), phone(1180, 820), { width: 1280, height: 800 }];
const WRONG = { wide: 'wider than the screen', cut: 'text cut off', spill: 'text outside its box', overlap: 'text on text', small: 'smaller than 44 px', covered: 'covered by something else' };

/** Measures the page as it stands, once everything has stopped moving. */
export async function measure(p) {
  await p.run(async (width) => {
    window.__width = width;
    document.querySelectorAll('img[loading=lazy]').forEach((i) => { i.loading = 'eager'; });
    await document.fonts.ready;
    const moving = () => document.getAnimations().filter((a) => a.playState === 'running' && a.effect?.getComputedTiming().iterations !== Infinity);
    for (let i = 0; i < 40 && moving().length; i++) await new Promise((r) => setTimeout(r, 50));
  }, p.size.width);
  const r = await p.send('Runtime.evaluate', { expression: LAYOUT, returnByValue: true });
  if (r.exceptionDetails) throw new Error(`layout.js: ${r.exceptionDetails.exception?.description}`);
  return r.result.value;
}

/** Opens every list of details. */
const openDetails = (p) => p.run(() => { const all = [...document.querySelectorAll('details:not([open])')]; all.forEach((d) => { d.open = true; }); return all.length > 0; });

/** The kitchen's list, asked twice within a second by opening the next page: the screen asks again by itself. */
const ASKED_TWICE = /status of 429 .*\/orders\.json/;

/** Small things that are listed for the Owner in docs/testing/LAYOUT_EVIDENCE.md. They are counted, and don't make a page wrong. */
const LISTED = [
  [/^label\.reason .* x 3[67]$/, 'a line in a list of reasons is 36 px high'],
  [/^select#rl "Cashier: /, 'the closed list of roles on the Team page shows the start of the text'],
  [/^select#tm .* needs 3\d\d px and has 260$/, 'at 200 % text on a phone, the closed list of pickup times shows the start of the text'],
];

/** Collects what is wrong, with the places where it was seen. */
export function collector(t, part) {
  const found = t.results.findings[part] = {};
  return {
    found,
    add(kind, line, where) { ((found[kind] ||= {})[line] ||= []).push(where); },
    async page(p, name, state = '') {
      t.results.measured++;
      const m = await measure(p), where = `${name}${state ? `, ${state}` : ''} @${p.size.width}`;
      for (const [kind, lines] of Object.entries(m)) for (const l of lines) this.add(kind, l.replace(/"(One (?:less|more)|Move) [^"]+"/, '"$1 …"'), where);
    },
    errors(p, name, allowed = []) { for (const x of new Set(p.taken([...allowed, ASKED_TWICE]))) this.add('error', x.replace(/\b[0-9a-f]{32,}\b/g, '…'), `${name} @${p.size.width}`); },
    /** One line per group: how many pages were right, and what was wrong where. */
    report(group, pages, sizes, only = () => true) {
      const wrong = [], listed = {};
      for (const [kind, say] of Object.entries({ ...WRONG, error: 'browser error' })) {
        for (const [line, where] of Object.entries(found[kind] || {})) {
          const here = where.filter(only), known = LISTED.find(([x]) => x.test(line));
          if (known && here.length) listed[known[1]] = (listed[known[1]] || 0) + here.length;
          else if (here.length) wrong.push(`${say}: ${line}  [${here.length}x: ${here.slice(0, 3).join(' | ')}]`);
        }
      }
      t.check(`${group}: ${pages} pages at ${sizes.map((s) => `${s.width}x${s.height}`).join(', ')}`, wrong.length === 0, wrong.join('\n          '), Object.entries(listed).map(([k, n]) => `${k} (${n}x)`));
    },
  };
}

/** Opens each page at each size and measures it as it is, and again with everything open. `status` is the answer it should give. */
async function sweep(t, group, p, sizes, list) {
  const c = collector(t, group);
  for (const size of sizes) {
    await p.resize(size);
    p.taken();
    for (const [name, path, status = 200, prepare = null] of list) {
      const allowed = status === 200 ? [] : [new RegExp(`status of ${status} `)];
      try {
        if (path) await p.open(path);
        if (prepare) await prepare(p);
        await c.page(p, name);
        if (await openDetails(p)) await c.page(p, name, 'opened');
        if (await p.has({ css: '[data-menu-toggle]' })) { // the menu of a phone lies over the page, so now only its own links are tapped
          await p.click({ css: '[data-menu-toggle]' });
          await p.run(() => { window.__tap = '#site-menu,.site-header'; });
          await c.page(p, name, 'menu open');
        }
      } catch (e) { c.add('error', `not measured: ${e.message.split('\n')[0]}`, `${name} @${size.width}`); }
      c.errors(p, name, allowed);
    }
  }
  c.report(group, list.length, sizes);
}

export async function pages(t) {
  const c = t.cafe('full'), o = c.orders;
  const pic = (p, name, more) => p.picture(join(t.pictures, `${name}.jpg`), more);

  // Customers, signed out
  const guest = await t.browser.window('Guest', CUSTOMER[0]);
  await guest.open('/menu');
  const items = await guest.run(() => [...new Set([...document.querySelectorAll('a[href^="/menu/"]')].map((a) => a.getAttribute('href').split(/[?#]/)[0]))]);
  const send = async (p) => { await p.click({ css: 'main form button[type=submit]', nth: -1 }, { load: true }); };
  await sweep(t, 'Customer pages, signed out', guest, CUSTOMER, [
    ['Home', '/'], ['Menu', '/menu'], ['Our story', '/about'], ['Visit', '/visit'],
    ...items.map((i) => [`Item ${i.slice(6)}`, i]),
    ['Empty order', '/order'],
    ...Object.entries(o).filter(([k]) => k !== 'counter').map(([k, x]) => [`Order page: ${k}`, x.link]),
    ['Sign in', '/account/login'], ['Create account', '/account/register'], ['Finish account', c.links.finish],
    ['Forgot password', '/account/forgot'], ['New password', c.links.reset], ['Link that no longer works', '/account/finish/' + '0'.repeat(64), 410],
    ['Invitation', c.links.invite], ['Stop emails', c.links.stop],
    ['Privacy', '/privacy'], ['Terms', '/terms'], ['Order policy', '/order-policy'], ['Offline', '/offline'],
    ['Page not found', '/nothing-here', 404], ['Item not found', '/menu/nothing-here', 404], ['Order not found', '/order/' + 'a'.repeat(64), 404],
    ['Sign in refused', '/account/login', 422, async (p) => { await p.type('#em', 'nobody@example.test'); await p.type('#pw', 'not-the-password'); await send(p); }],
    ['Create account refused', '/account/register', 422, send],
    ['New password refused', c.links.reset, 422, send],
  ]);

  // An order being made, by a guest and refused
  await guest.resize(CUSTOMER[1]);
  await guest.open('/menu');
  await guest.click({ css: '[aria-label^="Add "]' });
  await guest.until(async () => (await guest.text('[data-count]')) === '1', 'one item in the order');
  await sweep(t, 'The order before it is sent', guest, CUSTOMER, [
    ['Menu with an order', '/menu'], ['Order with an item', '/order'],
    ['Order refused', '/order', 422, async (p) => { await p.type('#ph', '12'); await p.click('Send order', { load: true }); }],
  ]);

  // Ana, signed in, and an account that has nothing yet
  const ana = await t.browser.window('Ana', CUSTOMER[1]);
  await customerSignIn(ana, 'ana@example.test', c.customer_password);
  await ana.open('/menu');
  await ana.click({ css: '[aria-label^="Add "]' });
  await ana.until(async () => (await ana.text('[data-count]')) === '1', 'one item in the order');
  const account = [['Account', '/account'], ['Rewards', '/account/rewards'], ['Messages', '/account/messages'], ['Details', '/account/details'], ['Invite a friend', '/account/invite'], ['Order with rewards', '/order']];
  await sweep(t, 'Customer pages, signed in', ana, CUSTOMER, [...account,
    ['Details refused', '/account/details', 422, async (p) => { await p.type('#nm', ''); await p.click({ css: 'main form button[type=submit]' }, { load: true }); }]]);
  const ben = await t.browser.window('Ben', CUSTOMER[1]);
  await customerSignIn(ben, 'ben@example.test', c.customer_password);
  await sweep(t, 'Customer pages, new account', ben, CUSTOMER, account.slice(0, 5));

  // Counter and kitchen
  const pw = c.team_password;
  const pos = await tablet(t, 'Counter tablet sweep', COUNTER[1], '/pos', 'cashier', pw);
  pos.taken();
  await pos.open('/pos');
  const tiles = await pos.run(() => [...document.querySelectorAll('a[href*="item="]')].map((a) => a.getAttribute('href')));
  await sweep(t, 'POS', pos, COUNTER, [
    ['Sell, empty', '/pos'], ...tiles.slice(0, 3).map((x, i) => [`Sell, item ${i + 1}`, x]),
    ['Open orders', '/pos/orders'], ["Today's payments", '/pos/payments'],
    ...Object.entries(o).map(([k, x]) => [`POS order: ${k}`, `/pos/orders/${x.id}`, x.payment === null && /cancelled|by_customer/.test(k) ? 404 : 200]),
    ['Order slip', `/pos/orders/${o.counter.id}/receipt`], ['Orders screen', '/staff'], ['No access', '/admin', 403], ['Not found', '/pos/orders/999999', 404],
  ]);
  await pos.open('/pos');
  await pos.type('#pos-q', 'crois');
  await pos.click('Butter Croissant');
  await pos.until('Pay ₱95');
  await sweep(t, 'POS with a sale', pos, COUNTER, [['Sell, one item', '/pos'], ['Take payment', '/pos/pay'],
    ['Take payment refused', '/pos/pay', 422, async (p) => { await p.click({ css: 'button', text: 'received, save order' }, { load: true }); }],
    ['Customer found', '/pos/pay', 200, async (p) => { if (await p.has({ css: '#find' })) { await p.type('#find', 'ana@example.test'); await p.click('Find account', { load: true }); } }],
    ['Sign out?', '/pos', 200, async (p) => { await p.click('Sign out'); await p.until('Sign out of this tablet?'); }]]);

  const kitchen = await tablet(t, 'Kitchen tablet sweep', COUNTER[1], '/kds', 'kitchen', pw);
  kitchen.taken();
  const shows = await kitchen.run(() => [...new Set([...document.querySelectorAll('a[href*="/kds"]')].map((a) => a.getAttribute('href')))]);
  await sweep(t, 'Kitchen', kitchen, COUNTER, shows.map((x) => [`Kitchen ${x}`, x]));

  // A tablet that isn't registered, and the team's own doors
  const door = await t.browser.window('Door', TEAM[0]);
  await sweep(t, 'Team, signed out', door, TEAM, [['Team sign in', '/team/login'], ['Forgot', '/team/forgot'], ['New password', c.links.team_reset], ['Set up', '/team/setup', 404],
    ['Sign in refused', '/team/login', 422, async (p) => { await p.type('#em', 'nobody@example.test'); await p.type('#pw', 'not-the-password'); await p.click('Sign in', { load: true }); }]]);

  for (const who of ['owner', 'manager']) {
    const w = await t.browser.window(who, TEAM[3]);
    await teamSignIn(w, `${who}@example.test`, pw, '/admin');
    const links = await w.run(() => [...new Set([...document.querySelectorAll('a[href^="/admin"],a[href^="/staff"]')].map((a) => a.getAttribute('href')))]);
    const list = [...new Set([...links, '/admin', '/admin/menu', '/admin/menu?edit=1', '/admin/groups', '/admin/groups?edit=1', '/admin/extras', '/admin/extras?edit=1', '/admin/hours', '/admin/summary', '/admin/reports', '/admin/reports/items',
      '/admin/reports/preparation', '/admin/reports/loyalty', '/admin/reports/messages', '/admin/payments', '/admin/loyalty', '/admin/loyalty/rewards', '/admin/loyalty/rewards?edit=1',
      '/admin/loyalty/invitations', '/admin/loyalty/campaigns', '/admin/loyalty/campaigns?edit=1', '/admin/loyalty/account', '/admin/devices', '/staff',
      ...['ready_paid', 'picked_up', 'item_off', 'refunded', 'asked', 'counter'].map((k) => `/admin/payments/${o[k].payment}`), `/admin/payments/${o.counter.payment}/receipt`,
      ...(who === 'owner' ? ['/admin/cafe', '/admin/activity', '/admin/team', '/admin/news', ...c.news.map((n) => `/admin/news/${n}`)] : [])])];
    const pagesOf = list.map((x) => [x, x]);
    pagesOf.push(['Loyalty account found', '/admin/loyalty/account', 200, async (p) => { if (await p.has({ css: 'main input[type=email],#find' })) { await p.run(() => document.querySelector('main input[type=email],#find').id ||= 'find'); await p.type('main input[type=email],#find', 'ana@example.test'); await p.click({ css: 'main button', text: 'Find' }, { load: true }); } }]);
    if (who === 'manager') pagesOf.push(['No access', '/admin/team', 403], ['Not registered: POS', '/pos', 403], ['Not registered: kitchen', '/kds', 403]);
    await sweep(t, who === 'owner' ? 'Owner' : 'Manager', w, TEAM, pagesOf);
    await w.resize(TEAM[0]);
    await w.open('/admin');
    await pic(w, `${who}-overview`);
  }

  // The café closed, and online ordering paused
  t.cafe('set', 'ordering_paused', '1');
  await sweep(t, 'Online ordering paused', guest, CUSTOMER, [['Home', '/'], ['Menu', '/menu'], ['Order', '/order'], ['Visit', '/visit']]);
  t.cafe('set', 'ordering_paused', '0');
  t.cafe('closed');
  await sweep(t, 'Café closed', guest, CUSTOMER, [['Home', '/'], ['Menu', '/menu'], ['Order', '/order'], ['Visit', '/visit']]);
  for (const p of [...t.browser.pages.values()]) await p.close();
}
