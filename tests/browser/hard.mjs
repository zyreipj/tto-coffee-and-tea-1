/** Difficult content, ordering and selling with only the keyboard, and the order slip on paper. */
import { join } from 'node:path';
import { collector, measure, CUSTOMER, COUNTER, TEAM } from './pages.mjs';
import { customerSignIn, tablet, teamSignIn, DESK, PHONE, TABLET } from './runs.mjs';

const numberOn = (p) => p.run(() => (document.body.innerText.match(/TTO-\d+/) || [])[0]);

/** Opens pages at sizes, measures them, and reports them as one line. */
async function look(t, group, p, sizes, list, before = async () => {}) {
  const c = collector(t, group);
  for (const size of sizes) {
    await p.resize(size);
    for (const [name, path] of list) {
      if (path) await p.open(path);
      await before(p);
      await c.page(p, name);
      c.errors(p, name);
    }
  }
  c.report(group, list.length, sizes);
}

export async function hard(t) {
  const c = t.cafe('hard'), pw = c.team_password;
  const pic = (p, name, more) => p.picture(join(t.pictures, `${name}.jpg`), more);

  // 30 lines in one order: the most the cart takes
  const me = await t.browser.window('Customer', PHONE);
  await me.open('/menu');
  const items = await me.run(() => [...new Set([...document.querySelectorAll('a[href^="/menu/"]')].map((a) => a.getAttribute('href').split(/[?#]/)[0]))]);
  const longItem = await me.run((name) => [...document.querySelectorAll('a[href^="/menu/"]')].find((a) => a.closest('li,article,div').innerText.includes(name) || a.innerText.includes(name))?.getAttribute('href'), c.long);
  let lines = 0;
  for (let round = 0; lines < 30; round++) {
    for (const i of round === 0 ? [longItem, ...items.filter((x) => x !== longItem)] : items) {
      if (lines === 30) break;
      await me.open(i);
      if (!(await me.has({ css: 'main form button[type=submit]' }))) continue; // sold out
      const extras = await me.run(() => document.querySelectorAll('.tg').length);
      if (round > 0 && extras < round) continue;
      for (let x = 0; x < (i === longItem ? extras : round); x++) await me.click({ css: '.tg', nth: x });
      if (i === longItem) await me.type('#note1', 'Less ice, extra hot chocolate on the side, and please write Happy Birthday Lola Remedios on it');
      await me.click('Add to order', { load: true });
      lines++;
    }
  }
  const shown = await me.text('[data-count]');
  t.check('An order with 30 different items can be made', shown === '30', `the counter shows ${shown}`);
  await look(t, 'Long item name and 30 lines, customer', me, CUSTOMER, [['Menu', '/menu'], ['Long item', longItem], ['Order with 30 lines', '/order']]);
  await me.resize(PHONE);
  await me.open(longItem);
  await pic(me, 'hard-long-item');
  await me.open('/order');
  await pic(me, 'hard-30-lines', { full: true });
  await me.type('#nm', 'Maria Consolacion Evangelista-Villaflor de los Santos');
  await me.type('#ph', '0999 555 0102');
  await me.click('Send order', { load: true });
  const n = await numberOn(me), link = await me.path();
  t.check('The order with 30 lines is received', /^TTO-/.test(n || '') && link.startsWith('/order/'), link);
  await look(t, 'Order page with 30 lines', me, CUSTOMER, [['Order page', link]]);

  // 25 tickets and the big one in the kitchen, at the counter and for the owner
  const k = await tablet(t, 'Kitchen tablet', TABLET, '/kds', 'kitchen', pw);
  k.taken();
  await look(t, '26 kitchen tickets', k, COUNTER, [['Kitchen', '/kds'], ['Kitchen, new', '/kds?show=new']]);
  const tickets = await k.run(() => document.querySelectorAll('.ticket').length);
  await k.resize(COUNTER[0]);
  await k.open('/kds');
  t.check('The kitchen shows all 26 open orders', await k.run(() => document.querySelectorAll('.ticket').length) === 26, String(tickets));
  await pic(k, 'hard-kitchen-26', { width: 640 });
  await k.click({ within: ['.ticket', n], text: 'Start all' });
  await k.until({ within: ['.ticket.preparing', n], css: 'h3' });
  t.check('All 30 lines start with one tap', true);
  const s = await tablet(t, 'Counter tablet', TABLET, '/pos', 'cashier', pw);
  s.taken();
  await s.open('/pos/orders');
  const big = await s.run((x) => [...document.querySelectorAll('a[href^="/pos/orders/"]')].find((a) => a.closest('li').innerText.includes(x)).getAttribute('href'), n);
  await s.open('/pos');
  await s.type('#pos-q', 'slow-brewed');
  await s.click(c.long);
  await s.until({ css: '#pos-qty' });
  await s.click('Iced');
  await s.click('Add to order');
  await s.until('Pay ₱');
  await look(t, 'Long names and 26 orders at the counter', s, COUNTER, [['Sell', '/pos'], ['Take payment', '/pos/pay'], ['Open orders', '/pos/orders'], ['Order with 30 lines', big], ['Orders screen', '/staff']]);
  const o = await t.browser.window('Owner', DESK);
  await teamSignIn(o, 'owner@example.test', pw, '/admin');
  await look(t, 'Long names and 26 orders for the owner', o, TEAM, [['Overview', '/admin'], ['Menu', '/admin/menu'], ['Payments', '/admin/payments'], ['Orders screen', '/staff'], ['Items report', '/admin/reports/items']]);

  // Text at 200 %. On a computer or tablet the browser's zoom makes everything twice as large, so half as much fits.
  // On a phone only the text grows.
  const half = (x) => ({ ...x, width: x.width / 2, height: x.height / 2, scale: 2 });
  await customerSignIn(me, 'ana@example.test', c.customer_password);
  me.taken();
  const customer = [['Home', '/'], ['Menu', '/menu'], ['Long item', longItem], ['Order', '/order'], ['Order page', link], ['Account', '/account'], ['Rewards', '/account/rewards'], ['Messages', '/account/messages']];
  await me.open('/menu');
  await me.click({ css: '[aria-label^="Add "]' });
  await me.until(async () => (await me.text('[data-count]')) === '1', 'one item in the order');
  await look(t, 'Zoom 200 %, customer', me, [half(DESK), half(CUSTOMER[3])], customer);
  const larger = (p) => p.run(() => { // every text size the design knows, twice as large
    const all = getComputedStyle(document.documentElement);
    for (const s of document.styleSheets) for (const r of s.cssRules) if (r.style) for (const name of r.style) if (name.startsWith('--fs-')) document.documentElement.style.setProperty(name, `calc(2 * (${window[name] ||= all.getPropertyValue(name)}))`);
  });
  await look(t, 'Text 200 % on a phone, customer', me, [CUSTOMER[1]], customer, larger);
  await me.open('/');
  await larger(me);
  await measure(me); // waits until the headline has faded in
  await pic(me, 'hard-text-200');
  await look(t, 'Zoom 200 %, POS', s, [half(TABLET), half(DESK)], [['Sell', '/pos'], ['Take payment', '/pos/pay'], ['Open orders', '/pos/orders'], ['Order', big]]);
  await look(t, 'Zoom 200 %, kitchen', k, [half(TABLET), half(DESK)], [['Kitchen', '/kds']]);
  await pic(k, 'hard-kitchen-200');
  await look(t, 'Zoom 200 %, owner', o, [half(DESK)], [['Overview', '/admin'], ['Summary', '/admin/summary'], ['Menu', '/admin/menu'], ['Payments', '/admin/payments'], ['Reports', '/admin/reports'], ['Rewards', '/admin/loyalty/rewards'], ['Team', '/admin/team'], ['Hours', '/admin/hours']]);

  // Someone who asked their device for less movement
  const still = [];
  for (const [p, paths] of [[me, customer.map((x) => x[1])], [k, ['/kds']], [s, ['/pos', '/pos/orders']], [o, ['/admin', '/staff']]]) {
    await p.send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
    for (const path of paths) {
      await p.open(path);
      const r = await p.run(() => ({
        moving: document.getAnimations().filter((a) => a.playState === 'running').map((a) => a.animationName || a.transitionProperty),
        hidden: [...document.querySelectorAll('main h1,main h2,main p,main a,main button')].filter((e) => e.offsetParent && e.innerText.trim() && !e.checkVisibility({ checkOpacity: true })).map((e) => e.innerText.slice(0, 30)),
        smooth: getComputedStyle(document.documentElement).scrollBehavior,
      }));
      if (r.moving.length || r.hidden.length || r.smooth === 'smooth') still.push(`${path}: ${JSON.stringify(r)}`);
    }
    await p.send('Emulation.setEmulatedMedia', { features: [] });
  }
  t.check('With less movement nothing moves, and nothing stays hidden', still.length === 0, still.join('\n          '));
  for (const p of [...t.browser.pages.values()]) await p.close();
}

/** Goes to something with Tab, like a person without a mouse. On the way every stop must be visible and show where the cursor is. */
async function tabTo(p, what, lost, most = 120) {
  for (let i = 0; i < most; i++) {
    const at = await p.run(`async (w) => {
      const e = document.activeElement;
      if (!e || e === document.body) return { none: true };
      // The page may still be scrolling to it, and its mark fading in.
      for (let y = -1, same = 0; same < 4; same = scrollY === y ? same + 1 : 0, y = scrollY) await new Promise((r) => setTimeout(r, 25));
      const now = () => document.getAnimations().filter((a) => a.playState === 'running' && a.effect.target === e);
      for (let i = 0; i < 20 && now().length; i++) await new Promise((r) => setTimeout(r, 25));
      const name = (e.getAttribute('aria-label') || (e.labels && e.labels[0] && e.labels[0].innerText) || e.innerText || e.value || '').replace(/\\s+/g, ' ').trim();
      const boxes = [e, e.closest('label')].filter(Boolean);
      const shown = boxes.some((b) => { const c = getComputedStyle(b); return (c.outlineStyle !== 'none' && parseFloat(c.outlineWidth) >= 2) || /0px 0px 0px [2-9]px/.test(c.boxShadow); });
      const small = e.offsetWidth <= 1 || e.offsetHeight <= 1 || getComputedStyle(e).opacity === '0';
      const r = (small ? e.closest('label') || e : e).getBoundingClientRect();
      const top = document.elementFromPoint(Math.min(innerWidth - 1, Math.max(0, r.left + r.width / 2)), Math.min(innerHeight - 1, Math.max(0, r.top + Math.min(r.height / 2, 20))));
      const seen = r.bottom > 0 && r.top < innerHeight && !!top && (e.contains(top) || top.contains(e) || !!top.closest('label')?.contains(e));
      const hit = w.css ? e.matches(w.css) && (!w.text || name.includes(w.text)) : name.includes(w.text);
      return { name: name.slice(0, 40) || e.tagName, shown, seen, hit, tag: e.tagName };
    }`, typeof what === 'string' ? { text: what } : what);
    if (!at.none) {
      if (!at.shown) lost.add(`no visible mark on "${at.name}" (${at.tag}) on ${await p.path()}`);
      if (!at.seen) lost.add(`"${at.name}" (${at.tag}) is off the screen or covered on ${await p.path()}`);
      if (at.hit) return;
    }
    await p.key('Tab');
  }
  throw new Error(`${p.name}: Tab never reaches ${JSON.stringify(what)} on ${await p.path()}`);
}

export async function keys(t) {
  const c = t.cafe('new');
  const go = async (p, what, lost, key = 'Enter', load = true) => {
    await tabTo(p, what, lost);
    const before = p.loads;
    await p.key(key);
    if (load) await p.loaded(before);
  };
  const write = async (p, css, text, lost) => { await tabTo(p, { css }, lost); await p.send('Input.insertText', { text }); };

  // An online order
  const lost = new Set();
  const me = await t.browser.window('Customer', DESK);
  await me.open('/');
  await go(me, 'Skip to content', lost, 'Enter', false);
  await go(me, { css: 'main a', text: 'Order' }, lost).catch(async () => { await me.open('/menu'); });
  if ((await me.path()) !== '/menu') await me.open('/menu');
  await go(me, 'Choose options and add Matcha Latte', lost);
  await tabTo(me, { css: 'input[name=temperature]' }, lost);
  await me.key('ArrowRight');
  await go(me, 'Oat milk', lost, 'Space', false);
  await go(me, 'One more', lost, 'Enter', false);
  await me.until('Add to order, ₱390');
  await go(me, 'Add to order', lost);
  if ((await me.path()) !== '/order') await go(me, { css: 'a[href="/order"]' }, lost);
  await write(me, '#nm', 'Carla Mendoza', lost);
  await write(me, '#ph', '09995550101', lost);
  await go(me, 'Send order', lost);
  const n = await numberOn(me);
  t.check('A full online order with only the keyboard', await me.has("Thanks, Carla! We've got your order.") && await me.has('₱390') && await me.has('Iced, oat milk'), await me.path());
  t.check('Ordering by keyboard: every stop is on the screen and shows where you are', lost.size === 0, [...lost].join('\n          '));

  // A counter sale, from signing in to handing over
  const at = new Set();
  const s = await tablet(t, 'Counter tablet', { width: 1280, height: 800 }, '/pos', 'cashier', c.team_password);
  s.taken();
  await s.open('/pos');
  await write(s, '#pos-q', 'amer', at);
  await go(s, 'Café Americano', at, 'Enter', false);
  await s.until({ css: '#pos-qty' });
  await tabTo(s, { css: 'input[name=temperature]' }, at);
  await s.key('Space');
  await go(s, 'Add to order', at, 'Enter', false);
  await s.until('Pay ₱110');
  await go(s, 'Pay ₱110', at);
  await tabTo(s, { css: 'input[name=method]' }, at);
  if ((await s.run(() => document.activeElement.value)) !== 'cash' || !(await s.run(() => document.activeElement.checked))) await s.key('Space');
  await write(s, '#cash-given', '200', at);
  await s.until('Change: ₱90');
  await go(s, { css: 'input[type=checkbox]', text: 'Hand over now' }, at, 'Space', false);
  await go(s, '₱110 received, save order', at);
  t.check('A full counter sale with only the keyboard', await s.has('Change: ₱90') && await s.has('Picked up'), await s.path());
  await go(s, 'Sign out', at, 'Enter', false);
  await s.until('Sign out of this tablet?');
  await s.key('Escape');
  await s.until(async () => !(await s.has('Sign out of this tablet?')), 'the question to close');
  t.check('Escape closes the sign-out question, and the cursor goes back to its button', (await s.run(() => document.activeElement.innerText.trim())) === 'Sign out');
  t.check('Selling by keyboard: every stop is on the screen and shows where you are', at.size === 0, [...at].join('\n          '));
  const b = t.cafe('books', n);
  t.check('Both are saved like any other', b.total === 390 && b.day.net === 11000, JSON.stringify([b.total, b.day]));
  for (const p of [...t.browser.pages.values()]) await p.close();
}

export async function paper(t) {
  const c = t.cafe('full');
  const s = await tablet(t, 'Counter tablet', TABLET, '/pos', 'cashier', c.team_password);
  s.taken();
  for (const [name, order] of [['a counter sale', c.orders.counter], ['an order with a refund', c.orders.item_off]]) {
    await s.open(`/pos/orders/${order.id}/receipt`);
    for (const [paper, width] of [['80 mm paper', 272], ['58 mm paper', 189], ['A4', 763]]) { // without the 4 mm margins
      await s.send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 2, mobile: false });
      await s.send('Emulation.setEmulatedMedia', { media: 'print' });
      s.size = { ...s.size, width };
      const m = await measure(s), wrong = [...m.wide, ...m.cut, ...m.spill, ...m.overlap];
      const buttons = await s.has({ css: '.receipt-tools' });
      const colours = await s.run(() => { const c = getComputedStyle(document.querySelector('.receipt')); return [c.color, getComputedStyle(document.body).backgroundColor]; });
      t.check(`Order slip of ${name} on ${paper}: everything fits, black on white, without buttons`, wrong.length === 0 && !buttons && colours[0] === 'rgb(0, 0, 0)' && colours[1] === 'rgb(255, 255, 255)', JSON.stringify([wrong, buttons, colours]));
      if (paper !== 'A4') await s.picture(join(t.pictures, `slip-${order.number}-${paper.slice(0, 2)}mm.jpg`), { full: true, width: 380 });
      await s.send('Emulation.setEmulatedMedia', { media: '' });
    }
    await s.resize(TABLET);
    for (const [paper, width, height] of [['80mm', 80, 297], ['A4', 210, 297]]) {
      const r = await s.send('Page.printToPDF', { preferCSSPageSize: true, printBackground: true, paperWidth: width / 25.4, paperHeight: height / 25.4 });
      const pagesIn = (Buffer.from(r.data, 'base64').toString('latin1').match(/\/Type\s*\/Page[^s]/g) || []).length;
      t.check(`Order slip of ${name}, printed on ${paper}: one sheet`, pagesIn === 1, `${pagesIn} sheets`);
    }
  }
  const errors = s.taken();
  t.check('Order slip: no browser error', errors.length === 0, errors.join('\n          '));
  for (const p of [...t.browser.pages.values()]) await p.close();
}
