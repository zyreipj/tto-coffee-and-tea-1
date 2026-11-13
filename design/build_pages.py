"""Builds the T'TO page designs (static HTML, v2 "modern + warm") from design/menu.json.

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
items = {i["name"]: i for c in MENU["categories"] for i in c["items"]}


def img(folder, name):
    return f"{IMG}/{folder}/" + urllib.parse.quote(name)


def peso(n):
    return f"₱{n:,}"


# Inline SVG icons (one stroke style, 24px grid). Decorative: aria-hidden.
_P = {
    "bag": '<path d="M6 7h12l-1 13H7L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/>',
    "clock": '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    "pin": '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/>',
    "phone": '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/>',
    "check": '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
    "menu": '<path d="M4 7h16M4 12h16M4 17h16"/>',
    "alert": '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.01"/>',
    "cup": '<path d="M4 8h13v5a6 6 0 0 1-6 6h-1a6 6 0 0 1-6-6V8Z"/><path d="M17 10h1.5a2.5 2.5 0 0 1 0 5H17"/><path d="M8 3v2M12 3v2"/>',
    "pause": '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>',
    "note": '<path d="M5 4h14v12l-4 4H5z"/><path d="M15 20v-4h4"/>',
    "plus": '<path d="M12 5v14M5 12h14"/>',
    "minus": '<path d="M5 12h14"/>',
    "cash": '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
}


def ic(name, cls="icon"):
    return f'<svg class="{cls}" viewBox="0 0 24 24" aria-hidden="true">{_P[name]}</svg>'


HEAD = """<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>{title} | T'TO Coffee and Tea</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,600;0,9..144,700;1,9..144,600&family=Source+Sans+3:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="tto.css"><script>document.documentElement.classList.add('js')</script><script src="tto.js" defer></script></head>"""

CHIPS = {
    "open": ('', "Open until 9:00 PM"),
    "paused": ("paused", "Ordering paused"),
    "closed": ("closed", "Closed, opens 7:00 AM"),
}


def chip(state):
    cls, text = CHIPS[state]
    return f'<span class="status-chip {cls}"><span class="pulse" aria-hidden="true"></span>{text}</span>'


def header(active="", state="open", cart=2):
    nav = "".join(
        f'<a href="{h}"{" aria-current=\"page\"" if active == k else ""}>{t}</a>'
        for k, h, t in [("menu", "menu.html", "Menu"), ("about", "about.html", "About"), ("contact", "contact.html", "Visit us")]
    )
    return f"""<a class="skip" href="#main">Skip to content</a>
<header class="site-header"><div class="wrap">
<a class="logo" href="index.html"><img src="{img('logo', 'T’TO Coffee and Tea Emblem.png')}" alt="T'TO Coffee and Tea" width="120" height="44"></a>
<nav class="nav" aria-label="Main">{nav}</nav>
<div class="head-actions">{chip(state)}<a class="cart-btn" href="order.html">{ic('bag')}Order <span class="count" data-count aria-label="{cart} items in your order">{cart}</span></a><button class="menu-toggle" aria-label="Open menu">{ic('menu')}</button></div>
</div></header>"""


FOOTER = f"""<footer class="site-footer"><div class="wrap">
<p class="big">See you at the counter.</p>
<div class="cols">
<div><h4>T'TO Coffee and Tea</h4><p class="small">Your neighbourhood café in Santa Rosa, Laguna since 2021. Order ahead for pickup and pay when you collect.</p></div>
<div><h4>Visit</h4><p class="small">Sample St., Brgy. Sample<br>Santa Rosa, Laguna <span class="sample">Sample</span><br>Daily, 7:00 AM to 9:00 PM</p></div>
<div><h4>Explore</h4><p class="small"><a href="menu.html">Menu</a><br><a href="order.html">Order for pickup</a><br><a href="about.html">About</a><br><a href="contact.html">Visit us</a></p></div>
</div><div class="fine">© 2026 T'TO Coffee and Tea. Concept project / demonstration business. Café details shown are samples.</div></div></footer>"""


