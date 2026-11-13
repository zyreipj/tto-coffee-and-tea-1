"""Builds the T'TO page designs (static HTML) from design/menu.json.

Run:  python -I design/build_pages.py   -> writes design/pages/*.html
Designs only: no real ordering. Images are referenced from the project folder (../../images/...).
"""
import json, html, pathlib, urllib.parse

ROOT = pathlib.Path(__file__).resolve().parent
OUT = ROOT / "pages"
MENU = json.loads((ROOT / "menu.json").read_text(encoding="utf-8"))
IMG = "../../images"
SOLD_OUT = {"Blueberry Cheesecake"}
e = html.escape


def img(folder, name):
    return f"{IMG}/{folder}/" + urllib.parse.quote(name)


def peso(n):
    return f"₱{n:,}"


HEAD = """<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>{title} · T'TO Coffee and Tea</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,600;0,9..144,700;1,9..144,600&family=Source+Sans+3:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="tto.css"></head>"""


def header(active="", pill="open", cart=2):
    nav = "".join(
        f'<a href="{h}"{" aria-current=\"page\"" if active == k else ""}>{t}</a>'
        for k, h, t in [("menu", "menu.html", "Menu"), ("about", "about.html", "About"), ("contact", "contact.html", "Visit us")]
    )
    pills = {
        "open": '<span class="pill open"><span class="dot"></span>Open · until 9:00 PM</span>',
        "paused": '<span class="pill paused"><span class="dot"></span>Ordering paused</span>',
        "closed": '<span class="pill closed"><span class="dot"></span>Closed · opens 7:00 AM</span>',
    }
    return f"""<a class="skip" href="#main">Skip to content</a>
<header class="site-header"><div class="wrap">
<a class="logo" href="index.html"><img src="{img('logo', 'T’TO Coffee and Tea Emblem.png')}" alt="T'TO Coffee and Tea"></a>
<nav class="nav" aria-label="Main">{nav}</nav>
<div class="head-actions">{pills[pill]}<a class="cart-btn" href="order.html">Order <span class="count" aria-label="{cart} items in your order">{cart}</span></a><button class="menu-toggle" aria-label="Open menu">☰</button></div>
</div></header>"""


FOOTER = f"""<footer class="site-footer"><div class="wrap"><div class="cols">
<div><h4>T'TO Coffee and Tea</h4><p>Your neighbourhood café in Santa Rosa, Laguna since 2021. Order ahead for pickup and pay when you collect.</p></div>
<div><h4>Visit</h4><p class="small">Sample St., Brgy. Sample<br>Santa Rosa, Laguna <span class="sample">Sample</span><br>Daily 7:00 AM – 9:00 PM</p></div>
<div><h4>Explore</h4><p class="small"><a href="menu.html">Menu</a><br><a href="order.html">Order for pickup</a><br><a href="about.html">About</a><br><a href="contact.html">Visit us</a></p></div>
</div><div class="fine">© 2026 T'TO Coffee and Tea · Concept project / demonstration business · Café details shown are samples.</div></div></footer>"""


def page(name, title, body, active="", pill="open", cart=2, plain=False):
    top = "" if plain else header(active, pill, cart)
    foot = "" if plain else FOOTER
    (OUT / name).write_text(f"{HEAD.format(title=e(title))}<body>{top}<main id=\"main\">{body}</main>{foot}</body></html>", encoding="utf-8")


def card(it, folder="menu"):
    sold = it["name"] in SOLD_OUT
    tags = "".join(f'<span class="tag">{t}{" only" if len(it.get("temps", [])) == 1 and t != "Blended" else ""}</span>' for t in it.get("temps", []))
    poster = " poster" if it.get("crop") else ""
    so = '<div class="so">Sold out today</div>' if sold else ""
    btn = '<button class="btn sm" disabled>Sold out</button>' if sold else f'<button class="btn primary sm" aria-label="Add {e(it["name"])}">Add</button>'
    return f"""<article class="card"><div class="ph{poster}"><img src="{img(folder, it['img'])}" alt="{e(it['name'])}" loading="lazy">{so}</div>
<div class="bd"><h3>{e(it['name'])}</h3><p>{e(it['desc'])}</p>{f'<div class="tags">{tags}</div>' if tags else ''}
<div class="foot"><span class="price">{peso(it['price'])}</span>{btn}</div></div></article>"""


