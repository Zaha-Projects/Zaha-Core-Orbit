// Build time only: load cdn-page.html with network access and record every external response into cdn.har.
import { chromium } from 'playwright';
const browser = await chromium.launch();
const context = await browser.newContext();
await context.routeFromHAR('/tools/cdn.har', { update: true, updateContent: 'embed', url: /^https:\/\// });
const page = await context.newPage();
await page.goto('file:///tools/cdn-page.html', { waitUntil: 'networkidle' });
await page.evaluate(() => document.fonts.ready);
await page.waitForTimeout(1500);
await context.close();
await browser.close();
console.log('cdn.har recorded');