def page(name, title, body, active="", state="open", cart=2, plain=False, bar=False):
    top = "" if plain else header(active, state, cart)
    foot = "" if plain else FOOTER
    cls = ' class="has-order-bar"' if bar else ""
    order_bar = f'<a class="order-bar" href="order.html"><span><b data-count-text>{cart} items</b> in your order</span><span class="go">View order</span></a>' if bar else ""
    (OUT / name).write_text(f"{HEAD.format(title=e(title))}<body{cls}>{top}<main id=\"main\">{body}</main>{foot}{order_bar}</body></html>", encoding="utf-8")


def add_btn(it, light=False):
    if it["name"] in SOLD_OUT:
        return '<span class="soldout-tag">Sold out today</span>'
    style = "light" if light else "primary"
    return f'<button class="btn {style} sm add" data-add aria-label="Add {e(it["name"])} to your order"><span class="label">Add</span><span class="done">{ic("check")}Added</span></button>'


def temps(it):
    t = it.get("temps") or []
    if not t:
        return ""
    label = {"Blended": "Blended"}
    chips = "".join(f'<span class="chip">{label.get(x, x)}{" only" if len(t) == 1 and x != "Blended" else ""}</span>' for x in t)
    return f'<div class="chips">{chips}</div>'


def item_row(it, folder="menu"):
    sold = it["name"] in SOLD_OUT
    poster = " poster" if it.get("crop") else ""
    return f"""<li class="item{" soldout" if sold else ""}"><div class="thumb{poster}"><img src="{img(folder, it['img'])}" alt="" loading="lazy" width="88" height="106"></div>
<div><div class="top"><h3>{e(it['name'])}</h3><span class="leader" aria-hidden="true"></span><span class="price">{peso(it['price'])}</span></div>
<p class="desc">{e(it['desc'])}</p><div class="row">{temps(it)}{add_btn(it)}</div></div></li>"""


def tile(it, cls="", folder="menu"):
    poster = " poster" if it.get("crop") else ""
    dark = "hero-tile" in cls
    return f"""<article class="tile {cls}"><div class="ph{poster}"><img src="{img(folder, it['img'])}" alt="{e(it['name'])}" loading="lazy"></div>
<div class="bd"><h3>{e(it['name'])}</h3><p>{e(it['desc'])}</p>
<div class="foot"><span class="price">{peso(it['price'])}</span>{add_btn(it, light=dark)}</div></div></article>"""


# 1. Home
bento = tile(items["Classic Spanish Latte"], "big hero-tile") + "".join(
    tile(items[n]) for n in ["Caramel Macchiato", "Strawberry Matcha", "Classic Cinnamon Roll", "Matcha Latte"])
