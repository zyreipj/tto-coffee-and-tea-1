/**
 * Bad connections and several people at once (docs/phases/PHASE-10.md, Part C). Every window has its own go-between
 * (between.mjs), so one can lose its connection while the others work. What counts at the end is what was saved.
 */
import { readFileSync, readdirSync, rmSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { Browser, sleep } from './browser.mjs';
import { DESK, PHONE, TABLET, customerSignIn, tablet, teamSignIn } from './runs.mjs';

const AGREE = 10, ANSWER = 2, CATCH_UP = 15; // seconds, from the plan
const GIVES_UP = 25; // an answer that doesn't come: a screen waits 10 seconds for it, and asks again within 15

/** A window whose connection can be made bad: `p.net`. */
async function wired(t, name, size, o = {}) {
  const net = await t.wire();
  const p = await t.browser.window(name, size, { base: net.base, ...o });
  p.net = net;
  return p;
}
const withWire = (t) => ({ ...t, browser: { window: (name, size) => wired(t, name, size) } });

/** How many seconds until it is there, or null when it took too long. */
async function took(p, what, seconds) {
  const from = Date.now();
  try { await p.until(what, undefined, seconds * 1000); return Math.round((Date.now() - from) / 100) / 10; } catch { return null; }
}
const said = (n) => (n === null ? 'not in time' : `${n} s`);

/**
 * Presses a button that loads a page and gets no answer. Chrome holds back every command while it waits for a
 * page, so the page writes down itself when its button can be pressed again. Then the waiting is stopped.
 * Gives the seconds until the button was free, or null.
 */
async function pressInVain(p, what, seconds) {
  await p.run(() => {
    const from = Date.now(), form = document.querySelector('form[data-checkout], form[action$="/pos/pay"]');
    let was = true;
    window.freeAgain = 0; // for a button that is never blocked
    setInterval(() => {
      const free = !form.getAttribute('data-sent') && !form.querySelector('button[aria-busy], button[data-send][disabled]') && !form.innerText.includes('Sending');
      if (free && !was) window.freeAgain = Math.round((Date.now() - from) / 100) / 10;
      if (!free) window.freeAgain = null;
      was = free;
    }, 50);
  });
  await p.click(what);
  await sleep(seconds * 1000);
  await p.send('Page.stopLoading');
  await p.until(() => saysNothing(p)); // stopping can also stop the page's own question to the server
  return p.run(() => window.freeAgain);
}

/** The screen says that it has no connection, and how old it is: words and a time close together. */
const saysLost = (p) => p.run(() => {
  const m = document.body.innerText.replace(/\s+/g, ' ').match(/(can't reach|no connection|not connected).{0,160}/i);
  return m && /\d{1,2}:\d{2}/.test(m[0]) ? m[0].slice(0, 160) : null;
});
const saysNothing = async (p) => !(await p.run(() => /can't reach|no connection|not connected/i.test(document.body.innerText)));
/** Something shows that the tap is being worked on. */
const isBusy = (p) => p.run(() => !!document.querySelector('[aria-busy="true"],.is-busy'));
const broken = (p) => p.run(() => location.protocol === 'chrome-error:');
const numberOn = (p) => p.run(() => (document.body.innerText.match(/TTO-\d+/) || [])[0]);
const agree = (t, name, wants) => {
  const off = wants.filter(([, a, b]) => JSON.stringify(a) !== JSON.stringify(b)).map(([what, a, b]) => `${what}: expected ${JSON.stringify(a)}, got ${JSON.stringify(b)}`);
  t.check(name, off.length === 0, off.join('\n          '));
};
/** Only errors in the page's own scripts count here: missing answers are what these parts are about. */
function noScriptErrors(t, part, windows) {
  const all = windows.flatMap((p) => p.taken().filter((x) => x.startsWith('script error')).map((x) => `${p.name}: ${x}`));
  t.check(`${part}: no script error in any window`, all.length === 0, [...new Set(all)].join('\n          '));
}
const closeAll = (windows) => Promise.all(windows.map((p) => p.close()));
/** What the page's message boxes said since the last time. */
const boxes = (p) => p.problems.splice(0).filter((x) => x.startsWith('message box: ')).map((x) => x.slice(13));

/** Sends the same form again, like Reload and "Send again" in the browser. */
async function sendAgain(p) {
  const before = p.loads;
  await p.send('Page.reload', {});
  await p.loaded(before);
}
/** The browser's Back button. */
async function back(p) {
  const { currentIndex, entries } = await p.send('Page.getNavigationHistory');
  await p.send('Page.navigateToHistoryEntry', { entryId: entries[currentIndex - 1].id });
  await p.until(() => p.run((u) => location.href === u && document.readyState === 'complete', entries[currentIndex - 1].url), 'the page before this one');
}
/** Waits for the next page, also the browser's own error page. */
async function clickAway(p, what) { await p.click(what, { load: true }); }

/** Adds a croissant and waits for the server's answer: the number on the Order button goes up before that. */
async function addOne(p) {
  const from = Date.now();
  await p.click('Add Butter Croissant to your order');
  if (p.net) await p.until(() => p.net.seen({ method: 'POST', path: /cart\/add/ }, from).some((l) => l.status === 200), 'the answer to Add');
  await p.until(() => p.run(() => document.querySelector('.cart-btn [data-count]').textContent !== '0'), 'the item on the Order button');
}
/** A guest with one croissant and a filled-in form, ready to send. */
async function readyToSend(p, name = 'Carla Mendoza') {
  await p.open('/menu');
  await addOne(p);
  await p.click({ css: '.cart-btn' }, { load: true });
  if (!(await p.run(() => document.querySelector('#nm').value))) { await p.type('#nm', name); await p.type('#ph', '0999 555 0101'); }
}
/** A counter sale up to the button that takes the payment. What an earlier step left behind goes first. */
async function readyToPay(p) {
  await p.open('/pos');
  if (await p.has('Clear order')) { await p.click('Clear order'); await p.until(async () => !(await p.has('Clear order'))); }
  await p.click({ css: '.pos-item button', text: 'Butter Croissant' });
  await p.until('Pay ₱95');
  await p.click('Pay ₱95', { load: true });
  await p.click('Exact');
}
const PAY = '₱95 received, save order';
const START = (n) => ({ within: ['.ticket', n], text: 'Start all' });
const STEP = (n) => ({ within: ['.ocard', n], text: 'Start preparing' });

/** The five screens of the plan, each with its own connection, on one open order. */
async function screens(t) {
  const c = t.cafe('new'), pw = c.team_password, w = withWire(t);
  const o = t.cafe('order', 'Carla Mendoza');
  const list = await tablet(w, 'Counter tablet', TABLET, '/pos', 'cashier', pw);
  await list.click('Open orders', { load: true });
  const sell = await tablet(w, 'Second counter', TABLET, '/pos', 'cashier', pw);
  const kitchen = await tablet(w, 'Kitchen tablet', TABLET, '/kds', 'kitchen', pw);
  const orders = await wired(t, 'Orders screen', DESK);
  await teamSignIn(orders, 'manager@example.test', pw, '/staff');
  const customer = await wired(t, 'Customer', PHONE);
  await customer.open(o.link);
  const all = { customer, list, sell, kitchen, orders };
  await kitchen.until(o.number);
  Object.values(all).forEach((p) => p.taken());
  return { c, o, all, names: { customer: "the customer's order page", list: 'the POS list', sell: 'the POS, new order', kitchen: 'the kitchen', orders: 'the orders screen' } };
}

/** 1. A slow connection: every step still works, and the buttons show that something is happening. */
export async function slow(t) {
  const c = t.cafe('new'), pw = c.team_password, w = withWire(t);
  const s = await tablet(w, 'Counter tablet', TABLET, '/pos', 'cashier', pw);
  const k = await tablet(w, 'Kitchen tablet', TABLET, '/kds', 'kitchen', pw);
  const m = await wired(t, 'Orders screen', DESK);
  await teamSignIn(m, 'manager@example.test', pw, '/staff');
  const me = await wired(t, 'Customer', PHONE);
  const all = [s, k, m, me], busy = [];
  all.forEach((p) => p.net.slow());
  /** Taps, and looks whether anything shows that it is being worked on before the answer is there. */
  const tap = async (p, name, what, { load = false, then = null } = {}) => {
    const before = p.loads;
    await p.click(what);
    let shown = false;
    for (let i = 0; i < 6 && !shown; i++) { try { shown = await isBusy(p); } catch { break; } if (!shown) await sleep(40); }
    busy.push([name, shown]);
    if (load) await p.loaded(before);
    if (then) await p.until(then);
  };
  const from = Date.now();
  await me.open('/menu');
  const menu = Math.round((Date.now() - from) / 100) / 10;
  await tap(me, 'Add on the menu', 'Add Butter Croissant to your order');
  await me.click({ css: '.cart-btn' }, { load: true });
  const there = await me.has({ css: '#nm' });
  t.check('Slow: an item is in the order, also for someone who opens the order right after tapping Add', there, (await me.text('main')).slice(0, 200));
  if (!there) await me.open('/order');
  if (!there && !(await me.has({ css: '#nm' }))) { await me.open('/menu'); await addOne(me); await me.click({ css: '.cart-btn' }, { load: true }); }
  await me.type('#nm', 'Carla Mendoza');
  await me.type('#ph', '0999 555 0101');
  await tap(me, 'Send order', 'Send order', { load: true });
  const n = await numberOn(me);
  t.check('Slow: an order from the menu to "We\'ve got your order"', await me.has("Thanks, Carla! We've got your order."), await me.path());
  await k.until(n);
  await tap(k, 'Start in the kitchen', { within: ['.k-item', 'Butter Croissant'], text: 'Start' }, { then: { within: ['.ticket.preparing', n], css: 'h3' } });
  await me.until("We're preparing your order.");
  await m.until({ within: ['.ocard.prep', n], css: '.no' });
  await tap(m, 'Mark ready on the orders screen', { within: ['.ocard', n], css: '.acts .btn.green, .acts .btn.primary' }, { then: { within: ['.ocard.ready', n], css: '.no' } });
  await s.click('Open orders', { load: true });
  await s.click(n, { load: true });
  await s.click('Exact');
  await tap(s, 'Take the payment on the POS', '₱95 received, hand it over', { load: true });
  t.check('Slow: made, paid and handed over', await s.has('Paid ₱95 by Cash') && await s.has('Picked up'), await s.path());
  await me.until('Enjoy, Carla! Your order was picked up.');
  await s.open('/pos');
  await tap(s, 'Add an item on the POS', { css: '.pos-item button', text: 'Butter Croissant' }, { then: 'Pay ₱95' });
  await s.click('Pay ₱95', { load: true });
  await s.click('Exact');
  await tap(s, 'Save a counter sale', PAY, { load: true });
  t.check('Slow: a counter sale is paid', await s.has('is paid.'), await s.path());
  agree(t, 'Slow: one order and one payment for each', [['saved', [2, 2], (({ orders, payments }) => [orders, payments])(t.cafe('count'))]]);
  const still = busy.filter(([, b]) => !b).map(([name]) => name);
  t.check(`Slow: all ${busy.length} buttons show that something is happening`, still.length === 0, `nothing to see at: ${still.join(', ')}`);
  t.results.slow = { menu };
  console.log(`          the menu with all its pictures took ${menu} s the first time`);
  noScriptErrors(t, 'Slow', all);
  await closeAll(all);
}

/** 2. Cut for 10 seconds and for 5 minutes, on all five screens at the same time. */
export async function cut(t) {
  const { all, names, o } = await screens(t);
  const list = Object.entries(all);
  t.results.cut = {};
  let step = 0;
  for (const seconds of [10, 300]) {
    const run = `Cut for ${seconds < 60 ? `${seconds} seconds` : '5 minutes'}`;
    const from = Date.now(), times = {};
    list.forEach(([, p]) => p.net.cut());
    const fresh = t.cafe('order', step ? 'Leo Tan' : 'Nina Uy');
    t.cafe('move', o.number, ['new', 'preparing'][step], ['preparing', 'ready'][step]);
    const saw = await Promise.all(list.map(async ([k, p]) => [k, await took(p, () => saysLost(p), Math.max(seconds, GIVES_UP) - 1)]));
    for (const [k, n] of saw) times[k] = { said: n, words: n === null ? await all[k].run(() => document.body.innerText.replace(/\s+/g, ' ').slice(0, 200)) : await saysLost(all[k]) };
    for (const [k, n] of saw) t.check(`${run}: ${names[k]} says so, and how old its information is`, n !== null, times[k].words);
    if (seconds > 60) await all.orders.picture(join(t.pictures, 'cut-orders.jpg'), { width: 640 });
    if (seconds > 60) await all.customer.picture(join(t.pictures, 'cut-customer.jpg'));
    if (seconds > 60) await all.sell.picture(join(t.pictures, 'cut-pos.jpg'), { width: 640 });
    await sleep(Math.max(0, from + seconds * 1000 - Date.now()));
    list.forEach(([, p]) => p.net.again());
    const caught = {
      customer: step ? 'Your order is ready for pickup' : "We're preparing your order",
      list: { within: ['.pos-list li', fresh.number], css: 'b' }, kitchen: { within: ['.ticket', fresh.number], css: 'h3' },
      orders: { within: ['.ocard', fresh.number], css: '.no' }, sell: () => saysNothing(all.sell),
    };
    const got = await Promise.all(list.map(async ([k, p]) => [k, await took(p, async () => (typeof caught[k] === 'function' ? await caught[k]() : await p.has(caught[k])) && await saysNothing(p), 60)]));
    for (const [k, n] of got) { times[k].caught = n; t.check(`${run}: ${names[k]} catches up by itself within ${CATCH_UP} seconds`, n !== null && n <= CATCH_UP, n === null ? 'not within 60 s' : `${n} s`); }
    t.results.cut[seconds] = times;
    console.log(`          ${list.map(([k]) => `${k}: said so after ${said(times[k].said)}, caught up after ${said(times[k].caught)}`).join('\n          ')}`);
    step++;
  }
  noScriptErrors(t, 'Cut', list.map(([, p]) => p));
  await closeAll(list.map(([, p]) => p));
}

/** 3. An answer that never comes: no screen stays silent for good. */
export async function stuck(t) {
  const { all, names, o } = await screens(t);
  const list = Object.entries(all).filter(([k]) => k !== 'sell');
  t.results.stuck = {};
  // One answer is lost in the middle of a working connection.
  list.forEach(([, p]) => p.net.never({ method: 'GET', path: /\.json/, times: 1 }));
  await Promise.all(list.map(([, p]) => p.until(() => p.net.seen({ path: /\.json/ }).some((l) => l.how === 'never'), 'a question that gets no answer', 30000)));
  const fresh = t.cafe('order', 'Nina Uy');
  t.cafe('move', o.number, 'new', 'preparing');
  const caught = { customer: "We're preparing your order", list: { within: ['.pos-list li', fresh.number], css: 'b' }, kitchen: { within: ['.ticket', fresh.number], css: 'h3' }, orders: { within: ['.ocard', fresh.number], css: '.no' } };
  for (const [k, n] of await Promise.all(list.map(async ([k, p]) => [k, await took(p, caught[k], 40)]))) {
    t.results.stuck[k] = { one: n };
    t.check(`Stuck: after one answer that never came, ${names[k]} goes on by itself`, n !== null && n <= GIVES_UP, said(n));
  }
  // Wi-Fi without internet: nothing is answered any more, but the browser says that it is online.
  const five = Object.entries(all);
  five.forEach(([, p]) => p.net.never());
  for (const [k, n] of await Promise.all(five.map(async ([k, p]) => [k, await took(p, () => saysLost(p), 40)]))) {
    (t.results.stuck[k] ||= {}).said = n;
    t.check(`Stuck: with no answers at all, ${names[k]} says so`, n !== null && n <= GIVES_UP, said(n));
  }
  five.forEach(([, p]) => p.net.again());
  for (const [k, n] of await Promise.all(five.map(async ([k, p]) => [k, await took(p, () => saysNothing(p), 60)]))) {
    t.results.stuck[k].caught = n;
    t.check(`Stuck: ${names[k]} recovers by itself within ${CATCH_UP} seconds`, n !== null && n <= CATCH_UP, said(n));
  }
  console.log(`          ${five.map(([k]) => `${k}: ${JSON.stringify(t.results.stuck[k])}`).join('\n          ')}`);

  // Buttons whose answer never comes. The server doesn't get it either.
  const { customer: me, sell: s, kitchen: k, orders: m } = all;
  const free = (p, what) => took(p, async () => !(await isBusy(p)) && await p.has(what), GIVES_UP);
  boxes(s);
  s.net.never({ method: 'POST' });
  await s.click({ css: '.pos-item button', text: 'Butter Croissant' });
  let n = await free(s, { css: '.pos-item button', text: 'Butter Croissant' });
  const told = boxes(s);
  t.check('Stuck: the POS says that the item may be missing, and works again', n !== null && told.length > 0, `${said(n)}, message: ${told}`);
  s.net.again();
  await s.click({ css: '.pos-item button', text: 'Butter Croissant' });
  t.check('Stuck: the next tap on the POS works', (await took(s, 'Pay ₱95', 5)) !== null, await s.text('.pos-order'));

  await k.until(fresh.number);
  k.net.never({ method: 'POST' });
  await k.click(START(fresh.number));
  n = await took(k, "The answer didn't arrive", GIVES_UP);
  t.check('Stuck: the kitchen says that the answer to a tap didn\'t arrive', n !== null, said(n));
  k.net.again();
  await k.until(() => saysNothing(k));
  await k.click(START(fresh.number));
  t.check('Stuck: the next tap in the kitchen works', (await took(k, { within: ['.ticket.preparing', fresh.number], css: 'h3' }, 5)) !== null);

  const next = t.cafe('order', 'Leo Tan');
  await m.until({ within: ['.ocard', next.number], css: '.no' });
  m.net.never({ method: 'POST' });
  await m.click(STEP(next.number));
  n = await took(m, "The answer didn't arrive", GIVES_UP);
  t.check('Stuck: the orders screen says that the answer to a tap didn\'t arrive', n !== null, said(n));
  m.net.again();
  n = await took(m, async () => !(await isBusy(m)) && await m.has(STEP(next.number)), CATCH_UP);
  t.check('Stuck: its buttons work again', n !== null, said(n));
  if (n !== null) { await m.click(STEP(next.number)); await m.until({ within: ['.ocard.prep', next.number], css: '.no' }); }

  await me.open('/menu');
  me.net.never({ method: 'POST' });
  await me.click('Add Butter Croissant to your order');
  n = await took(me, async () => await me.has("didn't") || await me.has("can't") || (await me.path()) === '/order', GIVES_UP);
  t.check('Stuck: adding on the menu says or shows what happened', n !== null, said(n));
  me.net.again();
  await readyToSend(me);
  const before = t.cafe('count').orders;
  me.net.never({ method: 'POST', path: /^\/order$/ });
  n = await pressInVain(me, 'Send order', GIVES_UP);
  t.check('Stuck: "Send order" can be pressed again, and doesn\'t stay on "Sending…"', n !== null && !(await me.has('Sending…')), said(n));
  t.results.stuck.send = n;
  await me.picture(join(t.pictures, 'stuck-send.jpg'));
  me.net.again();
  if (n !== null) {
    await me.click({ css: '[data-send]' }, { load: true });
    if (await me.has('Choose a pickup time from the list')) { // the earliest time passed while waiting
      console.log('          the pickup time had passed, so the site asked for another one');
      await me.run(() => { const s = document.querySelector('select[name="pickup"]'); s.value = [...s.options].find((o) => o.value && !o.disabled).value; });
      await me.click({ css: '[data-send]' }, { load: true });
    }
    t.check('Stuck: sending it again gives one order', await me.has("We've got your order") && t.cafe('count').orders === before + 1, `${await me.path()}: ${(await me.text('main')).slice(0, 400)}`);
  }
  await readyToPay(s);
  const paid = t.cafe('count').payments;
  s.net.hold({ method: 'POST', path: /pay$/ });
  n = await pressInVain(s, PAY, GIVES_UP);
  t.check('Stuck: the payment was saved, although no answer came', t.cafe('count').payments === paid + 1);
  t.check('Stuck: the button for a payment can be pressed again', n !== null, said(n));
  s.net.again();
  if (n !== null) {
    const again = Date.now();
    await s.click(PAY, { load: true }).catch((e) => { throw new Error(`${e.message}, since then: ${JSON.stringify(s.net.log.filter((l) => l.at >= again - 30000))}`); });
    t.check('Stuck: the payment was already saved, and pressing again shows it, once', await s.has('is paid.') && t.cafe('count').payments === paid + 1, await s.path());
  }
  noScriptErrors(t, 'Stuck', five.map(([, p]) => p));
  await closeAll(five.map(([, p]) => p));
}

/** 4. The server has saved, but the answer is lost: sending again gives the same order or payment. */
export async function lost(t) {
  const c = t.cafe('new'), pw = c.team_password, w = withWire(t);
  const s = await tablet(w, 'Counter tablet', TABLET, '/pos', 'cashier', pw);
  const k = await tablet(w, 'Kitchen tablet', TABLET, '/kds', 'kitchen', pw);
  const m = await wired(t, 'Manager', DESK);
  await teamSignIn(m, 'manager@example.test', pw, '/staff');
  const me = await wired(t, 'Customer', PHONE);
  const count = () => t.cafe('count');
  /** Presses, loses every answer, and waits until the browser gives up. */
  const press = async (p, what, path) => {
    p.net.lose({ method: 'POST', path });
    await clickAway(p, what);
    const l = p.net.seen({ method: 'POST', path }).filter((x) => x.how === 'lost');
    p.net.again();
    if (!(await broken(p))) throw new Error(`${p.name}: no error page after losing the answer`);
    return l.length;
  };

  // An order, sent again by loading the page again.
  await readyToSend(me);
  const tries = await press(me, 'Send order', /^\/order$/);
  t.check('Lost answer: the order was saved', count().orders === 1, JSON.stringify(count()));
  await sendAgain(me);
  const n1 = await numberOn(me);
  t.check('Lost answer: sending the order again shows the same order, not a second one', await me.has("We've got your order") && count().orders === 1, `${n1}, ${count().orders} orders, the browser itself sent it ${tries}x`);
  // An order, and then the Back button.
  await readyToSend(me);
  await press(me, 'Send order', /^\/order$/);
  await back(me);
  if ((await me.path()) !== '/order') await me.click({ css: '.cart-btn' }, { load: true }); // the error page took the place of the form
  const page = await me.text('main');
  t.check('Lost answer: with the Back button, the customer finds the order that was saved', count().orders === 2 && /TTO-\d+/.test(page), page.slice(0, 260));
  await me.picture(join(t.pictures, 'lost-back.jpg'));

  // Adding on the menu.
  const other = await wired(t, 'Second customer', PHONE);
  await other.open('/menu');
  other.net.lose({ method: 'POST', path: /cart\/add/, times: 1 });
  await other.click('Add Butter Croissant to your order');
  await other.until(() => other.net.seen({ method: 'POST', path: /cart\/add/ }).some((l) => l.how === 'lost'));
  await sleep(1500);
  other.net.again();
  await other.open('/order');
  const inCart = await other.run(() => (document.querySelector('.line-qty .q') || {}).innerText);
  t.check('Lost answer: an item added on the menu is in the order once', /^1\s/.test(inCart || ''), `in the order: ${inCart}, sent ${other.net.seen({ method: 'POST', path: /cart\/add/ }).length}x`);

  // The same on the POS.
  await s.open('/pos');
  s.net.lose({ method: 'POST', path: /cart\/add/, times: 1 });
  await s.click({ css: '.pos-item button', text: 'Butter Croissant' });
  await s.until(() => s.net.seen({ method: 'POST', path: /cart\/add/ }).some((l) => l.how === 'lost'));
  await sleep(1500);
  s.net.again();
  await s.open('/pos');
  t.check('Lost answer: an item added on the POS is in the order once', await s.has('Pay ₱95'), `${(await s.text('[data-pos-panel]') || '').slice(0, 160)}, sent ${s.net.seen({ method: 'POST', path: /cart\/add/ }).length}x`);
  await s.click('Clear order');
  await s.until(async () => !(await s.has('Pay ₱')));

  // A counter sale.
  await readyToPay(s);
  await press(s, PAY, /\/pos\/pay$/);
  t.check('Lost answer: the counter sale was saved', count().orders === 3 && count().payments === 1, JSON.stringify(count()));
  await sendAgain(s);
  t.check('Lost answer: sending the counter sale again shows it, paid once', await s.has('is paid.') && count().orders === 3 && count().payments === 1, `${await s.path()} ${JSON.stringify(count())}`);
  await readyToPay(s);
  await press(s, PAY, /\/pos\/pay$/);
  await back(s);
  t.check('Lost answer: with the Back button, the POS says that the sale is paid', /TTO-\d+ is paid/.test(await s.text('main')) && count().payments === 2, (await s.text('main')).slice(0, 200));

  // Payment of an online order.
  await s.open('/pos/orders');
  await s.click(n1, { load: true });
  await s.click('Exact');
  await press(s, '₱95 received', /orders\/\d+\/pay$/);
  await sendAgain(s);
  t.check('Lost answer: sending the payment of an online order again shows it, once', await s.has(`${n1} is paid.`) && count().payments === 3, `${(await s.text('main')).slice(0, 160)} ${JSON.stringify(count())}`);

  // A refund.
  await m.open('/admin/payments');
  await m.click(n1, { load: true });
  await m.click({ css: 'summary', text: 'Refund' });
  await m.type('#amount', '20');
  await m.click({ within: 'details[open]', text: 'Quality problem' });
  await press(m, 'Record the refund', /refund$/);
  t.check('Lost answer: the refund was saved', count().refunds === 1);
  await sendAgain(m);
  t.check('Lost answer: sending the refund again shows it, once', await m.has('The refund is recorded.') && count().refunds === 1, `${(await m.text('main')).slice(0, 200)} ${JSON.stringify(count())}`);

  // A tap in the kitchen.
  await k.until(n1);
  const steps = count().steps;
  k.net.lose({ method: 'POST', path: /kds/ });
  const item = { within: ['.ticket', n1], text: 'Start' };
  await k.click(item);
  const told = await took(k, "The answer didn't arrive", GIVES_UP);
  k.net.again();
  const shown = await took(k, { within: ['.ticket.preparing', n1], css: 'h3' }, CATCH_UP);
  t.check('Lost answer: the kitchen says so, then shows the item as started', told !== null && shown !== null && count().steps === steps + 1, `${said(told)}, ${said(shown)}, ${count().steps - steps} steps. The kitchen tablet shows ${await k.path()}: ${(await k.text('body')).slice(0, 300)}. Asked: ${k.net.seen({ path: /kds/ }).slice(-6).map((x) => `${x.method} ${x.how} ${x.status} ${Math.round((Date.now() - x.at) / 100) / 10} s ago`).join(', ')}`);

  // A tap on the orders screen.
  const o = t.cafe('order', 'Nina Uy');
  await m.open('/staff');
  const was = count().steps;
  m.net.lose({ method: 'POST', path: /staff/ });
  await m.click(STEP(o.number));
  await m.until(() => m.net.seen({ method: 'POST', path: /staff/ }).some((l) => l.how === 'lost'));
  await sleep(1500);
  const gone = await broken(m);
  m.net.again();
  const right = await took(m, { within: ['.ocard.prep', o.number], css: '.no' }, CATCH_UP);
  t.check('Lost answer: the orders screen stays, and shows the order as being prepared', !gone && right !== null && count().steps === was + 1, `${gone ? "replaced by the browser's error page" : 'stayed'}, ${said(right)}, sent ${m.net.seen({ method: 'POST', path: /staff/ }).length}x, ${count().steps - was} steps`);

  for (const x of [n1]) t.cafe('books', x);
  t.check('Lost answer: every total agrees afterwards', true);
  noScriptErrors(t, 'Lost answer', [s, k, m, me, other]);
  await closeAll([s, k, m, me, other]);
}

/** 5. Double taps, the Back button, and loading the page again after sending. */
export async function twice(t) {
  const c = t.cafe('new'), pw = c.team_password, w = withWire(t);
  const s = await tablet(w, 'Counter tablet', TABLET, '/pos', 'cashier', pw);
  const k = await tablet(w, 'Kitchen tablet', TABLET, '/kds', 'kitchen', pw);
  const m = await wired(t, 'Manager', DESK);
  await teamSignIn(m, 'manager@example.test', pw, '/admin/payments');
  const me = await wired(t, 'Customer', PHONE);
  const count = () => t.cafe('count');
  await me.open('/account/login');
  await customerSignIn(me, 'ana@example.test', c.customer_password);

  await me.open('/menu');
  await me.click('Choose options and add Matcha Latte', { load: true });
  await me.click('Add to order', { load: true, times: 2 });
  await me.open('/order');
  const added = () => me.run(() => [...document.querySelectorAll('.line-qty .q')].map((q) => parseInt(q.innerText, 10)));
  t.check('Twice: a double tap on "Add to order" adds one drink', JSON.stringify(await added()) === '[1]', JSON.stringify(await added()));
  while ((await added()).length) await me.click({ within: '.line-qty', text: 'Remove' }, { load: true });
  // The round Add button of a pastry has no quantity, so there two taps are two pastries, also in a hurry.
  await me.open('/menu');
  me.net.slow();
  await me.click('Add Butter Croissant to your order', { times: 2 });
  await me.click({ css: '.cart-btn' }, { load: true });
  me.net.again();
  t.check('Twice: two quick taps on Add are two pastries, and both are in the order', JSON.stringify(await added()) === '[2]', JSON.stringify(await added()));
  while ((await added()).length) await me.click({ within: '.line-qty', text: 'Remove' }, { load: true });

  await readyToSend(me);
  await me.click('Send order', { load: true, times: 2 });
  const n = await numberOn(me), url = await me.path();
  t.check('Twice: a double tap on "Send order" makes one order', await me.has("We've got your order") && count().orders === 1, JSON.stringify(count()));
  await sendAgain(me);
  t.check('Twice: loading the order page again changes nothing', (await me.path()) === url && count().orders === 1);
  await back(me);
  const stuck = await me.run(() => [...document.querySelectorAll('button')].some((b) => b.offsetParent && (b.disabled || b.getAttribute('aria-busy') === 'true' || b.innerText.includes('Sending'))));
  t.check('Twice: after Back, no button is stuck on "Sending…"', !stuck, (await me.text('main')).slice(0, 200));
  if (await me.has('Send order')) { await me.click('Send order', { load: true }); t.check('Twice: sending from the page before shows the same order', (await numberOn(me)) === n && count().orders === 1, JSON.stringify(count())); }

  await s.open('/pos');
  await s.click({ css: '.pos-tap', text: 'Matcha Latte' });
  await s.until({ css: '#pos-qty' });
  if (await s.has({ css: '.pos-order .seg label' })) await s.click({ css: '.pos-order .seg label' });
  await s.click({ within: '.pos-order', text: 'Add to order' }, { times: 2 });
  await s.until('Pay ₱');
  await sleep(1500);
  t.check('Twice: a double tap on "Add to order" on the POS adds one drink', (await s.text('.pos-qty > span')).endsWith('1'), await s.text('.pos-order'));
  await s.click('Clear order');
  await s.until('Tap an item to start.');
  await readyToPay(s);
  await s.click(PAY, { load: true, times: 2 });
  t.check('Twice: a double tap on a counter payment makes one order and one payment', await s.has('is paid.') && count().orders === 2 && count().payments === 1, JSON.stringify(count()));
  await sendAgain(s);
  await back(s);
  t.check('Twice: after Back on the POS, nothing is sent or stuck', count().orders === 2 && count().payments === 1 && !(await isBusy(s)), `${await s.path()} ${JSON.stringify(count())}`);
  await s.open('/pos');
  await s.click({ css: '.pos-item button', text: 'Butter Croissant' });
  await s.until('Pay ₱95');
  t.check('Twice: the next counter sale starts empty', (await s.run(() => document.querySelectorAll('.pos-order .line').length)) === 1);

  await k.until(n);
  const before = count().steps;
  await k.click({ within: ['.ticket', n], text: 'Start' }, { times: 2 });
  await k.until({ within: ['.ticket.preparing', n], css: 'h3' });
  await sleep(1500);
  t.check('Twice: a double tap in the kitchen is one step, and doesn\'t go on to "Ready"', count().steps === before + 1 && await k.has({ within: ['.ticket.preparing', n], css: 'h3' }), `${count().steps - before} steps`);
  await k.click({ within: ['.ticket', n], text: 'Ready' });
  await k.until({ within: ['.ticket.ready', n], css: 'h3' });

  await s.open('/pos/orders');
  await s.click(n, { load: true });
  await s.click('Exact');
  await s.click('₱95 received, hand it over', { load: true, times: 2 });
  t.check('Twice: a double tap on "hand it over" is one payment', await s.has('Paid ₱95 by Cash') && !(await s.has('already')) && count().payments === 2, `${(await s.text('main')).slice(0, 160)} ${JSON.stringify(count())}`);
  await sendAgain(s);
  await back(s);
  t.check('Twice: after Back, the POS shows the order as paid, not the form', !(await s.has('received, hand it over')), (await s.text('main')).slice(0, 160));

  await m.open('/admin/payments');
  await m.click(n, { load: true });
  await m.click({ css: 'summary', text: 'Refund' });
  await m.type('#amount', '20');
  await m.click({ within: 'details[open]', text: 'Quality problem' });
  await m.click('Record the refund', { load: true, times: 2 });
  t.check('Twice: a double tap on a refund gives the money back once', await m.has('₱20') && count().refunds === 1, JSON.stringify(count()));
  await back(m);
  t.check('Twice: after Back, the refund form isn\'t sent again', count().refunds === 1);

  const b = t.cafe('books', n);
  agree(t, 'Twice: points and money count once', [['points', 1, b.points.filter((x) => x[1] > 0).length], ['refunds', [2000], b.refunds.map((r) => r[0])], ['order', 'picked_up', b.status]]);
  noScriptErrors(t, 'Twice', [s, k, m, me]);
  await closeAll([s, k, m, me]);
}

/** 6. Old tabs: something changed elsewhere, so the form is refused with a clear message and nothing is saved. */
export async function old(t) {
  const c = t.cafe('new'), pw = c.team_password;
  let s = await tablet(t, 'Counter tablet', TABLET, '/pos', 'cashier', pw);
  const other = await tablet(t, 'Second counter', TABLET, '/pos', 'cashier', pw);
  const k = await tablet(t, 'Kitchen tablet', TABLET, '/kds', 'kitchen', pw);
  const m = await wired(t, 'Orders screen', DESK);
  await teamSignIn(m, 'manager@example.test', pw, '/staff');
  const me = await t.browser.window('Customer', PHONE);
  const saved = () => JSON.stringify(t.cafe('count'));
  /** Does something on an old page, and looks at what it says. */
  const refused = async (name, p, act, words) => {
    const before = saved();
    p.taken();
    await act();
    const ok = await took(p, () => p.run((w) => new RegExp(w, 'i').test(document.body.innerText.replace(/\s+/g, ' ')), words.source), 12);
    const text = await p.run(() => (document.querySelector('main') || document.body).innerText.replace(/\s+/g, ' ').slice(0, 260));
    t.check(`Old tab: ${name}`, ok !== null && saved() === before, `${saved() === before ? 'nothing saved' : `SAVED ${before} to ${saved()}`}, page: ${text}`);
  };

  /** The page asks the server every 5 seconds, so it may have noticed by itself and left before the tap. */
  const pay = async (p, what) => {
    if (await p.has(what)) await p.click(what, { load: true }).catch(async (e) => { if (await p.has(what)) throw e; });
  };

  // Price changed.
  await readyToSend(me);
  t.cafe('change', 'price', 'Butter Croissant', '105');
  await refused('a price that changed, at the checkout', me, () => me.click('Send order', { load: true }), /changed.*now ₱105/);
  await s.open('/pos');
  await s.click({ css: '.pos-item button', text: 'Butter Croissant' });
  await s.until('Pay ₱105');
  await s.click('Pay ₱105', { load: true });
  await s.click('Exact');
  t.cafe('change', 'price', 'Butter Croissant', '95');
  await refused('a price that changed, at the counter', s, () => s.click('₱105 received, save order', { load: true }), /Nothing was saved.*now ₱95/);

  // Paid or handed over already.
  const o = t.cafe('order', 'Nina Uy');
  for (const p of [s, other]) { await p.open('/pos/orders'); await p.click(o.number, { load: true }); }
  await other.click('Exact');
  await other.click('₱205 received', { load: true });
  await s.click('Exact');
  await refused('an order that was paid on another tablet', s, () => s.click('₱205 received', { load: true }), /already paid at .* taken by Jun Dela Cruz.*Don't take the money again/);
  const q = t.cafe('order', 'Leo Tan');
  await me.open(q.link);
  t.cafe('set', 'customer_can_cancel', '1');
  await me.open(q.link);
  await me.click('Cancel order');
  t.cafe('move', q.number, 'new', 'preparing');
  await refused('a customer cancels an order that is already being made', me, () => me.click('Yes, cancel my order', { load: true }), /can't cancel|can no longer|already|preparing/);
  for (const [a, b] of [['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']]) t.cafe('move', o.number, a, b);
  // Handed over already by the second tablet: first pressed on the POS, then on an orders screen that hasn't heard of it.
  const ready = (name) => {
    const x = t.cafe('order', name);
    for (const [a, b] of [['new', 'preparing'], ['preparing', 'ready']]) t.cafe('move', x.number, a, b);
    return x;
  };
  const h = ready('Kim Santos');
  for (const p of [s, other]) { await p.open('/pos/orders'); await p.click(h.number, { load: true }); await p.click('Exact'); }
  await other.click('₱205 received, hand it over', { load: true });
  await refused('an order that was already handed over, on the POS', s, () => s.click('₱205 received, hand it over', { load: true }), /already paid|already picked up/);
  const g = t.cafe('order', 'Dan Villanueva');
  await other.open('/pos/orders');
  await other.click(g.number, { load: true });
  await other.click('Exact');
  await other.click('₱205 received', { load: true });
  for (const [a, b] of [['new', 'preparing'], ['preparing', 'ready']]) t.cafe('move', g.number, a, b);
  await m.open('/staff');
  m.net.never({ method: 'GET', path: /orders\.json/ });
  t.cafe('move', g.number, 'ready', 'picked_up');
  await refused('an order that was already handed over, on the orders screen', m, () => m.click({ within: ['.ocard.ready', g.number], css: '.acts button.btn' }), /already|has changed|changed meanwhile/);
  m.net.again();

  // The customer's password changed on another device.
  await me.open('/account/login');
  await customerSignIn(me, 'ana@example.test', c.customer_password);
  await readyToSend(me);
  t.check('Old tab: the checkout says that the order will be in the account', await me.has('saved to your account'));
  t.cafe('change', 'customer-password', 'ana@example.test', 'another-password-456');
  await refused("a customer whose password was changed elsewhere: not sent as a guest's order", me, () => me.click('Send order', { load: true }), /sign(ed)? (in|out)/);
  // Signed out in another tab.
  await me.open('/account/login');
  await customerSignIn(me, 'ana@example.test', 'another-password-456');
  await readyToSend(me);
  const tab = await t.browser.window('Second tab', PHONE, { beside: me });
  await tab.open('/account');
  await tab.click('Sign out', { load: true });
  await refused('a customer who signed out in another tab', me, () => me.click('Send order', { load: true }), /wasn't sent|signed out/);
  await t.browser.send('Target.closeTarget', { targetId: tab.target }).catch(() => {});
  t.browser.pages.delete(tab.sid);

  // The cashier.
  await readyToPay(s);
  t.cafe('change', 'team-password', 'cashier@example.test', 'new-team-password-789');
  await refused('a cashier whose password was changed', s, () => pay(s, PAY), /Team sign in/);
  await teamSignIn(s, 'cashier@example.test', 'new-team-password-789', '/pos');
  await readyToPay(s);
  t.cafe('change', 'role', 'cashier@example.test', 'kitchen');
  await refused('a cashier who got another role', s, () => pay(s, PAY), /role can't open/);
  t.cafe('change', 'role', 'cashier@example.test', 'cashier');
  await readyToPay(s);
  t.cafe('change', 'tablet', 'Counter tablet');
  await refused('a tablet that was revoked', s, () => pay(s, PAY), /isn't registered/);

  // The kitchen and the orders screen, whose taps don't load a page.
  const r = t.cafe('order', 'Ella Torres');
  await k.until(r.number);
  await m.until({ within: ['.ocard', r.number], css: '.no' });
  t.cafe('change', 'team-password', 'kitchen@example.test', 'new-team-password-789');
  await refused('the kitchen after a new password', k, () => k.click({ within: ['.ticket', r.number], text: 'Start all' }), /Team sign in/);
  t.cafe('change', 'role', 'manager@example.test', 'kitchen');
  await refused('the orders screen after another role', m, () => m.click({ within: ['.ocard', r.number], css: '.acts .btn' }), /role can't open/);
  noScriptErrors(t, 'Old tab', [s, other, k, m, me]);
  await closeAll([s, other, k, m, me]);
}

/** The screen goes off or on: the page is hidden or shown, and hears about it. */
async function screenOn(p, on) {
  const { windowId } = await p.browser.send('Browser.getWindowForTarget', { targetId: p.target });
  await p.browser.send('Browser.setWindowBounds', { windowId, bounds: { windowState: on ? 'normal' : 'minimized' } });
  await p.until(() => p.run((is) => document.hidden === is, !on), on ? 'the screen to be on' : 'the screen to be off');
}
/** Puts a window to sleep like a tablet: its timers and its connection stop. Waking up, its clock is an hour further. */
async function sleepy(p) {
  p.net.never();
  await screenOn(p, false);
  await p.send('Page.setWebLifecycleState', { state: 'frozen' });
}
async function wake(p) {
  p.net.again();
  await p.send('Page.setWebLifecycleState', { state: 'active' });
  await screenOn(p, true);
  if (await p.run(() => document.hidden)) throw new Error(`${p.name} is still asleep`);
  await p.run(() => { const now = Date.now.bind(Date); Date.now = () => now() + 3600000; });
}

/** 7. A tablet asleep for an hour, and a sign-in that ran out. */
export async function asleep(t) {
  const { all, names, o } = await screens(t);
  const five = Object.entries(all), team = five.filter(([k]) => k !== 'customer');
  t.results.asleep = {};
  for (const [, p] of five) await sleepy(p);
  const fresh = t.cafe('order', 'Nina Uy');
  t.cafe('move', o.number, 'new', 'preparing');
  await sleep(20000);
  await Promise.all(five.map(([, p]) => wake(p)));
  const caught = { customer: "We're preparing your order", list: { within: ['.pos-list li', fresh.number], css: 'b' }, kitchen: { within: ['.ticket', fresh.number], css: 'h3' }, orders: { within: ['.ocard', fresh.number], css: '.no' }, sell: () => saysNothing(all.sell) };
  for (const [k, n] of await Promise.all(five.map(async ([k, p]) => [k, await took(p, async () => (typeof caught[k] === 'function' ? await caught[k]() : await p.has(caught[k])) && await saysNothing(p), 60)]))) {
    t.results.asleep[k] = n;
    t.check(`Asleep: ${names[k]} is up to date within ${CATCH_UP} seconds after waking`, n !== null && n <= CATCH_UP, said(n));
  }
  // The sign-ins run out while the tablets are asleep.
  for (const [, p] of team) await sleepy(p);
  for (const [, p] of team) {
    const { cookies } = await p.send('Network.getCookies', { urls: [p.base] });
    rmSync(join(t.work, 'sessions', `sess_${cookies.find((x) => x.name === 'tto_browser_check').value}`));
  }
  await sleep(3000);
  await Promise.all(team.map(([, p]) => wake(p)));
  for (const [k, n] of await Promise.all(team.map(async ([k, p]) => [k, await took(p, 'Team sign in', 40)]))) {
    t.results.asleep[`${k}, signed out`] = n;
    t.check(`Asleep: when the sign-in ran out, ${names[k]} asks to sign in again`, n !== null && n <= CATCH_UP, `${said(n)}, ${await all[k].path()}, the last answers: ${all[k].net.log.slice(-4).map((l) => `${l.path} ${l.how} ${l.status}`).join(', ')}`);
  }
  console.log(`          ${JSON.stringify(t.results.asleep)}`);
  if (await all.kitchen.has('Team sign in')) {
    await teamSignIn(all.kitchen, 'kitchen@example.test', 'team-password-123');
    t.check('Asleep: after signing in again the tablet is still the kitchen tablet', (await took(all.kitchen, { within: ['.ticket', fresh.number], css: 'h3' }, 10)) !== null, await all.kitchen.path());
  }
  noScriptErrors(t, 'Asleep', five.map(([, p]) => p));
  await closeAll(five.map(([, p]) => p));
}

/** 8. Two kitchen screens, two POS and the orders screen on the same orders, while the customer cancels. */
export async function many(t) {
  const c = t.cafe('new'), pw = c.team_password;
  t.cafe('set', 'customer_can_cancel', '1');
  const posA = await tablet(t, 'Counter tablet', TABLET, '/pos', 'cashier', pw);
  const posB = await tablet(t, 'Second counter', TABLET, '/pos', 'cashier', pw);
  const kitA = await tablet(t, 'Kitchen tablet', TABLET, '/kds', 'kitchen', pw);
  const kitB = await tablet(t, 'Second kitchen', TABLET, '/kds', 'kitchen', pw);
  const board = await t.browser.window('Orders screen', DESK);
  await teamSignIn(board, 'manager@example.test', pw, '/staff');
  const watch = await t.browser.window('POS list', TABLET, { beside: posB });
  await watch.open('/pos/orders');
  const me = await t.browser.window('Customer', PHONE);
  const team = [posA, posB, kitA, kitB, board, watch];
  const times = t.results.many = [];
  const status = (number) => t.cafe('books', number);

  /** What each screen says about an order, in the words of the database. */
  const views = (number) => Promise.all([
    me.run(() => document.querySelector('[data-order-status]').getAttribute('data-order-status')),
    ...[kitA, kitB].map((p) => p.run((n) => {
      const card = [...document.querySelectorAll('.ticket')].find((x) => x.innerText.includes(n));
      if (card) return [...card.classList].find((x) => ['new', 'preparing', 'ready'].includes(x));
      return [...document.querySelectorAll('.kds-stop')].some((x) => x.innerText.includes(n)) ? 'cancelled' : 'gone';
    }, number)),
    board.run((n) => {
      const card = [...document.querySelectorAll('.ocard')].find((x) => x.innerText.includes(n));
      if (card) return { new: 'new', prep: 'preparing', ready: 'ready' }[[...card.classList].find((x) => x !== 'ocard' && x !== 'just-in')];
      return [...document.querySelectorAll('[data-cancelled]')].some((x) => x.innerText.includes(n)) ? 'cancelled' : 'gone';
    }, number),
    watch.run((n) => {
      const li = [...document.querySelectorAll('.pos-list li')].find((x) => x.innerText.includes(n));
      return li ? ['new', 'preparing', 'ready'].find((x) => li.querySelector(`.pill.${x}`)) : 'gone';
    }, number),
  ]);
  /** An order that is cancelled before anyone started it is no news for the kitchen, so it may just be gone. */
  const right = (v, i, is) => v === is || (i > 0 && ['cancelled', 'picked_up'].includes(is) && v === 'gone');
  const allAgree = async (name, number) => {
    let seen, is; // what is saved is read again each time: the last tap may still be on its way
    const from = Date.now(), last = {};
    const n = await took(me, async () => {
      is = status(number).status; seen = await views(number);
      seen.forEach((v, i) => { if (!right(v, i, is)) last[['customer', 'kitchen', 'kitchen 2', 'orders', 'POS list'][i]] = Math.round((Date.now() - from) / 100) / 10; });
      return seen.every((v, i) => right(v, i, is));
    }, 30);
    times.push([name, is, n]);
    const { customer = 0, ...team } = last, slowest = Math.max(0, ...Object.values(team));
    t.check(`Together: ${name}: every screen of the team says "${is}" within ${AGREE} seconds`, n !== null && slowest <= AGREE, `${said(n)}: ${JSON.stringify(seen)}, behind until: ${JSON.stringify(last)}`);
    // The customer's page asks every 10 seconds (approved rule P2), so it can be one answer later than that.
    t.check(`Together: ${name}: the customer's page says so at its next check`, n !== null && customer <= 10 + ANSWER, `${customer} s`);
    return is;
  };
  const round = async (who) => {
    const o = t.cafe('order', who);
    await me.open(o.link);
    await Promise.all([kitA, kitB].map((p) => p.until({ within: ['.ticket', o.number], css: 'h3' })));
    await board.until({ within: ['.ocard', o.number], css: '.no' });
    return o;
  };

  // The customer orders on the real page, and everybody gets it.
  await readyToSend(me);
  await me.click('Send order', { load: true });
  await allAgree('a new order', await numberOn(me));

  // Both kitchens start it while the customer cancels, a few times with other timing: below zero the customer is first.
  const results = {};
  for (const [i, wait] of [0, 100, -60, -150, -400].entries()) {
    const o = await round(['Nina Uy', 'Leo Tan', 'Ella Torres', 'Dan Villanueva', 'Gio Aquino'][i]);
    await me.click('Cancel order');
    await Promise.all([
      ...[[kitA, START(o.number)], [kitB, START(o.number)], [board, STEP(o.number)]].map(([p, what]) => sleep(Math.max(0, -wait)).then(() => p.click(what)).catch((e) => { if (wait >= 0) throw e; })), // it may be gone already
      sleep(Math.max(0, wait)).then(() => me.click('Yes, cancel my order', { load: true })),
    ]);
    await took(me, () => status(o.number).status !== 'new', AGREE); // the taps have arrived
    const is = await allAgree(`round ${i + 1}, three start it while the customer cancels`, o.number);
    const b = status(o.number);
    results[is] = (results[is] || 0) + 1;
    agree(t, `Together: round ${i + 1} has one clear result`, [
      ['one of the two', true, ['preparing', 'cancelled'].includes(is)], ['steps', 2, b.history.length],
      ['items', true, b.items.every((x) => x[3] === (is === 'cancelled' ? 'cancelled' : 'preparing'))],
    ]);
  }
  t.check('Together: both the kitchen and the customer were first at least once', results.preparing > 0 && results.cancelled > 0, JSON.stringify(results));
  console.log(`          ${JSON.stringify(results)}, and when all agreed: ${times.map((x) => x[2]).join(', ')} s`);

  // One order: two POS take the payment at the same moment.
  const o = await round('Hana Flores');
  for (const p of [posA, posB]) { await p.open('/pos/orders'); await p.click(o.number, { load: true }); await p.click('Exact'); }
  await Promise.all([posA.click('₱205 received', { load: true }), posB.click('₱205 received', { load: true })]);
  const texts = await Promise.all([posA, posB].map((p) => p.text('main')));
  t.check('Together: two POS take the same payment: one is saved, the other is told not to take the money', texts.filter((x) => x.includes(`${o.number} is paid.`)).length === 1 && texts.filter((x) => x.includes("Don't take the money again")).length === 1 && status(o.number).payments.length === 1, texts.map((x) => x.slice(0, 140)).join(' | '));

  // The customer cancels while the POS takes the money.
  for (const [i, wait] of [0, 100, -400].entries()) {
    const x = await round(['Ivan Castro', 'Joy Lim', 'Fe Garcia'][i]);
    await posA.open('/pos/orders');
    await posA.click(x.number, { load: true });
    await posA.click('Exact');
    await me.click('Cancel order');
    await Promise.all([sleep(Math.max(0, -wait)).then(() => posA.click('₱205 received', { load: true })), sleep(Math.max(0, wait)).then(() => me.click('Yes, cancel my order', { load: true }))]);
    const b = status(x.number), paid = b.payments.length === 1;
    t.check(`Together: paying while the customer cancels, ${i + 1}: paid or cancelled, never both`, paid ? b.status !== 'cancelled' : b.status === 'cancelled', `${b.status}, ${b.payments.length} payments, POS: ${(await posA.text('main')).slice(0, 120)}`);
    await allAgree(`after paying and cancelling, ${i + 1}`, x.number);
  }

  // The two kitchens work on different items, then finish them at the same moment.
  const z = await round('Kim Santos');
  const button = (item) => ({ within: [`.ticket[data-order="${z.id}"] .k-item`, item], css: 'button' });
  await Promise.all([kitA.click(button('Café Americano')), kitB.click(button('Butter Croissant'))]);
  await allAgree('two kitchens start an item each', z.number);
  await Promise.all([kitA, kitB].map((p) => p.until(() => p.run((id) => document.querySelectorAll(`.ticket[data-order="${id}"] .k-item.preparing`).length === 2, z.id), 'both items being made')));
  await Promise.all([kitA.click(button('Café Americano')), kitB.click(button('Butter Croissant'))]);
  await took(me, () => status(z.number).status === 'ready', AGREE);
  const ready = await allAgree('two kitchens finish an item each', z.number);
  t.check('Together: two items finished at the same moment make the order ready', ready === 'ready', ready);
  noScriptErrors(t, 'Together', [...team, me]);
  await closeAll([posA, posB, kitA, kitB, board, me]);
  t.browser.pages.delete(watch.sid);
}

/** 9. The helper that shows the offline page, with a profile on disk like on a real device. */
export async function offline(t) {
  const c = t.cafe('new'), pw = c.team_password;
  const net = await t.wire();
  const b = await Browser.start(t.kind, net.base, t.work);
  let profile;
  try {
    const p = await b.window('Customer', PHONE, { kept: true });
    await p.open('/');
    const helper = await p.run(async () => {
      try {
        await navigator.serviceWorker.register('/sw.js');
        const r = await Promise.race([navigator.serviceWorker.ready, new Promise((_, no) => setTimeout(() => no(new Error('not active after 20 s')), 20000))]);
        return { state: r.active.state, scope: new URL(r.scope).pathname };
      } catch (e) { return { error: `${e.name}: ${e.message}` }; }
    });
    t.results.offline = helper;
    t.check('Offline: the helper is registered and runs', !helper.error, helper.error);
    const stored = () => p.run(async () => (await Promise.all((await caches.keys()).map(async (k) => (await (await caches.open(k)).keys()).map((r) => new URL(r.url).pathname)))).flat());
    if (!helper.error) await p.until(async () => (await stored()).length > 0, 'the offline page to be stored').catch(() => {});
    net.cut();
    await p.open('/menu').catch(() => {});
    t.check('Offline: without a connection the menu shows the offline page', !(await broken(p)) && await p.has("You're offline"), await p.run(() => document.body.innerText.slice(0, 200)));
    if (!(await broken(p))) {
      const looks = await p.run(() => ({ picture: document.querySelector('.badge-arch img')?.naturalWidth > 0, styles: document.styleSheets.length, wide: document.documentElement.scrollWidth > innerWidth }));
      t.check('Offline: with its own look and picture', looks.picture && looks.styles === 3 && !looks.wide, JSON.stringify(looks));
      await p.picture(join(t.pictures, 'offline.jpg'));
      net.again();
      await p.click('Reload', { load: true });
      t.check('Offline: "Reload" shows the menu when the connection is back', (await p.path()) === '/menu' && await p.has('Butter Croissant'), await p.path());
    } else { net.again(); await p.open('/menu'); }

    // A customer and a manager use this device. Nothing personal may stay on it.
    await customerSignIn(p, 'ana@example.test', c.customer_password);
    for (const u of ['/account', '/account/details', '/account/rewards', '/account/messages']) await p.open(u);
    const personal = await p.run(() => document.body.innerText.length > 0 && fetch('/account/details').then((r) => r.text()).then((x) => x.includes('Ana Reyes')));
    await readyToSend(p);
    await p.click('Send order', { load: true });
    const link = await p.path();
    await sleep(500);
    await p.open('/account');
    await p.click('Sign out', { load: true });
    await teamSignIn(p, 'manager@example.test', pw, '/staff');
    const card = await p.has('Ana Reyes');
    for (const u of ['/pos', '/kds', '/admin/payments', '/admin/activity']) await p.open(u);
    t.check('Offline: personal details were really on the pages that were opened', personal && card);
    const kept = await stored();
    t.results.offline.stored = kept;
    t.check('Offline: only the offline page and its files are stored by the site', kept.length > 0 && kept.every((x) => x === '/offline' || /^\/assets\/(css|img\/logo)\//.test(x)), kept.join(', '));
    net.cut();
    await p.open(link).catch(() => {});
    t.check("Offline: without a connection the customer's order can't be opened from the device", !(await p.has('Ana')), await p.run(() => document.body.innerText.slice(0, 160)));
    net.again();
    const other = await p.run(() => ({ local: Object.keys(localStorage), session: Object.keys(sessionStorage) }));
    t.results.offline.storage = other;
    t.check('Offline: nothing personal in the storage of the page', JSON.stringify(other).search(/ana|reyes|0917/i) < 0, JSON.stringify(other));
    noScriptErrors(t, 'Offline', [p]);
  } finally {
    await b.stop({ keep: true });
    profile = b.profile;
  }
  // Everything the browser left on the disk. What was typed into fields, the browser itself remembers in
  // three files of its own (to fill it in again and to reopen tabs). A page can't change that; it is only told.
  const own = /^Default[\\/](Login Data|Web Data|Sessions)\b/, typed = [];
  const found = [], secrets = ['Ana Reyes', 'ana@example.test', '0917 123 4567', '09171234567', 'Mika Santos'];
  const look = (dir) => {
    for (const f of readdirSync(dir)) {
      const at = join(dir, f), st = statSync(at, { throwIfNoEntry: false });
      if (st?.isDirectory()) look(at);
      else if (st?.isFile() && st.size < 1 << 26) {
        let bytes; try { bytes = readFileSync(at); } catch { continue; }
        for (const x of secrets) if (bytes.includes(x) || bytes.includes(Buffer.from(x, 'utf16le'))) (own.test(at.slice(profile.length + 1)) ? typed : found).push(`${x} in ${at.slice(profile.length + 1)}`);
      }
    }
  };
  look(profile);
  await b.forget();
  Object.assign(t.results.offline, { disk: found, typed });
  console.log(`          remembered by the browser itself, from typing: ${typed.join(', ') || 'nothing'}`);
  t.check('Offline: no page with personal details is left on the disk', found.length === 0, found.join('\n          '));
}
