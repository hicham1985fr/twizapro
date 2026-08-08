// Two follow-ups to the quickview bug:
//  1. does closing a quickview remove its #qo-box, or do they pile up?
//  2. do product pages carry quickview triggers (→ two #qo-box, same ids)?
import { chromium } from 'playwright';
const cat = process.argv[2] || 'https://twiza.pro/fr/133-art-du-metal';
const b = await chromium.launch();
const p = await b.newPage({ viewport: { width: 1440, height: 1200 } });

await p.goto(cat, { waitUntil: 'networkidle' });
const triggers = await p.$$('.quick-view');
const open = async i => {
  await triggers[i].evaluate(el => el.click());
  await p.waitForTimeout(2500);
  return p.evaluate(() => document.querySelectorAll('[id="qo-box"]').length);
};
const first = await open(0);
await p.keyboard.press('Escape');
await p.waitForTimeout(1200);
const afterClose = await p.evaluate(() => document.querySelectorAll('[id="qo-box"]').length);
const second = triggers.length > 1 ? await open(1) : null;

// product page: is there a quickview trigger next to an already-present form?
const prodUrl = await p.evaluate(() => {
  const a = document.querySelector('.product-miniature a.thumbnail, .product-miniature .product-title a');
  return a && a.href;
});
await p.goto(prodUrl, { waitUntil: 'networkidle' });
const prod = await p.evaluate(() => ({
  qoBoxes: document.querySelectorAll('[id="qo-box"]').length,
  quickViewTriggers: document.querySelectorAll('.quick-view').length,
  cssLoaded: [...document.querySelectorAll('link[rel=stylesheet]')].some(l => /quickorder-form/.test(l.href)),
}));

console.log(JSON.stringify({ cat, triggers: triggers.length, first, afterClose, second, prodUrl, prod }, null, 2));
await b.close();