take_home = "".join(item_row(items[n]) for n in ["House Blend", "Sunrise Arabica", "Midnight Espresso", "Breakfast Tea"])
page("index.html", "Home", f"""
<section class="hero on-dark"><div class="wrap">
<div>
<div data-in style="--d:0">{chip('open')}</div>
<h1 data-in style="--d:1"><span class="ln">Your</span><span class="ln">neighbourhood</span><span class="ln">café.</span></h1>
<p class="tagline" data-in style="--d:2">Coffee, tea and pastries in Santa Rosa since 2021</p>
<p class="intro" data-in style="--d:3">Good coffee, comforting tea and freshly baked pastries, made with care at T'TO. See what's on today and order ahead. Your order will be waiting when you arrive.</p>
<div class="actions" data-in style="--d:4"><a class="btn light" href="order.html">{ic('bag')}Order for pickup</a><a class="btn outline" href="menu.html">See the menu</a></div>
<div class="facts" data-in style="--d:5"><div><b>7 AM to 9 PM</b>Open daily</div><div><b>15 minutes</b>Earliest pickup</div><div><b>Cash or GCash</b>Pay at the counter</div></div>
</div>
<div class="arch" data-in style="--d:2"><img src="{img('hero', 'Golden Light Coffee Shop.png')}" alt="Inside the café: sunlit tables and the coffee counter" width="460" height="575">
<div class="badge"><img src="{img('logo', 'French-Style Coffee Uncle Café Badge.png')}" alt="">Say hi to Tito</div></div>
</div></section>

<section class="section"><div class="wrap">
<div class="section-head"><h2>Order ahead in three steps</h2></div>
<ol class="steps"><li><h3>Choose</h3><p class="muted">Pick your drinks and pastries, hot or iced, with any extras.</p></li>
<li><h3>Pick a time</h3><p class="muted">Choose when you'll come by, from 15 minutes from now.</p></li>
<li><h3>Collect and pay</h3><p class="muted">Pay at the counter by cash or GCash. We'll show you when it's ready.</p></li></ol></div></section>

<section class="section band"><div class="wrap">
<div class="section-head"><h2>Today's favourites</h2><a class="btn outline sm" href="menu.html">Full menu</a></div>
<div class="bento favs">{bento}</div></div></section>

<section class="section"><div class="wrap split even" style="align-items:start">
<div><h2>Take T'TO home</h2><p class="lede">Three coffee roasts in 250 g bags, and four teas in boxes of ten bags.</p>
<div class="arch" style="max-width:360px;aspect-ratio:1/1;margin-top:var(--s5)"><img src="{img('hero', 'Artisanal Coffee Trio with Pouring Espresso.png')}" alt="Espresso pouring into a cup beside iced coffees" loading="lazy"></div></div>
<ul class="board">{take_home}</ul></div></section>

<section class="section band"><div class="wrap split even" style="align-items:center">
<div><h2>Come say hello</h2>
<p class="lede">Sample St., Brgy. Sample, Santa Rosa, Laguna <span class="sample">Sample address</span></p>
<p>Open daily, 7:00 AM to 9:00 PM. Last online order 8:30 PM.</p>
<a class="btn primary" href="contact.html">{ic('pin')}Directions and hours</a></div>
<div class="tile" style="box-shadow:var(--e2)"><div class="ph" style="aspect-ratio:16/10"><img src="{img('hero', 'Cozy Café Drinks in Sunlight.png')}" alt="Coffee drinks on a sunlit café table" loading="lazy"></div></div>
</div></section>
""", active="home", bar=True)

# 2. About
page("about.html", "About", f"""
<section class="hero on-dark"><div class="wrap">
<div><h1 data-in style="--d:0">Meet T'TO</h1>
<p class="tagline" data-in style="--d:1">A neighbourhood café in Santa Rosa, Laguna, since 2021</p>
<p class="intro" data-in style="--d:2">We serve espresso drinks, matcha, tea and freshly baked pastries to the neighbours, students, workers and families who stop by every day.</p>
<div class="actions" data-in style="--d:3"><a class="btn light" href="order.html">{ic('bag')}Order for pickup</a><a class="btn outline" href="menu.html">See the menu</a></div></div>
<div class="arch" data-in style="--d:1;max-width:380px;background:#000"><img src="{img('logo', 'French-Style Coffee Uncle Café Badge.png')}" alt="Tito, the T'TO mascot, in his black hat with a cup of coffee" style="object-fit:contain;padding:10%"></div>
</div></section>
<section class="section"><div class="wrap split even" style="align-items:center">
<div><h2>Say hi to Tito</h2><p class="lede">Our moustached uncle in the black hat says it best: come in, slow down, and enjoy something good.</p>
<p>Prefer to order ahead? You can now order online and pick up at the counter. Your order will be waiting when you arrive.</p></div>
<div class="tile" style="box-shadow:var(--e2)"><div class="ph" style="aspect-ratio:4/3"><img src="{img('hero/cropped-from-collage', 'panel-04.png')}" alt="The café interior" loading="lazy"></div></div>
</div></section>
<section class="section band"><div class="wrap"><div class="section-head"><h2>What we serve</h2></div>
<div class="bento three">
<article class="tile"><div class="ph"><img src="{img('menu', items['Classic Spanish Latte']['img'])}" alt="" loading="lazy"></div><div class="bd"><h3>Coffee drinks</h3><p>Spanish latte, macchiato, mocha, cold brew and more.</p></div></article>
<article class="tile"><div class="ph"><img src="{img('menu', items['Matcha Latte']['img'])}" alt="" loading="lazy"></div><div class="bd"><h3>Matcha and tea</h3><p>Matcha lattes and our Honey Citrus Tea.</p></div></article>
<article class="tile"><div class="ph poster"><img src="{img('menu', items['Classic Cinnamon Roll']['img'])}" alt="" loading="lazy"></div><div class="bd"><h3>Pastries</h3><p>Croissants, cinnamon rolls, cheesecake and cookies.</p></div></article>
</div></div></section>
""", active="about", bar=True)

