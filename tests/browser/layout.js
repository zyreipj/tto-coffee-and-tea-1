/**
 * Runs inside a page and says what is wrong with how it fits: wider than the screen, text that is cut off, spills out of
 * its box or lies on other text, and things to tap that are smaller than 44 x 44 px or lie under something else. It changes nothing on the page.
 */
(() => {
  const SIZE = 43.5, W = window.__width || innerWidth;
  const root = document.scrollingElement;
  const clean = (s) => (s || '').replace(/\s+/g, ' ').trim();
  const say = (e) => {
    const c = typeof e.className === 'string' && e.className ? '.' + e.className.trim().split(/\s+/).join('.') : '';
    return `${e.tagName.toLowerCase()}${e.id && !/\d/.test(e.id) ? '#' + e.id : ''}${c}`;
  };
  const words = (e) => clean(e.getAttribute('aria-label') || e.innerText || e.value || e.placeholder || e.name).slice(0, 50);
  const styles = new Map();
  const css = (e) => { let s = styles.get(e); if (!s) styles.set(e, s = getComputedStyle(e)); return s; };
  const forReaders = (e) => { // text only for screen readers: 1 px, or cut away on purpose
    for (let x = e; x && x !== document.body; x = x.parentElement) {
      const c = css(x);
      if (c.position === 'absolute' && (x.offsetWidth <= 1 || x.offsetHeight <= 1 || (c.clip !== 'auto' && c.clip !== ''))) return true;
    }
    return false;
  };
  const visible = (e) => {
    const r = e.getBoundingClientRect();
    return r.width > 0 && r.height > 0 && e.checkVisibility({ checkOpacity: true, checkVisibilityCSS: true }) && !forReaders(e);
  };
  const found = { wide: [], cut: [], spill: [], overlap: [], small: [], covered: [], links: [], scrolls: [] };
  const add = (k, line) => { if (!found[k].includes(line)) found[k].push(line); };

  // Wider than the screen
  const page = Math.max(root.scrollWidth, document.body.scrollWidth);
  if (page > root.clientWidth + 1 || root.clientWidth > W + 1 || (page > W + 1)) add('wide', `the page is ${page} px wide on a screen of ${W} px`);

  // Text
  const lines = [];
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  for (let n = walker.nextNode(); n; n = walker.nextNode()) {
    if (!n.data.trim()) continue;
    const e = n.parentElement;
    if (['SCRIPT', 'STYLE', 'NOSCRIPT', 'OPTION', 'TITLE'].includes(e.tagName) || !visible(e) || e.closest('.skip')) continue;
    const range = document.createRange();
    range.selectNodeContents(n);
    const size = parseFloat(css(e).fontSize);
    for (const line of range.getClientRects()) {
      if (line.width < 1 || line.height < 1) continue;
      // The letters themselves, without the empty room a font keeps above and below them.
      const middle = (line.top + line.bottom) / 2, r = { left: line.left, right: line.right, width: line.width, top: middle - size * 0.36, bottom: middle + size * 0.36 };
      let hidden = false;
      for (let a = e; a && a !== document.documentElement; a = a.parentElement) {
        const c = css(a), b = a.getBoundingClientRect();
        const x = r.right > b.right + 1.5 || r.left < b.left - 1.5, y = r.bottom > b.bottom + 1.5 || r.top < b.top - 1.5;
        if ((x && ['hidden', 'clip'].includes(c.overflowX)) || (y && ['hidden', 'clip'].includes(c.overflowY))) { add('cut', `${say(e)} "${clean(n.data).slice(0, 50)}" in ${say(a)}`); hidden = true; break; }
        if ((x && /auto|scroll/.test(c.overflowX)) || (y && /auto|scroll/.test(c.overflowY))) { if (x) add('scrolls', `${say(a)} scrolls sideways`); hidden = true; break; }
        if (c.position === 'fixed') break;
      }
      if (hidden) continue;
      if (r.right > W + 1 || r.left < -1) add('wide', `${say(e)} "${clean(n.data).slice(0, 50)}" ends at ${Math.round(r.right)} px`);
      const box = e.closest('button,.btn,.pill,.chip,td,th,.panel,.ticket,.ocard,label,summary') || e, b = box.getBoundingClientRect();
      if (r.right > b.right + 1.5 || r.left < b.left - 1.5 || r.bottom > b.bottom + 1.5 || r.top < b.top - 1.5) add('spill', `${say(e)} "${clean(n.data).slice(0, 50)}" out of ${say(box)}`);
      let floating = false;
      for (let a = e; a && a !== document.body; a = a.parentElement) if (['fixed', 'sticky'].includes(css(a).position)) { floating = true; break; }
      if (!floating) lines.push({ e, r, t: clean(n.data).slice(0, 40) });
    }
  }
  lines.sort((a, b) => a.r.top - b.r.top);
  for (let i = 0; i < lines.length; i++) {
    for (let j = i + 1; j < lines.length && lines[j].r.top < lines[i].r.bottom - 1; j++) {
      const a = lines[i], b = lines[j];
      if (a.e === b.e || a.e.contains(b.e) || b.e.contains(a.e)) continue;
      const x = Math.min(a.r.right, b.r.right) - Math.max(a.r.left, b.r.left), y = Math.min(a.r.bottom, b.r.bottom) - Math.max(a.r.top, b.r.top);
      if (x > 3 && y > 2) add('overlap', `"${a.t}" and "${b.t}"`);
    }
  }

  // Text in a field: what is typed, the example, or the chosen line of a list
  const pen = document.createElement('canvas').getContext('2d');
  for (const e of document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]):not([type=date]):not([type=time]),select')) {
    if (!visible(e)) continue;
    const c = css(e), text = e.tagName === 'SELECT' ? (e.selectedOptions[0]?.text ?? '') : e.placeholder;
    pen.font = `${c.fontStyle} ${c.fontWeight} ${c.fontSize} ${c.fontFamily}`;
    const room = e.clientWidth - parseFloat(c.paddingLeft) - parseFloat(c.paddingRight) - (e.tagName === 'SELECT' ? 16 : 0);
    if (text && pen.measureText(text).width > room + 1) add('cut', `${say(e)} "${text.slice(0, 50)}" needs ${Math.round(pen.measureText(text).width)} px and has ${Math.round(room)}`);
  }

  // Things to tap
  const at = { x: scrollX, y: scrollY };
  for (const e of document.querySelectorAll('a[href],button,summary,select,textarea,input:not([type=hidden]),[role=button]')) {
    if (e.disabled || (window.__tap && !e.closest(window.__tap))) continue;
    const label = e.matches('input[type=checkbox],input[type=radio]') ? e.closest('label') || document.querySelector(`label[for="${CSS.escape(e.id)}"]`) : null;
    const target = label || e;
    if (!visible(target) || e.matches('.skip')) continue;
    const r = target.getBoundingClientRect();
    if (r.width >= SIZE && r.height >= SIZE) continue;
    // Inside a sentence a link is as high as its line. That is normal, and there is nothing to make larger.
    if (e.tagName === 'A' && css(e).display === 'inline' && [...e.parentElement.childNodes].some((n) => n !== e && n.nodeType === 3 && /[A-Za-z]{2}/.test(n.data))) continue;
    // The area that reacts can be larger than what is drawn: try the edges of a square of 44 px.
    target.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'instant' });
    const q = target.getBoundingClientRect(), x = q.left + q.width / 2, y = q.top + q.height / 2, h = SIZE / 2;
    const mine = (px, py) => { const t = document.elementFromPoint(px, py); return !!t && (target.contains(t) || (label === null && !!e.labels && [...e.labels].some((l) => l.contains(t)))); };
    if (!mine(x, y)) { add('covered', `${say(target)} "${words(target)}"`); continue; }
    const wide = q.width >= SIZE || (mine(x - h, y) && mine(x + h, y)), high = q.height >= SIZE || (mine(x, y - h) && mine(x, y + h));
    if (wide && high) continue;
    const plain = e.tagName === 'A' && css(e).display.startsWith('inline') && css(e).backgroundColor === 'rgba(0, 0, 0, 0)' && parseFloat(css(e).borderTopWidth) === 0;
    add(plain ? 'links' : 'small', `${say(target)} "${words(target)}" ${Math.round(q.width)} x ${Math.round(q.height)}`);
  }
  scrollTo({ left: at.x, top: at.y, behavior: 'instant' });
  return found;
})()