items = {i["name"]: i for c in MENU["categories"] for i in c["items"]}

# 1. Home
featured = "".join(card(items[n]) for n in ["Classic Spanish Latte", "Caramel Macchiato", "Strawberry Matcha", "Classic Cinnamon Roll"])
take_home = "".join(card(items[n]) for n in ["House Blend", "Sunrise Arabica", "Midnight Espresso"])
page("index.html", "Home", f"""
<section class="hero"><img src="{img('hero', 'Golden Light Coffee Shop.png')}" alt="Inside the café, sunlit tables and the coffee counter">
<div class="wrap"><div class="eyebrow">T'TO Coffee and Tea</div><h1>Your neighbourhood café</h1>
<p class="tagline">Coffee, tea and pastries in Santa Rosa since 2021</p>
<p style="max-width:46ch">Good coffee, comforting tea and freshly baked pastries, made with care at T'TO. See what's on today and order ahead for pickup — your order will be waiting when you arrive.</p>
<div class="actions"><a class="btn primary" href="order.html">Order for pickup</a><a class="btn secondary" href="menu.html">See the menu</a></div></div></section>
<section class="section"><div class="wrap"><div class="eyebrow">How it works</div><h2>Order ahead in three steps</h2>
<ol class="steps"><li><h3>Choose</h3><p class="muted">Pick your drinks and pastries, hot or iced, with any extras.</p></li>
<li><h3>Pick a time</h3><p class="muted">Choose when you'll come by, from 15 minutes from now.</p></li>
<li><h3>Collect and pay</h3><p class="muted">Pay at the counter by cash or GCash. We'll show you when it's ready.</p></li></ol></div></section>
<section class="section cream"><div class="wrap"><div class="eyebrow">Favourites</div><h2>Today's favourites</h2><div class="grid g4">{featured}</div>
<p style="margin-top:var(--s5)"><a class="btn secondary" href="menu.html">See the full menu</a></p></div></section>
<section class="section"><div class="wrap"><div class="eyebrow">Take home</div><h2>Our coffee beans and tea</h2>
<p class="muted" style="max-width:60ch">Enjoy T'TO at home: three coffee roasts in 250 g bags, and four teas in boxes of ten.</p><div class="grid g3">{take_home}</div></div></section>
<section class="section cream"><div class="wrap split even"><div><div class="eyebrow">Visit us</div><h2>Come say hello</h2>
<p>Sample St., Brgy. Sample, Santa Rosa, Laguna <span class="sample">Sample address</span></p><p>Open daily, 7:00 AM – 9:00 PM. Last online order 8:30 PM.</p>
<a class="btn secondary" href="contact.html">Directions and hours</a></div>
<div class="panel"><img src="{img('hero', 'Artisanal Coffee Trio with Pouring Espresso.png')}" alt="Iced and hot coffee drinks on a café table" style="border-radius:var(--r-sm)"></div></div></section>
""", active="home")

# 2. About
page("about.html", "About", f"""
<section class="section"><div class="wrap split"><div><div class="eyebrow">About the café</div><h1>Meet T'TO</h1>
<p>T'TO Coffee and Tea is a neighbourhood café in Santa Rosa, Laguna, open since 2021. We serve espresso drinks, matcha, tea and freshly baked pastries to the neighbours, students, workers and families who stop by every day.</p>
<p>Our friendly mascot, Tito — the moustached uncle in the black hat with his cup of coffee — says it best: come in, slow down, and enjoy something good.</p>
<p>Prefer to order ahead? You can now order online and pick up at the counter.</p>
<div class="actions"><a class="btn primary" href="order.html">Order for pickup</a><a class="btn secondary" href="menu.html">See the menu</a></div></div>
<div class="panel" style="text-align:center"><img src="{img('logo', 'French-Style Coffee Uncle Café Badge.png')}" alt="Tito, the T'TO mascot, with his black hat and cup of coffee" style="max-width:280px;margin:0 auto"></div></div></section>
<section class="section cream"><div class="wrap"><h2>What we serve</h2><div class="grid g4">
<div class="panel"><h3>Coffee drinks</h3><p class="muted small">Spanish latte, macchiato, mocha, cold brew and more.</p></div>
<div class="panel"><h3>Matcha and tea</h3><p class="muted small">Matcha lattes and our Honey Citrus Tea.</p></div>
<div class="panel"><h3>Pastries</h3><p class="muted small">Croissants, cinnamon rolls, cheesecake and cookies.</p></div>
<div class="panel"><h3>To take home</h3><p class="muted small">Three coffee roasts and four teas.</p></div></div>
<img src="{img('hero/cropped-from-collage', 'panel-04.png')}" alt="The café interior" style="margin-top:var(--s6);border-radius:var(--r-md);width:100%"></div></section>
""", active="about")

