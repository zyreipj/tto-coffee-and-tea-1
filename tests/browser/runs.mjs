/** The three complete runs: every step is a tap, a click or typing in its own window. After each run the saved records must agree with the screens. */
import { join } from 'node:path';

export const PHONE = { width: 390, height: 844, mobile: true, touch: true, scale: 2 };
export const TABLET = { width: 1180, height: 820, mobile: true, touch: true, scale: 2 };
export const DESK = { width: 1280, height: 800 };
export const peso = (n) => (n < 0 ? '−' : '') + '₱' + Math.abs(n).toLocaleString('en-US');

export async function customerSignIn(p, email, password) {
  if (!(await p.has({ css: '#em' }))) await p.open('/account/login');
  await p.type('#em', email);
  await p.type('#pw', password);
  await p.click({ css: 'main button[type=submit]' }, { load: true });
}

export async function teamSignIn(p, email, password, to = null) {
  if (to) await p.open(to);
  await p.type('#em', email);
  await p.type('#pw', password);
  await p.click('Sign in', { load: true });
}

/** A new tablet: the manager signs in on it, registers it and signs out, then the person who uses it signs in. */
export async function tablet(t, name, size, screen, who, pw) {
  const p = await t.browser.window(name, size);
  await teamSignIn(p, 'manager@example.test', pw, screen);
  await p.type('#dn', name);
  await p.click('Register this device', { load: true });
  await p.click('Sign out');
  await p.until('Sign out of this tablet?');
  await p.click({ css: '#sign-out [data-yes]' }, { load: true });
  await teamSignIn(p, `${who}@example.test`, pw, screen);
  return p;
}

/** Four windows of different people, each with its own cookies. */
async function cafeWithWindows(t) {
  const c = t.cafe('new');
  const pw = c.team_password;
  const w = {
    pos: await tablet(t, 'Counter tablet', TABLET, '/pos', 'cashier', pw),
    kitchen: await tablet(t, 'Kitchen tablet', TABLET, '/kds', 'kitchen', pw),
    manager: await t.browser.window('Manager', DESK),
  };
  await teamSignIn(w.manager, 'manager@example.test', pw, '/admin');
  t.check('POS and kitchen: a manager registers each tablet, and the cashier and the kitchen sign in', (await w.pos.path()) === '/pos' && (await w.kitchen.path()) === '/kds', `${await w.pos.path()} and ${await w.kitchen.path()}`);
  return { c, w };
}

const numberOn = (p) => p.run(() => (document.body.innerText.match(/TTO-\d+/) || [])[0]);
const ticket = (n) => ({ within: ['.ticket', n] });
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

function agree(t, name, wants) {
  const off = wants.filter(([, a, b]) => !same(a, b)).map(([what, a, b]) => `${what}: expected ${JSON.stringify(a)}, got ${JSON.stringify(b)}`);
  t.check(name, off.length === 0, off.join('\n          '));
}

/** How often each kind of activity was recorded since then. */
const since = (before, now) => Object.fromEntries(now.map(([k, n]) => [k, n - (before.find((b) => b[0] === k)?.[1] ?? 0)]).filter(([, n]) => n > 0));

/** The daily summary, today's payments and the records, read from the manager's screen. */
async function managerSees(t, run, w, day, number, records) {
  const m = w.manager;
  await m.open('/admin/summary');
  const line = (label) => m.run((l) => { const e = [...document.querySelectorAll('.panel .line')].find((x) => x.innerText.trim().startsWith(l)); return e ? e.querySelector('b.num').innerText.trim() : null; }, label);
  agree(t, `${run}: the daily summary shows the same money`, [
    ['net sales', peso(day.net / 100), await m.text('.kpi.lead b')],
    ['sales', peso(day.sales / 100), await line('Sales')],
    ['discounts', day.discounts ? peso(-day.discounts / 100) : null, await line('Discounts')],
    ['nothing to check', false, await m.has("doesn't match") || await m.has("don't match")],
  ]);
  await m.picture(join(t.pictures, `${run.toLowerCase().replace(/\W+/g, '-')}-summary.jpg`), { full: true });
  await m.open('/admin/payments');
  t.check(`${run}: the payment is in the list of payments`, await m.has(number));
  await m.click(number, { load: true });
  t.check(`${run}: its page has the history`, await m.has('History'));
  await w.pos.open('/pos/payments');
  t.check(`${run}: the POS shows it under today's payments`, await w.pos.has(number));
  if (records) t.check(`${run}: ${records[0]}`, records[1], records[2]);
}