# 3. Menu
cats = "".join(f'<a href="#{c["slug"]}"{" class=\"on\"" if i == 0 else ""}>{c["name"]}</a>' for i, c in enumerate(MENU["categories"]))
secs = ""
for c in MENU["categories"]:
    note = f'<span class="count">{c["note"]}</span>' if c.get("note") else f'<span class="count">{len(c["items"])} items</span>'
    extra = '<p class="muted small">One size. Hot or iced at the same price. Extras for coffee and matcha drinks: oat milk +₱30, extra shot +₱40.</p>' if c["slug"] == "drinks" else ""
    band = " band" if c["slug"] in ("beans", "pastries") else ""
    secs += f'<section class="menu-cat{band}" id="{c["slug"]}"><div class="wrap"><h2>{c["name"]} {note}</h2>{extra}<ul class="board two">' + "".join(item_row(i) for i in c["items"]) + "</ul></div></section>"
page("menu.html", "Menu", f"""
<section class="section tight"><div class="wrap"><h1>Our menu</h1>
<p class="lede">Everything is available for pickup. Prices in Philippine pesos. Items marked sold out are back tomorrow.</p></div></section>
<nav class="cat-nav" aria-label="Menu sections"><div class="wrap">{cats}</div></nav>{secs}
""", active="menu", bar=True)

# 4. Order (cart + checkout)
mac = items["Caramel Macchiato"]
page("order.html", "Order for pickup", f"""
<section class="section tight"><div class="wrap"><h1>Your order</h1>
<div class="notice ok" role="status">{ic('clock')}<span>We're taking orders until 8:30 PM. Earliest pickup is 15 minutes from now.</span></div>
<div class="split" style="margin-top:var(--s5)">
<div class="panel"><div style="display:flex;gap:var(--s4);align-items:center">
<div class="thumb" style="width:88px;height:106px;border-radius:999px 999px 14px 14px;overflow:hidden;flex:none;box-shadow:var(--e1)"><img src="{img('menu', mac['img'])}" alt="" style="width:100%;height:100%;object-fit:cover"></div>
<div style="min-width:0"><h2 style="font-size:var(--fs-lg);margin-bottom:var(--s1)">{mac['name']}</h2><p class="muted small" style="margin:0">{mac['desc']}</p><span class="price">{peso(mac['price'])}</span></div></div>
<hr style="border:0;border-top:1px solid var(--line);margin:var(--s5) 0">
<fieldset style="border:0;padding:0;margin:0 0 var(--s5)"><legend class="legend">Hot or iced</legend><div class="seg" role="radiogroup" style="margin-top:var(--s2)"><label>Hot</label><label class="on">Iced</label></div></fieldset>
<fieldset style="border:0;padding:0;margin:0 0 var(--s5)"><legend class="legend">Extras <span class="muted small">(optional)</span></legend><div class="toggles" style="margin-top:var(--s2)"><label class="tg on"><span class="box">{ic('check')}</span>Oat milk +₱30</label><label class="tg"><span class="box"></span>Extra shot +₱40</label></div></fieldset>
<div class="field"><label for="note1">Note for this drink <span class="muted small">(optional)</span></label><input id="note1" value="Less ice, please"></div>
<div style="display:flex;justify-content:space-between;align-items:center;gap:var(--s3);flex-wrap:wrap"><div class="qty"><button aria-label="One less">{ic('minus')}</button><span>1</span><button aria-label="One more">{ic('plus')}</button></div>
<button class="btn primary add" data-add><span class="label">Add to order, ₱195</span><span class="done">{ic('check')}Added</span></button></div></div>
<aside class="panel" aria-label="Order summary"><h2 style="font-size:var(--fs-lg)">Summary</h2>
<div class="line"><div><b>Caramel Macchiato</b><div class="muted xs">Iced, oat milk. Note: “Less ice, please”</div></div><span>₱195</span></div>
<div class="line"><div><b>Classic Cinnamon Roll</b><div class="muted xs">1 ×</div></div><span>₱120</span></div>
<div class="total"><span>Total</span><span>₱315</span></div><p class="muted xs" style="margin-top:var(--s2);display:flex;gap:6px;align-items:center">{ic('cash')}Pay when you pick up: cash or GCash.</p>
<hr style="border:0;border-top:1px solid var(--line);margin:var(--s4) 0">
<div class="field"><label for="nm">Your name</label><input id="nm" value="Mika" autocomplete="name"></div>
<div class="field err"><label for="ph">Mobile number</label><input id="ph" value="0917" inputmode="tel" autocomplete="tel" aria-invalid="true" aria-describedby="phe"><span class="err-msg" id="phe">{ic('alert')}Enter a full mobile number, like 0917 123 4567.</span></div>
<div class="field"><label for="tm">Pickup time</label><select id="tm"><option>Today, 8:15 AM (earliest)</option><option>Today, 8:30 AM</option><option>Today, 8:45 AM</option></select></div>
<div class="field"><label for="on">Note for the café <span class="muted small">(optional)</span></label><textarea id="on">I'll be in a blue car.</textarea></div>
<p class="hint">We use your name and phone number only to prepare your order and contact you about it.</p>
<button class="btn primary block">Send order</button></aside></div></div></section>
""", cart=2)