# 3. Menu
cats = "".join(f'<a href="#{c["slug"]}"{" class=\"on\"" if i == 0 else ""}>{c["name"]}</a>' for i, c in enumerate(MENU["categories"]))
secs = ""
for c in MENU["categories"]:
    note = f' <span class="muted small">· {c["note"]}</span>' if c.get("note") else ""
    extra = '<p class="muted small">Extras for coffee and matcha drinks: oat milk +₱30, extra shot +₱40. One size. Hot or iced at the same price.</p>' if c["slug"] == "drinks" else ""
    secs += f'<section class="section{" cream" if c["slug"] in ("beans", "pastries") else ""}" id="{c["slug"]}"><div class="wrap"><h2>{c["name"]}{note}</h2>{extra}<div class="grid g4 list">' + "".join(card(i) for i in c["items"]) + "</div></div></section>"
page("menu.html", "Menu", f"""
<section class="section" style="padding-bottom:var(--s4)"><div class="wrap"><div class="eyebrow">Menu</div><h1>Our menu</h1>
<p class="muted">Everything is available for pickup. Prices in Philippine pesos. Items marked sold out are back tomorrow.</p></div></section>
<nav class="cat-nav" aria-label="Menu sections"><div class="wrap">{cats}</div></nav>{secs}
""", active="menu")

# 4. Order (cart + checkout)
mac = items["Caramel Macchiato"]
page("order.html", "Order for pickup", f"""
<section class="section"><div class="wrap"><div class="eyebrow">Order for pickup</div><h1>Your order</h1>
<div class="banner ok" role="status"><span class="pill open"><span class="dot"></span>Open</span><span>We're taking orders until 8:30 PM. Earliest pickup: 15 minutes from now.</span></div>
<div class="split" style="margin-top:var(--s5)">
<div class="panel"><div style="display:flex;gap:var(--s4);align-items:flex-start">
<img src="{img('menu', mac['img'])}" alt="" style="width:96px;height:96px;object-fit:cover;border-radius:var(--r-sm)">
<div><h2 style="font-size:var(--fs-lg);margin-bottom:var(--s1)">{mac['name']}</h2><p class="muted small" style="margin:0">{mac['desc']} · {peso(mac['price'])}</p></div></div>
<hr style="border:0;border-top:1px solid var(--line);margin:var(--s5) 0">
<fieldset style="border:0;padding:0;margin:0 0 var(--s5)"><legend class="legend">Hot or iced</legend><div class="opts" style="margin-top:var(--s2)"><label class="opt">Hot</label><label class="opt on">Iced</label></div></fieldset>
<fieldset style="border:0;padding:0;margin:0 0 var(--s5)"><legend class="legend">Extras <span class="muted small">(optional)</span></legend><div class="opts" style="margin-top:var(--s2)"><label class="opt on">✓ Oat milk +₱30</label><label class="opt">Extra shot +₱40</label></div></fieldset>
<div class="field"><label for="note1">Note for this drink <span class="muted small">(optional)</span></label><input id="note1" value="Less ice, please"></div>
<div style="display:flex;justify-content:space-between;align-items:center;gap:var(--s3);flex-wrap:wrap"><div class="qty"><button aria-label="One less">−</button><span>1</span><button aria-label="One more">+</button></div>
<button class="btn primary">Add to order · ₱195</button></div></div>
<aside class="panel" aria-label="Order summary"><h2 style="font-size:var(--fs-lg)">Summary</h2>
<div class="line"><div><b>Caramel Macchiato</b><div class="muted xs">Iced · Oat milk · "Less ice, please"</div></div><span>₱195</span></div>
<div class="line"><div><b>Classic Cinnamon Roll</b><div class="muted xs">× 1</div></div><span>₱120</span></div>
<div class="total"><span>Total</span><span>₱315</span></div><p class="muted xs" style="margin-top:var(--s2)">Pay when you pick up: cash or GCash.</p>
<hr style="border:0;border-top:1px solid var(--line);margin:var(--s4) 0">
<div class="field"><label for="nm">Your name</label><input id="nm" value="Mika" autocomplete="name"></div>
<div class="field err"><label for="ph">Mobile number</label><input id="ph" value="0917" inputmode="tel" aria-invalid="true" aria-describedby="phe"><span class="err-msg" id="phe">Please enter a full mobile number, like 0917 123 4567.</span></div>
<div class="field"><label for="tm">Pickup time</label><select id="tm"><option>Today, 8:15 AM (earliest)</option><option>Today, 8:30 AM</option><option>Today, 8:45 AM</option></select></div>
<div class="field"><label for="on">Note for the café <span class="muted small">(optional)</span></label><textarea id="on">I'll be in a blue car.</textarea></div>
<p class="hint">We use your name and phone number only to prepare your order and contact you about it.</p>
<button class="btn primary block">Send order</button></aside></div></div></section>
""", cart=2)