/** Answers that belong to the steps above: a tablet that isn't registered yet, a form that is refused, and a list asked twice in a second (the screen asks again by itself). */
const MEANT = [/403 .*\/(pos|kds)$/, /422 .*\/(order|pay)$/, /429 .*\/orders\.json/];

function quiet(t, run, windows) {
  const all = Object.values(windows).flatMap((p) => p.taken(MEANT).map((x) => `${p.name}: ${x}`));
  t.check(`${run}: no browser error in any window`, all.length === 0, [...new Set(all)].join('\n          '));
}

const take = (t, p, name, o) => p.picture(join(t.pictures, `${name}.jpg`), o);

export async function runs(t) {
  for (const [name, run] of [['Run 1', online], ['Run 2', guest], ['Run 3', counter]]) {
    try { await run(t); } catch (e) { await t.failed(name, e); }
  }
}

/** 1. An online order with an account and a reward, paid at the counter, made and picked up. */
async function online(t) {
  const run = 'Run 1';
  const { c, w } = await cafeWithWindows(t);
  const me = w.customer = await t.browser.window('Customer', PHONE);
  const before = (t.cafe('totals')).records;
  await me.open('/');
  await me.click({ css: '[data-menu-toggle]' });
  await me.click({ within: '#site-menu', text: 'Menu' }, { load: true });
  await me.click('Choose options and add Caramel Macchiato', { load: true });
  await me.click('Iced');
  await me.click('Oat milk');
  await me.until('Add to order, ₱195');
  await take(t, me, 'run-1-item');
  await me.click('Add to order', { load: true });
  await me.click('Add more', { load: true });
  for (const n of [2, 3]) {
    await me.click('Add Butter Croissant to your order');
    await me.until(`${n} items in your order`);
  }
  await me.click('View order', { load: true });
  await me.click({ within: 'main', text: 'Sign in' }, { load: true });
  await customerSignIn(me, 'ana@example.test', c.customer_password);
  t.check(`${run}: the order is still there after signing in`, (await me.path()) === '/order' && await me.has('₱385'), await me.path());
  await me.click('Use ₱50 off', { load: true });
  t.check(`${run}: the reward takes ₱50 off, so the total is ₱335`, await me.has('−₱50') && await me.has('₱335'));
  t.check(`${run}: name and number are filled in from the account`, same(await me.run(() => [document.querySelector('#nm').value, document.querySelector('#ph').value.replace(/\s/g, '')]), ['Ana Reyes', '09171234567']));
  await me.type('#on', 'A table near the window, please.');
  await take(t, me, 'run-1-checkout', { full: true });
  await me.click('Send order', { load: true });
  const n = await numberOn(me);
  t.check(`${run}: the order page says it was received, and what it will give`, await me.has("Thanks, Ana! We've got your order.") && await me.has("You'll collect 16 points and 1 sticker"));
  await take(t, me, 'run-1-received');

  const k = w.kitchen;
  await k.until(n, 'the order in the kitchen');
  t.check(`${run}: the order appears in the kitchen by itself, without name, phone or price`, !(await k.has('Ana')) && !(await k.has('₱')));
  await k.click({ within: ['.k-item', 'Caramel Macchiato'], text: 'Start' });
  await k.until({ within: ['.ticket.preparing', n], css: 'h3' });
  await me.until("Thanks, Ana! We're preparing your order.");
  t.check(`${run}: the customer's page changes by itself when the kitchen starts`, true);
  await take(t, k, 'run-1-kitchen', { width: 640 });
  await k.click({ within: ['.k-item', 'Butter Croissant'], text: 'Start' });
  await k.click({ within: ['.k-item', 'Butter Croissant'], text: 'Ready' });
  await k.until({ within: ['.ticket.preparing', n], css: '.k-item.ready' });
  t.check(`${run}: one ready item doesn't make the order ready`, await me.has('preparing') && !(await me.has('ready for pickup, Ana')));
  await k.click({ within: ['.k-item', 'Caramel Macchiato'], text: 'Ready' });
  await k.until({ within: ['.ticket.ready', n], css: 'h3' });
  await me.until('Your order is ready for pickup, Ana.');
  t.check(`${run}: the customer's page says it is ready, by itself`, true);
  await take(t, me, 'run-1-ready');

  const s = w.pos;
  await s.click('Open orders', { load: true });
  await s.until({ within: ['.pos-list li', n], css: '.pill.ready' });
  await s.click(n, { load: true });
  await s.click('₱500');
  t.check(`${run}: the POS works out ₱165 change from ₱500`, (await s.text('[data-change]')) === 'Change: ₱165', await s.text('[data-change]'));
  await take(t, s, 'run-1-pay', { width: 640 });
  await s.click('₱335 received, hand it over', { load: true });
  t.check(`${run}: paid, with ₱165 change, and handed over`, await s.has('Paid ₱335 by Cash, from ₱500') && await s.has('Picked up') && await s.has('Change: ₱165'));
  await me.until('Enjoy, Ana! Your order was picked up.');
  t.check(`${run}: the customer's page says it was picked up, and what it gave`, await me.has('You collected 16 points and 1 sticker'));
  await k.until(async () => !(await k.has({ ...ticket(n), css: 'h3' })), 'the ticket to leave the kitchen');

  await me.open('/account/messages');
  t.check(`${run}: one message about the order, and it is new`, await me.has(n) && await me.has('New'));
  const message = await me.text('.message-list li p');
  await take(t, me, 'run-1-message');
  await me.open('/account/rewards');
  t.check(`${run}: the rewards page shows 316 points: 400 less 100, and 16 new ones`, await me.has('316') && await me.has('1 of 8 stickers'), await me.text('.points-balance'));
  await me.open('/account');
  t.check(`${run}: the order is in the account as picked up and paid`, await me.has(n) && await me.has('Picked up · Paid'));

  const b = t.cafe('books', n);
  agree(t, `${run}: order, payment, points, stickers, message and history agree`, [
    ['order', ['picked_up', 'website', 335, 50, 'paid'], [b.status, b.channel, b.total, b.discount, b.payment_status]],
    ['payments', [['cash', 33500, 50000, 16500, 'paid', 'Jun Dela Cruz']], b.payments], ['refunds', [], b.refunds],
    ['points', [['reward', -100], ['earned', 16]], b.points.map(([a, x]) => [x < 0 ? 'reward' : 'earned', x])], ['balance', 316, b.balance],
    ['stickers', [1], b.stickers.map((x) => x[1])], ['reward', 'used', b.reward],
    ['message', true, message.includes(b.message.replace(/^\* /, '').replace('#', n))],
    ['history', ['new', 'preparing', 'ready', 'picked_up'], b.history.map((h) => h[0])],
    ['day', { gross: 38500, discounts: 5000, sales: 33500, refunds: 0, net: 33500 }, { gross: b.day.gross, discounts: b.day.discounts, sales: b.day.sales, refunds: b.day.refunds, net: b.day.net }],
  ]);
  const r = since(before, b.records);
  await managerSees(t, run, w, b.day, n, ['one activity record for the payment, the reward and each step of the order', same(r, { 'order.status_changed': 3, 'payment.recorded': 1, 'reward.used': 1 }), JSON.stringify(r)]);
  quiet(t, run, w);
  await Promise.all(Object.values(w).map((p) => p.close()));
}