# 4b. Order closed / paused states
page("order-closed.html", "Ordering closed", f"""
<section class="section tight"><div class="wrap" style="max-width:820px"><h1>Ordering is closed right now</h1>
<div class="notice closed" role="status">{ic('clock')}<span>Online ordering is closed right now. We open again at 7:00 AM. You can still browse the menu.</span></div>
<h2 style="font-size:var(--fs-md);margin-top:var(--s6)">When the café is busy</h2>
<div class="notice paused" role="status">{ic('pause')}<span>We're busy right now and have paused online orders for a few minutes. Please check back shortly.</span></div>
<p style="margin-top:var(--s5)"><a class="btn primary" href="menu.html">Browse the menu</a></p>
<p class="muted small">Both messages replace the order form. The menu stays visible with its Add buttons turned off.</p></div></section>
""", state="closed", cart=0)

# 5. Order status
page("order-status.html", "Your order", f"""
<section class="section tight"><div class="wrap" style="max-width:760px">
<div class="status-hero on-dark" aria-live="polite"><p class="small" style="color:#DCCAB0;margin-bottom:var(--s2)">Order TTO-0042</p>
<h1>Thanks, Mika! We're preparing your order.</h1>
<p style="color:#EADCC6;margin:0">Pickup today at <b style="color:var(--crema)">8:15 AM</b>. Keep this page open; it updates by itself.</p>
<div class="progress" role="img" aria-label="Step 2 of 3: being prepared"><span class="seg-bar"><i></i></span><span class="seg-bar now"><i></i></span><span class="seg-bar todo"><i></i></span></div>
<div class="steps-labels"><span>Received, 7:58 AM</span><span class="now">Being prepared</span><span>Ready for pickup</span></div></div>
<div class="panel" style="margin-top:var(--s5)"><h2 style="font-size:var(--fs-md)">Your order</h2>
<div class="line"><div><b>Caramel Macchiato</b><div class="muted xs">Iced, oat milk. Note: “Less ice, please”</div></div><span>₱195</span></div>
<div class="line"><div><b>Classic Cinnamon Roll</b></div><span>₱120</span></div>
<div class="total"><span>To pay at pickup</span><span>₱315</span></div></div>
<p class="muted small" style="margin-top:var(--s4);display:flex;gap:8px;align-items:center">{ic('phone')}Need to change something? Call the café: (sample) 0000 000 0000.</p></div></section>
""", cart=0)