# 4b. Order closed / paused states
page("order-closed.html", "Ordering closed", f"""
<section class="section"><div class="wrap"><div class="eyebrow">Order for pickup</div><h1>Ordering is closed right now</h1>
<div class="banner closed" role="status"><span class="pill closed"><span class="dot"></span>Closed</span><span>Online ordering is closed right now. We open again at 7:00 AM. You can still browse the menu.</span></div>
<div class="banner paused" role="status" style="margin-top:var(--s4)"><span class="pill paused"><span class="dot"></span>Paused</span><span><b>When the café is busy:</b> We're busy right now and have paused online orders for a few minutes. Please check back shortly.</span></div>
<p style="margin-top:var(--s5)"><a class="btn secondary" href="menu.html">Browse the menu</a></p>
<p class="muted small">Both messages are shown in place of the order form; the menu stays visible with “Add” buttons disabled.</p></div></section>
""", pill="closed", cart=0)

# 5. Order status
page("order-status.html", "Your order", f"""
<section class="section"><div class="wrap" style="max-width:720px"><div class="eyebrow">Order TTO-0042</div><h1>Thanks, Mika! We've got your order.</h1>
<p class="muted">Pickup today at <b>8:15 AM</b>. Keep this page open — it updates by itself.</p>
<ol class="track" aria-live="polite"><li class="done"><span class="ic">✓</span>Received · 7:58 AM</li><li class="now"><span class="ic">•</span>Being prepared</li><li><span class="ic">3</span>Ready for pickup</li></ol>
<div class="panel" style="margin-top:var(--s5)"><h2 style="font-size:var(--fs-md)">Your order</h2>
<div class="line"><div><b>Caramel Macchiato</b><div class="muted xs">Iced · Oat milk · "Less ice, please"</div></div><span>₱195</span></div>
<div class="line"><div><b>Classic Cinnamon Roll</b></div><span>₱120</span></div>
<div class="total"><span>Total to pay at pickup</span><span>₱315</span></div></div>
<p class="muted small" style="margin-top:var(--s4)">Need to change something? Call the café: (sample) 0000 000 0000.</p></div></section>
""", cart=0)

