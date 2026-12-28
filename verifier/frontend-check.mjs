// Black-box frontend verifier (Playwright).
// Usage: node verifier/frontend-check.mjs --mode=baseline|solution --url=http://127.0.0.1:5173
//   baseline: 500 rows in DOM and one request per keystroke (must FAIL perf).
//   solution: <= 40 rows in DOM, debounced search (<= 2 requests per burst),
//             scrolling updates the visible window.
import { chromium } from 'playwright';

const args = Object.fromEntries(
  process.argv.slice(2).map((a) => {
    const [k, v] = a.replace(/^--/, '').split('=');
    return [k, v];
  }),
);
const mode = args.mode || 'solution';
const url = args.url || 'http://127.0.0.1:5173';

let failures = 0;
function check(name, ok, detail) {
  console.log(`[${ok ? 'PASS' : 'FAIL'}] ${name} — ${detail}`);
  if (!ok) failures++;
}

const browser = await chromium.launch();
const page = await browser.newPage();
let orderRequests = 0;
page.on('request', (req) => {
  if (req.url().includes('/api/orders')) orderRequests++;
});

await page.goto(url, { waitUntil: 'networkidle' });
await page.waitForSelector('[data-testid="order-row"]');
const rowCount = await page.locator('[data-testid="order-row"]').count();
const totalText = await page.locator('[data-testid="total"]').innerText();
console.log(`rows in DOM: ${rowCount}; total label: ${totalText}`);
check('frontend.dom_rows_le_40', rowCount <= 40, `${rowCount} order rows rendered for a 500-row page`);

// Scroll: the visible window must move to later orders.
const firstBefore = await page.locator('[data-testid="order-row"]').first().innerText();
await page.evaluate(() => {
  const list = document.querySelector('[data-testid="list"], .list');
  list.scrollTop = 32 * 200;
  list.dispatchEvent(new Event('scroll'));
});
await page.waitForTimeout(600);
const firstAfter = await page.locator('[data-testid="order-row"]').first().innerText();
check('frontend.scroll_window_moves', firstBefore !== firstAfter,
  `first row before="${firstBefore.slice(0, 40)}" after="${firstAfter.slice(0, 40)}"`);

// Debounce: type 8 chars quickly; count /api/orders requests in the burst.
orderRequests = 0;
await page.locator('[data-testid="search"]').click();
await page.keyboard.type('ORD-0001', { delay: 30 });
await page.waitForTimeout(1200);
check('frontend.search_debounced', orderRequests <= 2,
  `${orderRequests} /api/orders requests for an 8-keystroke burst`);
const afterSearch = await page.locator('[data-testid="order-row"]').first().innerText().catch(() => '');
check('frontend.search_result', afterSearch.includes('ORD-0001'),
  `first row after search: "${afterSearch.slice(0, 40)}"`);

await browser.close();
if (mode === 'baseline') {
  // Baseline must fail the perf checks (DOM rows + debounce) but still work.
  const ok = failures >= 2;
  console.log(`BASELINE frontend verdict: ${failures} perf failures => ${ok ? 'OK (slow as shipped)' : 'NOT OK'}`);
  process.exit(ok ? 0 : 1);
}
console.log(`SOLUTION frontend verdict: ${failures} failures => ${failures === 0 ? 'OK' : 'NOT OK'}`);
process.exit(failures === 0 ? 0 : 1);
