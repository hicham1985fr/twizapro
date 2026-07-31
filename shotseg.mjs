import { chromium } from 'playwright';

const url = process.argv[2];
const prefix = process.argv[3] ?? 'shots/seg';
const tileH = parseInt(process.argv[4] ?? '1700', 10);
const width = parseInt(process.argv[5] ?? '1440', 10);

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width, height: tileH } });
await page.goto(url, { waitUntil: 'networkidle' });
await page.waitForTimeout(800);
const total = await page.evaluate(() => document.body.scrollHeight);
const n = Math.ceil(total / tileH);
for (let i = 0; i < n; i++) {
  const y = i * tileH;
  await page.evaluate((yy) => window.scrollTo(0, yy), y);
  await page.waitForTimeout(300);
  // capture the visible viewport (viewport height == tileH)
  await page.screenshot({ path: `${prefix}-${String(i).padStart(2, '0')}.png` });
}
await browser.close();
console.log(`saved ${n} tiles to ${prefix}-NN.png (total height ${total}px, tile ${tileH})`);