/** 2. A guest order, paid early, with one item taken off, a refund after pickup, and what the customer sees. */
async function guest(t) {
  const run = 'Run 2';
  const { w } = await cafeWithWindows(t);
  const before = t.cafe('totals').records;
  const me = w.customer = await t.browser.window('Guest', { ...PHONE, width: 360, height: 740 });
  await me.open('/menu');
  await me.click('Choose options and add Matcha Latte', { load: true });
  await me.click('One more');
  await me.until('Add to order, ₱330');
  await me.click('Add to order', { load: true });
  await me.click('Add more', { load: true });
  await me.click('Add Blueberry Cheesecake to your order');
  await me.until('3 items in your order');
  await me.click('View order', { load: true });
  await me.type('#ph', '12345');
  await me.click('Send order', { load: true });
  t.check(`${run}: a missing name and a wrong number are refused, and the cursor is in the first one`, await me.until(() => me.run(() => document.activeElement.id === 'nm'), 'the cursor in the name') && (await me.run(() => document.querySelectorAll('.err-msg').length)) === 2);
  await take(t, me, 'run-2-refused');
  await me.type('#nm', 'Carla Mendoza');
  await me.type('#ph', '0999 555 0101');
  await me.click('Send order', { load: true });
  const n = await numberOn(me);
  t.check(`${run}: the guest's order is received, ₱495 to pay at pickup`, await me.has("Thanks, Carla! We've got your order.") && await me.has('To pay at pickup') && await me.has('₱495'));

  const s = w.pos, k = w.kitchen, m = w.manager;
  await s.click('Open orders', { load: true });
  await s.click(n, { load: true });
  await s.click('GCash');
  await s.click('₱495 received', { load: true }).catch(() => {});
  t.check(`${run}: without the GCash tick nothing is saved`, !(await s.has('Paid ₱495')));
  if (!(await s.has({ css: 'input[name=confirmed]' }))) await s.click('GCash');
  await s.click('For GCash: I checked that');
  await s.type('#reference', 'GC-TEST-0001');
  await s.click('₱495 received', { load: true });
  t.check(`${run}: paid by GCash before it is made`, await s.has('Paid ₱495 by GCash'));

  await k.click({ ...ticket(n), text: 'Start all' });
  await k.until({ within: ['.ticket.preparing', n], css: 'h3' });
  await m.open('/staff');
  await m.click({ within: ['.ocard', n], text: 'Refund or cancel' }, { load: true });
  await m.click('Take one item off');
  await m.click('1 × Blueberry Cheesecake, ₱165');
  await m.click('It ran out');
  await m.click("I sent the item's price back in the GCash app.");
  await take(t, m, 'run-2-take-off', { width: 640 });
  await m.click('Take it off and record the refund', { load: true });
  t.check(`${run}: the manager takes the cheesecake off, and ₱165 goes back`, await m.has('₱165') && await m.has('Blueberry Cheesecake'));
  await k.until("Taken off. Don't make it.");
  t.check(`${run}: the kitchen sees by itself that it isn't needed any more`, true);
  await take(t, k, 'run-2-kitchen', { width: 640 });
  await me.until('Not available, refunded');
  t.check(`${run}: the customer's page shows it by itself: not available, refunded`, await me.has('Part of this payment was given back.'));
  await take(t, me, 'run-2-taken-off', { full: true });
  await k.click({ within: ['.k-item', 'Matcha Latte'], text: 'Ready' });
  await me.until('Your order is ready for pickup, Carla.');
  await s.click('Orders', { load: true });
  await s.click({ within: ['.ocard', n], text: 'Picked up' });
  await me.until('Enjoy, Carla! Your order was picked up.');
  t.check(`${run}: handed over from the orders screen`, true);

  await m.open('/admin/payments');
  await m.click(n, { load: true });
  await m.click({ css: 'summary', text: 'Refund' });
  await m.type('#amount', '50');
  await m.click({ within: 'details[open]', text: 'Quality problem' });
  await m.click('I sent the money back in the GCash app.');
  await m.click('Record the refund', { load: true });
  t.check(`${run}: ₱50 more goes back after pickup`, await m.has('₱215 refunded') || await m.has('₱215, ₱280 kept') || await m.has('₱280 kept'), await m.text('.pay-facts'));
  await me.open(await me.path());
  t.check(`${run}: the guest's page still says that part was given back`, await me.has('Part of this payment was given back.') && await me.has('Not available, refunded'));

  const b = t.cafe('books', n);
  agree(t, `${run}: order, payment, refunds and history agree, and a guest gets no points or message`, [
    ['order', ['picked_up', 'website', 495, 0, 'partially_refunded', null], [b.status, b.channel, b.total, b.discount, b.payment_status, b.customer]],
    ['payments', [['gcash', 49500, null, null, 'paid', 'Jun Dela Cruz']], b.payments], ['refunds', [[16500, 'unavailable'], [5000, 'quality']], b.refunds],
    ['items', [['Matcha Latte', 'ready'], ['Blueberry Cheesecake', 'cancelled']], b.items.map((i) => [i[0], i[3]])],
    ['points and message', [[], [], null], [b.points, b.stickers, b.message]],
    ['history', ['new', 'preparing', 'ready', 'picked_up'], b.history.map((h) => h[0])],
    ['day', { sales: 49500, refunds: 21500, net: 28000 }, { sales: b.day.sales, refunds: b.day.refunds, net: b.day.net }],
  ]);
  const r = since(before, b.records);
  await managerSees(t, run, w, b.day, n, ['one activity record for the payment, the item and each refund', r['payment.recorded'] === 1 && r['order.item_removed'] === 1 && r['payment.refunded'] >= 1, JSON.stringify(r)]);
  quiet(t, run, w);
  await Promise.all(Object.values(w).map((p) => p.close()));
}