# 6. Contact
page("contact.html", "Visit us", f"""
<section class="section"><div class="wrap split even"><div><div class="eyebrow">Visit us</div><h1>Find T'TO</h1>
<p><b>Address</b><br>Sample St., Brgy. Sample<br>Santa Rosa, Laguna <span class="sample">Sample address</span></p>
<p><b>Phone</b><br>(sample) 0000 000 0000</p>
<h2 style="font-size:var(--fs-md)">Opening hours</h2>
<table class="t" style="box-shadow:none"><tbody><tr><td>Monday – Sunday</td><td class="num">7:00 AM – 9:00 PM</td></tr><tr><td>Last online order</td><td class="num">8:30 PM</td></tr></tbody></table></div>
<div class="panel" style="display:flex;flex-direction:column;gap:var(--s3)"><div style="aspect-ratio:4/3;border-radius:var(--r-sm);background:repeating-linear-gradient(45deg,#F3E7D3 0 14px,#F8EEDD 14px 28px);display:flex;align-items:center;justify-content:center;text-align:center;color:var(--coffee);font-weight:600">Map: Santa Rosa, Laguna<br><span class="small muted">(town level — no exact pin for the sample address)</span></div>
<a class="btn secondary" href="https://www.google.com/maps/search/?api=1&amp;query=Santa+Rosa+Laguna">Open in Maps</a></div></div></section>
""", active="contact")

# 7. 404
page("404.html", "Page not found", f"""<section class="section"><div class="wrap" style="max-width:640px;text-align:center"><img src="{img('logo', 'French-Style Coffee Uncle Café Badge.png')}" alt="" style="max-width:160px;margin:0 auto var(--s5)">
<h1>We couldn't find that page</h1><p class="muted">It may have moved. Tito suggests a coffee instead.</p><div class="actions" style="justify-content:center"><a class="btn primary" href="menu.html">See the menu</a><a class="btn secondary" href="index.html">Home</a></div></div></section>""", cart=0)

# Team app
def app(name, title, body, active):
    tabs = "".join(f'<a href="{h}"{" class=\"on\"" if active == k else ""}>{t}</a>' for k, h, t in [
        ("orders", "staff-orders.html", "Orders"), ("menu", "admin-menu.html", "Menu"), ("hours", "admin-hours.html", "Opening hours"),
        ("summary", "admin-summary.html", "Daily summary"), ("team", "admin-team.html", "Team")])
    bar = f"""<div class="app"><header class="app-bar"><div class="wrap"><a href="staff-orders.html">T'TO · Café team</a><span class="who">Mika (owner) · <a href="login.html">Sign out</a></span></div></header>
<nav class="app-nav" aria-label="Team"><div class="wrap">{tabs}</div></nav><div class="wrap" style="padding-top:var(--s5);padding-bottom:var(--s7)">{body}</div></div>"""
    page(name, title, bar, plain=True)


page("login.html", "Team sign in", f"""<div class="app"><div class="login"><img src="{img('logo', 'T’TO Coffee and Tea Emblem.png')}" alt="T'TO Coffee and Tea" style="height:56px;margin-bottom:var(--s5)">
<div class="panel"><h1 style="font-size:var(--fs-xl)">Team sign in</h1><p class="muted small">For the café team. Customers don't need an account.</p>
<div class="field"><label for="em">Email</label><input id="em" type="email" autocomplete="username"></div>
<div class="field"><label for="pw">Password</label><input id="pw" type="password" autocomplete="current-password"></div>
<button class="btn primary block">Sign in</button></div></div></div>""", plain=True)


def ocard(no, cls, name, t, lines, note, acts, status):
    li = "".join(f"<li>{x}</li>" for x in lines)
    nt = f'<div class="note">“{note}”</div>' if note else ""
    return f'<article class="ocard {cls}"><div class="top"><span class="no">{no}</span><span class="status {status[0]}">{status[1]}</span></div><div class="small"><b>{name}</b> · pickup {t}</div><ul>{li}</ul>{nt}<div class="acts">{acts}</div></article>'


new = ocard("TTO-0043", "new", "Ana", "8:30 AM", ["1 × Classic Spanish Latte · Hot", "1 × Butter Croissant"], "", '<button class="btn green">Start preparing</button><button class="btn danger sm">Cancel…</button>', ("st-received", "New")) + \
      ocard("TTO-0044", "new", "Jun", "8:40 AM", ["2 × Café Americano · Iced · Extra shot"], "", '<button class="btn green">Start preparing</button><button class="btn danger sm">Cancel…</button>', ("st-received", "New"))