# 6. Contact
page("contact.html", "Visit us", f"""
<section class="section tight"><div class="wrap split even">
<div><h1>Find T'TO</h1>
<p style="display:flex;gap:12px">{ic('pin')}<span><b>Address</b><br>Sample St., Brgy. Sample<br>Santa Rosa, Laguna <span class="sample">Sample address</span></span></p>
<p style="display:flex;gap:12px">{ic('phone')}<span><b>Phone</b><br>(sample) 0000 000 0000</span></p>
<h2 style="font-size:var(--fs-md);display:flex;gap:10px;align-items:center;margin-top:var(--s5)">{ic('clock')}Opening hours</h2>
<table class="t"><tbody><tr><td>Monday to Sunday</td><td class="num">7:00 AM to 9:00 PM</td></tr><tr><td>Last online order</td><td class="num">8:30 PM</td></tr></tbody></table></div>
<div class="panel" style="display:flex;flex-direction:column;gap:var(--s3)"><div style="aspect-ratio:4/3;border-radius:var(--r-md);background:radial-gradient(circle at 50% 45%,#F3E3C6 0 18%,transparent 19%),repeating-linear-gradient(0deg,#F6ECDB 0 38px,#EFE2CB 38px 40px),repeating-linear-gradient(90deg,transparent 0 38px,#EFE2CB 38px 40px);display:flex;align-items:center;justify-content:center;text-align:center;color:var(--coffee);font-weight:600;flex-direction:column;gap:6px">{ic('pin')}Map: Santa Rosa, Laguna<span class="small muted">Town level. No exact pin for the sample address.</span></div>
<a class="btn outline" href="https://www.google.com/maps/search/?api=1&amp;query=Santa+Rosa+Laguna">Open in Maps</a></div></div></section>
""", active="contact")

# 7. 404
page("404.html", "Page not found", f"""<section class="section"><div class="wrap" style="max-width:640px;text-align:center">
<div class="arch" style="width:180px;margin:0 auto var(--s5);background:#000"><img src="{img('logo', 'French-Style Coffee Uncle Café Badge.png')}" alt="" style="object-fit:contain;padding:14%"></div>
<h1>We couldn't find that page</h1><p class="muted">It may have moved. Tito suggests a coffee instead.</p><div class="actions" style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap"><a class="btn primary" href="menu.html">See the menu</a><a class="btn outline" href="index.html">Home</a></div></div></section>""", cart=0)


# Team app
def app(name, title, body, active):
    tabs = "".join(f'<a href="{h}"{" class=\"on\"" if active == k else ""}>{t}</a>' for k, h, t in [
        ("orders", "staff-orders.html", "Orders"), ("menu", "admin-menu.html", "Menu"), ("hours", "admin-hours.html", "Opening hours"),
        ("summary", "admin-summary.html", "Daily summary"), ("team", "admin-team.html", "Team")])
    bar = f"""<div class="app"><header class="app-bar"><div class="wrap"><a href="staff-orders.html">{ic('cup')} T'TO café team</a><span class="who">Mika (owner) · <a href="login.html">Sign out</a></span></div></header>
<nav class="app-nav" aria-label="Team"><div class="wrap">{tabs}</div></nav><div class="wrap" style="padding-top:var(--s5);padding-bottom:var(--s7)">{body}</div></div>"""
    page(name, title, bar, plain=True)


page("login.html", "Team sign in", f"""<div class="app"><div class="login"><img src="{img('logo', 'T’TO Coffee and Tea Emblem.png')}" alt="T'TO Coffee and Tea" style="height:56px;margin-bottom:var(--s5)">
<div class="panel"><h1 style="font-size:var(--fs-xl)">Team sign in</h1><p class="muted small">For the café team. Customers don't need an account.</p>
<div class="field"><label for="em">Email</label><input id="em" type="email" autocomplete="username"></div>
<div class="field"><label for="pw">Password</label><input id="pw" type="password" autocomplete="current-password"></div>
<button class="btn primary block">Sign in</button></div></div></div>""", plain=True)


def ocard(no, cls, name, t, lines, note, acts, extra=""):
    li = "".join(f"<li>{x}</li>" for x in lines)
    nt = f'<div class="note">{ic("note")}<span>“{note}”</span></div>' if note else ""
    return f'<article class="ocard {cls} {extra}"><div class="top"><span class="no">{no}</span><span class="when">{ic("clock")}{t}</span></div><div class="who">{name}{" <span class=\"tag-new\">Just in</span>" if "just-in" in extra else ""}</div><ul>{li}</ul>{nt}<div class="acts">{acts}</div></article>'