/** 3. A counter sale with the customer's account, handed over at once, so the kitchen never sees it. */
async function counter(t) {
  const run = 'Run 3';
  const { c, w } = await cafeWithWindows(t);
  const before = t.cafe('totals').records;
  const me = w.customer = await t.browser.window('Customer', { width: 768, height: 1024, mobile: true, touch: true, scale: 2 });
  await customerSignIn(me, 'ben@example.test', c.customer_password);
  t.check(`${run}: Ben has no points yet`, await me.has('Hi, Ben') && await me.has('0 points'), await me.text('.points-balance'));
  const s = w.pos, k = w.kitchen;
  await s.type('#pos-q', 'amer');
  await s.click('Café Americano');
  await s.until({ css: '#pos-qty' });
  await s.click('Hot');
  await s.type('#pos-qty', '4');
  await s.click('Add to order');
  await s.until('Pay ₱440');
  await s.type('#pos-q', 'crois');
  await s.click('Butter Croissant');
  await s.until('Pay ₱535');
  await take(t, s, 'run-3-pos', { width: 640 });
  await s.click('Pay ₱535', { load: true });
  await s.type('#find', 'ben@example.test');
  await s.click('Find account', { load: true });
  t.check(`${run}: the cashier finds Ben's account by his whole email`, await s.has('Ben Cruz'));
  await s.click('GCash');
  await s.click('For GCash: I checked that');
  await s.click('Hand over now.');
  await take(t, s, 'run-3-pay', { width: 640, full: true });
  await s.click('₱535 received, save order', { load: true });
  const n = await numberOn(s);
  t.check(`${run}: paid and handed over at once`, await s.has('Paid ₱535 by GCash') && await s.has('Picked up'));
  await s.click('Order slip', { load: true });
  t.check(`${run}: the order slip has the number and the total`, await s.has(n) && await s.has('₱535'));
  await k.open('/kds');
  t.check(`${run}: the kitchen never gets it as work`, !(await k.has({ css: '.ticket' })) && !(await k.has({ css: '.kds-stop' })));

  await me.open('/account');
  t.check(`${run}: the order is in Ben's account, with its points and stickers`, await me.has(n) && await me.has('Picked up · Paid') && await me.has('26 points') && await me.has('4 of 8 stickers'), await me.text('main'));
  await take(t, me, 'run-3-account', { width: 560 });
  await me.open('/account/messages');
  const message = await me.text('.message-list li p');
  await me.open('/account/rewards');
  t.check(`${run}: the rewards page shows 26 points`, await me.has('26 points') || (await me.text('.points-balance')).includes('26'), await me.text('.points-balance'));

  const b = t.cafe('books', n);
  agree(t, `${run}: order, payment, points, stickers, message and history agree`, [
    ['order', ['picked_up', 'pos', 535, 0, 'paid', c.ben], [b.status, b.channel, b.total, b.discount, b.payment_status, b.customer]],
    ['payments', [['gcash', 53500, null, null, 'paid', 'Jun Dela Cruz']], b.payments],
    ['points', [26], b.points.map((x) => x[1])], ['balance', 26, b.balance], ['stickers', [4], b.stickers.map((x) => x[1])],
    ['message', true, !!message && message.includes(b.message.replace(/^\* /, '').replace('#', n))],
    ['day', { gross: 53500, discounts: 0, sales: 53500, refunds: 0, net: 53500 }, { gross: b.day.gross, discounts: b.day.discounts, sales: b.day.sales, refunds: b.day.refunds, net: b.day.net }],
  ]);
  const r = since(before, b.records);
  await managerSees(t, run, w, b.day, n, ['one activity record for the order and the payment', r['payment.recorded'] === 1 && r['order.placed'] === 1, JSON.stringify(r)]);
  quiet(t, run, w);
  await Promise.all(Object.values(w).map((p) => p.close()));
}