prep = ocard("TTO-0042", "prep", "Mika", "8:15 AM", ["1 × Caramel Macchiato · Iced · Oat milk", "1 × Classic Cinnamon Roll"], "Less ice, please · I'll be in a blue car.", '<button class="btn green">Mark ready</button>', ("st-preparing", "Being prepared"))
ready = ocard("TTO-0041", "ready", "Leo", "8:05 AM", ["1 × Matcha Latte · Iced"], "", '<button class="btn primary">Picked up</button>', ("st-ready", "Ready for pickup"))
app("staff-orders.html", "Orders", f"""
<div style="display:flex;justify-content:space-between;align-items:center;gap:var(--s3);flex-wrap:wrap;margin-bottom:var(--s5)"><div><h1 style="font-size:var(--fs-xl);margin:0">Orders</h1><p class="muted small" style="margin:0">Updates every few seconds · <span class="example">Example orders for the design</span></p></div>
<div style="display:flex;gap:var(--s4);align-items:center;flex-wrap:wrap"><span class="switch"><span class="track2"></span>Taking online orders</span><button class="btn ghost sm">Sold out items (1)</button></div></div>
<div class="board"><section class="col"><h2>New <span class="n">2</span></h2>{new}</section><section class="col"><h2>Being prepared <span class="n">1</span></h2>{prep}</section><section class="col"><h2>Ready for pickup <span class="n">1</span></h2>{ready}</section></div>
""", "orders")

rows = ""
for c in MENU["categories"]:
    for i in c["items"][:3]:
        sold = i["name"] in SOLD_OUT
        rows += f'<tr><td><img class="thumb" src="{img("menu", i["img"])}" alt=""></td><td><b>{e(i["name"])}</b><div class="muted xs">{c["name"]}</div></td><td class="num">{peso(i["price"])}</td><td><span class="switch{" off" if sold else ""}"><span class="track2"></span>{"Sold out" if sold else "Available"}</span></td><td><button class="btn ghost sm">Edit</button></td></tr>'
app("admin-menu.html", "Menu editor", f"""
<div style="display:flex;justify-content:space-between;align-items:center;gap:var(--s3);flex-wrap:wrap;margin-bottom:var(--s5)"><h1 style="font-size:var(--fs-xl);margin:0">Menu</h1><button class="btn primary sm">Add item</button></div>
<div class="split"><div style="overflow-x:auto"><table class="t"><thead><tr><th></th><th>Item</th><th class="num">Price</th><th>Today</th><th></th></tr></thead><tbody>{rows}</tbody></table><p class="muted xs" style="margin-top:var(--s2)">Showing 12 of 25 items in the design.</p></div>
<aside class="panel" aria-label="Edit item"><h2 style="font-size:var(--fs-lg)">Edit Caramel Macchiato</h2>
<div class="field"><label for="a1">Name</label><input id="a1" value="Caramel Macchiato"></div>
<div class="field"><label for="a2">Description</label><textarea id="a2">Espresso, vanilla milk, caramel drizzle</textarea></div>
<div class="field"><label for="a3">Price (₱)</label><input id="a3" value="165" inputmode="decimal"></div>
<fieldset style="border:0;padding:0;margin:0 0 var(--s4)"><legend class="legend">Served</legend><div class="opts" style="margin-top:var(--s2)"><label class="opt on">✓ Hot</label><label class="opt on">✓ Iced</label><label class="opt">Blended</label></div></fieldset>
<fieldset style="border:0;padding:0;margin:0 0 var(--s4)"><legend class="legend">Extras allowed</legend><div class="opts" style="margin-top:var(--s2)"><label class="opt on">✓ Oat milk</label><label class="opt on">✓ Extra shot</label></div></fieldset>
<div class="field"><label for="a4">Photo</label><input id="a4" type="file" accept="image/jpeg,image/png,image/webp"><span class="hint">JPEG, PNG or WebP. Resized automatically.</span></div>
<div class="actions"><button class="btn primary">Save</button><button class="btn secondary">Hide from menu</button></div><p class="muted xs" style="margin-top:var(--s3)">Only the owner can change prices.</p></aside></div>
""", "menu")

