// Does the quick-order form inside the quickview modal get its stylesheet?
// Opens a catalog page, fires the quickview, then reports whether
// quickorder-form.css is present in the document and how #qo-box renders.
import { chromium } from 'playwright';
const url = process.argv[2] || 'https://twiza.pro/fr/';
const b = await chromium.launch();
const p = await b.newPage({ viewport: { width: 1440, height: 1000 } });
await p.goto(url, { waitUntil: 'networkidle' });

const before = await p.evaluate(() =>
  [...document.querySelectorAll('link[rel=stylesheet]')].map(l => l.href).filter(h => /quickorder/.test(h)));

const trigger = await p.$('.quick-view');
if (!trigger) { console.log('no .quick-view trigger on ' + url); await b.close(); process.exit(0); }
await trigger.evaluate(el => el.click());
await p.waitForSelector('.quickview.show, .modal.quickview', { timeout: 10000 }).catch(() => {});
await p.waitForTimeout(2500);

const out = await p.evaluate(() => {
  const box = document.querySelector('.quickview #qo-box') || document.querySelector('#qo-box');
  const css = [...document.querySelectorAll('link[rel=stylesheet]')].map(l => l.href).filter(h => /quickorder/.test(h));
  if (!box) return { css, box: null, modal: !!document.querySelector('.quickview') };
  const cs = getComputedStyle(box);
  const r = box.getBoundingClientRect();
  const hdr = box.querySelector('.qo-hdr');
  const btn = box.querySelector('#qo-btn');
  const btnCs = btn && getComputedStyle(btn);
  return {
    css,
    styled: cs.borderTopWidth !== '0px',
    box: { w: Math.round(r.width), h: Math.round(r.height), border: cs.borderTopWidth + ' ' + cs.borderTopColor },
    hdrBg: hdr && getComputedStyle(hdr).backgroundColor,
    btn: btnCs && { w: Math.round(btn.getBoundingClientRect().width), bg: btnCs.backgroundColor, display: btnCs.display },
    spinVisible: btn && getComputedStyle(btn.querySelector('.qo-spin')).display,
    dupIds: ['qo-box', 'qo-btn', 'qo_name'].map(id => [id, document.querySelectorAll('[id="' + id + '"]').length]),
  };
});
console.log(JSON.stringify({ before, ...out }, null, 2));
await p.screenshot({ path: 'shots/qv-probe.png' });
await b.close();
