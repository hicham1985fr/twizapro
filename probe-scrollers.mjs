/** Every element on the site that renders its own horizontal scrollbar. */
import { chromium } from 'playwright';

const PAGES = [
  ['home', '/'], ['marketplace', '/2-accueil'], ['cat-metal', '/133-art-du-metal'],
  ['product', '/product/bracelet-en-cuivre-1242.html'], ['cart', '/panier?action=show'],
  ['modele', '/content/10-notre-modele'], ['univers', '/content/13-notre-univers'],
  ['khemisset', '/content/11-khemisset'], ['bejaad', '/content/12-bejaad'],
  ['coops', '/module/cooperativemaker/list'], ['contact', '/nous-contacter'],
  ['search', '/recherche?controller=search&s=cuivre'],
];
const lang = process.argv[2] || 'fr';
const widths = (process.argv[3] || '1440,390').split(',').map(Number);

const probe = () => {
  const path = el => {
    const bits = [];
    for (let e = el; e && e.nodeType === 1 && bits.length < 3; e = e.parentElement) {
      let s = e.tagName.toLowerCase();
      if (e.id) s += '#' + e.id;
      else if (typeof e.className === 'string' && e.className.trim()) s += '.' + e.className.trim().split(/\s+/).slice(0, 2).join('.');
      bits.unshift(s);
    }
    return bits.join('>');
  };
  const out = [];
  for (const el of document.querySelectorAll('body *')) {
    const s = getComputedStyle(el);
    if (s.display === 'none' || s.visibility === 'hidden') continue;
    const ox = s.overflowX;
    if (ox !== 'auto' && ox !== 'scroll') continue;
    const overflows = el.scrollWidth > el.clientWidth + 1;
    // a visible bar = scroll always, or auto with actual overflow
    if (ox === 'scroll' || overflows) {
      out.push({ p: path(el), ox, sw: el.scrollWidth, cw: el.clientWidth, sbw: el.offsetHeight - el.clientHeight, gutter: s.scrollbarWidth, overflows });
    }
  }
  return out;
};

const browser = await chromium.launch();
for (const w of widths) {
  console.log(`\n===== ${lang} @ ${w} =====`);
  for (const [name, url] of PAGES) {
    const ctx = await browser.newContext({ viewport: { width: w, height: 900 }, extraHTTPHeaders: { 'Cache-Control': 'no-cache' } });
    const page = await ctx.newPage();
    try {
      await page.goto(`https://twiza.pro/${lang}${url}`, { waitUntil: 'networkidle', timeout: 45000 });
      const r = await page.evaluate(probe);
      if (!r.length) { console.log(`  ${name.padEnd(12)} —`); continue; }
      console.log(`  ${name.padEnd(12)} ${r.length} scroller(s)`);
      for (const c of r) console.log(`      ${c.p}  overflow-x:${c.ox} scrollbar-width:${c.gutter}  ${c.cw}→${c.sw}${c.overflows ? '' : '  (no overflow: bar is permanent)'}`);
    } catch (e) { console.log(`  ${name.padEnd(12)} ERROR ${e.message.split('\n')[0]}`);
    } finally {
      // Same defect probe-hoverflow.mjs carried: the clean branch above `continue`s
      // past a close placed after the try/catch, so only FAILING pages were closed
      // and a passing sweep leaked a renderer per page. See gotcha #9.
      await ctx.close();
    }
  }
}
await browser.close();