days = "".join(f'<tr><td>{d}</td><td><input aria-label="{d} opens" value="7:00 AM" style="width:110px;padding:8px;border:1.5px solid #CDB89A;border-radius:8px"></td><td><input aria-label="{d} closes" value="9:00 PM" style="width:110px;padding:8px;border:1.5px solid #CDB89A;border-radius:8px"></td><td><span class="switch"><span class="track2"></span>Open</span></td></tr>' for d in ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"])
app("admin-hours.html", "Opening hours", f"""
<h1 style="font-size:var(--fs-xl)">Opening hours</h1><p class="muted">Online ordering runs only during these hours, and stops 30 minutes before closing.</p>
<div style="overflow-x:auto"><table class="t"><thead><tr><th>Day</th><th>Opens</th><th>Closes</th><th>Status</th></tr></thead><tbody>{days}</tbody></table></div>
<div class="actions" style="margin-top:var(--s5)"><button class="btn primary">Save hours</button></div><p class="muted xs" style="margin-top:var(--s3)">Hours shown are the sample hours agreed for this project.</p>
""", "hours")

app("admin-summary.html", "Daily summary", f"""
<div style="display:flex;justify-content:space-between;align-items:center;gap:var(--s3);flex-wrap:wrap"><h1 style="font-size:var(--fs-xl);margin:0">Daily summary</h1><div class="field" style="margin:0"><label for="dt" class="xs">Day</label><input id="dt" value="Today" style="min-height:44px"></div></div>
<p class="example" style="margin:var(--s3) 0 var(--s5)">Example figures for the design — not real sales.</p>
<div class="kpis"><div class="kpi"><span class="muted small">Orders</span><b>38</b></div><div class="kpi"><span class="muted small">Sales (picked up)</span><b>₱6,240</b></div><div class="kpi"><span class="muted small">Cancelled</span><b>2</b></div><div class="kpi"><span class="muted small">Average order</span><b>₱164</b></div></div>
<h2 style="font-size:var(--fs-md);margin-top:var(--s6)">Top items</h2>
<div style="overflow-x:auto"><table class="t"><thead><tr><th>Item</th><th class="num">Sold</th><th class="num">Sales</th></tr></thead><tbody>
<tr><td>Classic Spanish Latte</td><td class="num">12</td><td class="num">₱1,740</td></tr><tr><td>Caramel Macchiato</td><td class="num">8</td><td class="num">₱1,320</td></tr><tr><td>Butter Croissant</td><td class="num">9</td><td class="num">₱855</td></tr><tr><td>Strawberry Matcha</td><td class="num">4</td><td class="num">₱720</td></tr></tbody></table></div>
<p class="muted xs" style="margin-top:var(--s3)">Sales count orders marked picked up. Payment is taken at the counter, so this is an order summary, not an accounting record.</p>
""", "summary")

app("admin-team.html", "Team", f"""
<div style="display:flex;justify-content:space-between;align-items:center;gap:var(--s3);flex-wrap:wrap;margin-bottom:var(--s5)"><h1 style="font-size:var(--fs-xl);margin:0">Team</h1><button class="btn primary sm">Add team member</button></div>
<div style="overflow-x:auto"><table class="t"><thead><tr><th>Name</th><th>Role</th><th>Can</th><th></th></tr></thead><tbody>
<tr><td><b>Mika Santos</b></td><td>Owner</td><td class="small">Everything, including prices, hours and team</td><td></td></tr>
<tr><td><b>Shift lead</b> <span class="example">(example)</span></td><td>Staff</td><td class="small">Orders, sold out, pause ordering</td><td><button class="btn ghost sm">Disable</button></td></tr></tbody></table></div>
<p class="muted xs" style="margin-top:var(--s3)">Staff can't change prices, menu items or opening hours.</p>
""", "team")

print("built", sorted(p.name for p in OUT.glob("*.html")))