start = '<button class="btn green">Start preparing</button><button class="btn danger sm" aria-label="Cancel order">Cancel</button>'
new = ocard("0044", "new", "Jun", "8:40 AM", ["2 × Café Americano <span>Iced, extra shot</span>"], "", start, "just-in") + \
      ocard("0043", "new", "Ana", "8:30 AM", ["1 × Classic Spanish Latte <span>Hot</span>", "1 × Butter Croissant"], "", start)
prep = ocard("0042", "prep", "Mika", "8:15 AM", ["1 × Caramel Macchiato <span>Iced, oat milk</span>", "1 × Classic Cinnamon Roll"], "Less ice, please. I'll be in a blue car.", '<button class="btn green">Mark ready</button>')
ready = ocard("0041", "ready", "Leo", "8:05 AM", ["1 × Matcha Latte <span>Iced</span>"], "", '<button class="btn primary">Picked up</button>')
app("staff-orders.html", "Orders", f"""
<div class="toolbar"><div><h1>Orders</h1><p class="muted small" style="margin:0">Updates every few seconds. <span class="example">Example orders for the design.</span></p></div>
<div style="display:flex;gap:var(--s3);align-items:center;flex-wrap:wrap"><span class="switch" role="switch" aria-checked="true"><span class="track"></span>Taking online orders</span><button class="btn quiet sm">Sold out items (1)</button></div></div>
<div class="cols3"><section class="col"><h2>New <span class="n">2</span></h2>{new}</section><section class="col"><h2>Being prepared <span class="n">1</span></h2>{prep}</section><section class="col"><h2>Ready for pickup <span class="n">1</span></h2>{ready}</section></div>
""", "orders")

rows = ""
for c in MENU["categories"]:
    for i in c["items"][:3]:
        sold = i["name"] in SOLD_OUT
        rows += f'<tr><td><img class="thumb-s" src="{img("menu", i["img"])}" alt=""></td><td><b>{e(i["name"])}</b><div class="muted xs">{c["name"]}</div></td><td class="num">{peso(i["price"])}</td><td><span class="mini{" off" if sold else ""}"><span class="track"></span>{"Sold out" if sold else "Available"}</span></td><td><button class="btn quiet sm">Edit</button></td></tr>'
app("admin-menu.html", "Menu editor", f"""
<div class="toolbar"><h1>Menu</h1><button class="btn primary sm">{ic('plus')}Add item</button></div>
<div class="split"><div style="overflow-x:auto"><table class="t"><thead><tr><th><span class="sr">Photo</span></th><th>Item</th><th class="num">Price</th><th>Today</th><th><span class="sr">Actions</span></th></tr></thead><tbody>{rows}</tbody></table><p class="muted xs" style="margin-top:var(--s2)">Showing 12 of 25 items in the design.</p></div>
<aside class="panel" aria-label="Edit item"><h2 style="font-size:var(--fs-lg)">Edit Caramel Macchiato</h2>
<div class="field"><label for="a1">Name</label><input id="a1" value="Caramel Macchiato"></div>
<div class="field"><label for="a2">Description</label><textarea id="a2">Espresso, vanilla milk, caramel drizzle</textarea></div>
<div class="field"><label for="a3">Price (₱)</label><input id="a3" value="165" inputmode="decimal"></div>
<fieldset style="border:0;padding:0;margin:0 0 var(--s4)"><legend class="legend">Served</legend><div class="toggles" style="margin-top:var(--s2)"><label class="tg on"><span class="box">{ic('check')}</span>Hot</label><label class="tg on"><span class="box">{ic('check')}</span>Iced</label><label class="tg"><span class="box"></span>Blended</label></div></fieldset>
<fieldset style="border:0;padding:0;margin:0 0 var(--s4)"><legend class="legend">Extras allowed</legend><div class="toggles" style="margin-top:var(--s2)"><label class="tg on"><span class="box">{ic('check')}</span>Oat milk</label><label class="tg on"><span class="box">{ic('check')}</span>Extra shot</label></div></fieldset>
<div class="field"><label for="a4">Photo</label><input id="a4" type="file" accept="image/jpeg,image/png,image/webp"><span class="hint">JPEG, PNG or WebP. Resized automatically.</span></div>
<div style="display:flex;gap:12px;flex-wrap:wrap"><button class="btn primary">Save</button><button class="btn quiet">Hide from menu</button></div><p class="muted xs" style="margin-top:var(--s3)">Only the owner can change prices.</p></aside></div>
""", "menu")

