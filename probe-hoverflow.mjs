/** Page-level horizontal overflow: does the DOCUMENT scroll sideways, and who pushes it? */
import { chromium } from 'playwright';

const PAGES = [
  ['home', '/'], ['marketplace', '/2-accueil'], ['cat-metal', '/133-art-du-metal'],
  ['product', '/product/bracelet-en-cuivre-1242.html'], ['cart', '/panier?action=show'],
  ['modele', '/content/10-notre-modele'], ['univers', '/content/13-notre-univers'],
  ['creations', '/content/16-les-creations-twiza'],
  ['khemisset', '/content/11-khemisset'], ['bejaad', '/content/12-bejaad'],
  ['coops', '/module/cooperativemaker/list'], ['contact', '/nous-contacter'],
  ['search', '/recherche?controller=search&s=cuivre'],
];
const langs = (process.argv[2] || 'fr,ar').split(',');
const widths = (process.argv[3] || '1920,1600,1440,1024,768,390').split(',').map(Number);
const only = process.argv[4];
// A page here costs ~30s of deliberate settle waits. Anything past this is wedged.
const DEADLINE = 120000;

const probe = () => {
  const de = document.documentElement;
  const vw = de.clientWidth;
  const over = de.scrollWidth - vw;
  if (over <= 0) return { over: 0, vw, culprits: [] };
  const rtl = getComputedStyle(document.body).direction === 'rtl';
  const path = el => {
    const bits = [];
    for (let e = el; e && e.nodeType === 1 && bits.length < 4; e = e.parentElement) {
      let s = e.tagName.toLowerCase();
      if (e.id) s += '#' + e.id;
      else if (typeof e.className === 'string' && e.className.trim())
        s += '.' + e.className.trim().split(/\s+/).slice(0, 2).join('.');
      bits.unshift(s);
    }
    return bits.join('>');
  };
  const hits = [];
  for (const el of document.querySelectorAll('body *')) {
    const s = getComputedStyle(el);
    if (s.display === 'none' || s.visibility === 'hidden' || s.position === 'fixed') continue;
    const r = el.getBoundingClientRect();
    if (!r.width || !r.height) continue;
    // how far past the viewport edge does this box reach, on the side that is overflowing?
    const past = rtl ? Math.round(-r.left) : Math.round(r.right - vw);
    if (past < 2) continue;
    // Children of a horizontal scroller (the univers rails) stick out BY DESIGN —
    // the scroller clips them, so they cannot be what makes the document scroll.
    let clipped = false;
    for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
      const px = getComputedStyle(p).overflowX;
      if (px === 'auto' || px === 'scroll' || px === 'hidden' || px === 'clip') { clipped = true; break; }
    }
    if (clipped) continue;
    // report only the OUTERMOST offenders: skip if an ancestor already reaches as far
    let covered = false;
    for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
      const pr = p.getBoundingClientRect();
      const ppast = rtl ? Math.round(-pr.left) : Math.round(pr.right - vw);
      if (ppast >= past - 1) { covered = true; break; }
    }
    if (covered) continue;
    hits.push({ p: path(el), past, w: Math.round(r.width), left: Math.round(r.left), right: Math.round(r.right), ox: s.overflowX, pos: s.position, tf: s.transform === 'none' ? '' : 'transform' });
  }
  hits.sort((a, b) => b.past - a.past);
  return { over, vw, rtl, culprits: hits.slice(0, 8) };
};

// Playwright's headless default passes --hide-scrollbars, so the layout viewport
// equals the window and `50vw` breakout bugs are INVISIBLE. Drop that arg: we want
// a real space-taking scrollbar, which is what the user's browser has.
const browser = await chromium.launch({ ignoreDefaultArgs: ['--hide-scrollbars'] });
for (const lang of langs) {
  for (const w of widths) {
    console.log(`\n===== ${lang} @ ${w} =====`);
    for (const [name, url] of PAGES) {
      if (only && name !== only) continue;
      let ctx = null;
      const work = (async () => {
        ctx = await browser.newContext({ viewport: { width: w, height: 900 }, extraHTTPHeaders: { 'Cache-Control': 'no-cache' } });
        const page = await ctx.newPage();
        // networkidle NEVER settles on this site — use domcontentloaded + a settle wait.
        await page.goto(`https://twiza.pro/${lang}${url}`, { waitUntil: 'domcontentloaded', timeout: 60000 });
        await page.waitForTimeout(3500);
        await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
        await page.waitForTimeout(1500);
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.waitForTimeout(500);
        return page.evaluate(probe);
      })();
      work.catch(() => {}); // the deadline may win the race; don't let the loser go unhandled
      // `newContext()` and `newPage()` take NO timeout, so a browser that cannot
      // spawn a renderer hangs the whole run silently rather than failing a page.
      // That is how the 2026-08-08 sweep died 29 minutes into fr@1024.
      let timer;
      const deadline = new Promise((_, rej) => { timer = setTimeout(() => rej(new Error(`WEDGED > ${DEADLINE / 1000}s`)), DEADLINE); });
      let r = null;
      try {
        r = await Promise.race([work, deadline]);
      } catch (e) {
        console.log(`  ${name.padEnd(12)} ERROR ${e.message.split('\n')[0]}`);
      } finally {
        clearTimeout(timer);
        // MUST be finally: the clean-page branch below `continue`s, and a plain
        // close after the try/catch is skipped by it — which leaked one context,
        // and one renderer process, for every page that PASSED. On the wedged
        // path `ctx` may still be pending, so close it whenever it materialises.
        if (ctx) await ctx.close().catch(() => {});
        else work.then(() => ctx && ctx.close().catch(() => {}), () => {});
      }
      if (!r) continue;
      if (!r.over) { console.log(`  ${name.padEnd(12)} —`); continue; }
      console.log(`  ${name.padEnd(12)} DOC OVERFLOWS by ${r.over}px (viewport ${r.vw}${r.rtl ? ', rtl' : ''})`);
      for (const c of r.culprits) console.log(`      +${String(c.past).padStart(5)}px  ${c.p}  [w=${c.w} l=${c.left} r=${c.right} ${c.pos}${c.tf ? ' ' + c.tf : ''}]`);
    }
  }
}
await browser.close();