days = "".join(f'<tr><td><b>{d}</b></td><td><input aria-label="{d} opens" value="7:00 AM" style="width:110px;padding:10px;border:1.5px solid #D9C4A3;border-radius:12px;font:inherit"></td><td><input aria-label="{d} closes" value="9:00 PM" style="width:110px;padding:10px;border:1.5px solid #D9C4A3;border-radius:12px;font:inherit"></td><td><span class="mini"><span class="track"></span>Open</span></td></tr>' for d in ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"])
app("admin-hours.html", "Opening hours", f"""
<div class="toolbar"><div><h1>Opening hours</h1><p class="muted" style="margin:0">Online ordering runs only during these hours, and stops 30 minutes before closing.</p></div><button class="btn primary sm">Save hours</button></div>
<div style="overflow-x:auto"><table class="t"><thead><tr><th>Day</th><th>Opens</th><th>Closes</th><th>Status</th></tr></thead><tbody>{days}</tbody></table></div>
<p class="muted xs" style="margin-top:var(--s3)">Hours shown are the sample hours agreed for this project.</p>
""", "hours")

top_items = [("Classic Spanish Latte", 12, 1740), ("Butter Croissant", 9, 855), ("Caramel Macchiato", 8, 1320), ("Strawberry Matcha", 4, 720)]
bars = "".join(f'<div class="bar"><span>{n}</span><span class="b"><i style="width:{q / 12 * 100:.0f}%;animation-delay:{k * 80}ms"></i></span><span class="num"><b>{q}</b> · {peso(s)}</span></div>' for k, (n, q, s) in enumerate(top_items))
app("admin-summary.html", "Daily summary", f"""
<div class="toolbar"><div><h1>Daily summary</h1><p class="example" style="margin:0">Example figures for the design, not real sales.</p></div><div class="field" style="margin:0"><label for="dt" class="xs">Day</label><input id="dt" value="Today" style="min-height:44px"></div></div>
<div class="kpis"><div class="kpi lead"><span class="small">Sales (picked up)</span><b>₱6,240</b></div><div class="kpi"><span class="muted small">Orders</span><b>38</b></div><div class="kpi"><span class="muted small">Average order</span><b>₱164</b></div><div class="kpi"><span class="muted small">Cancelled</span><b>2</b></div></div>
<div class="panel" style="margin-top:var(--s5)"><h2 style="font-size:var(--fs-md)">Top items</h2><div class="bars">{bars}</div></div>
<p class="muted xs" style="margin-top:var(--s3)">Sales count orders marked picked up. Payment is taken at the counter, so this is an order summary, not an accounting record.</p>
""", "summary")

app("admin-team.html", "Team", f"""
<div class="toolbar"><h1>Team</h1><button class="btn primary sm">{ic('plus')}Add team member</button></div>
<div style="overflow-x:auto"><table class="t"><thead><tr><th>Name</th><th>Role</th><th>Can</th><th><span class="sr">Actions</span></th></tr></thead><tbody>
<tr><td><b>Mika Santos</b></td><td>Owner</td><td class="small">Everything, including prices, hours and team</td><td></td></tr>
<tr><td><b>Shift lead</b> <span class="example">(example)</span></td><td>Staff</td><td class="small">Orders, sold out, pause ordering</td><td><button class="btn quiet sm">Disable</button></td></tr></tbody></table></div>
<p class="muted xs" style="margin-top:var(--s3)">Staff can't change prices, menu items or opening hours.</p>
""", "team")

print("built", sorted(p.name for p in OUT.glob("*.html")))
