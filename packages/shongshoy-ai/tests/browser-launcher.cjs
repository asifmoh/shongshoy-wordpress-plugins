const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright-core');
const site = 'https://staging.example.com';
const worker = 'https://worker.example.test';
const plugin = path.join(__dirname, '..', 'shongshoy-ai');

async function main() {
  const markup = readFileSync(process.env.SHAI_BROWSER_HTML, 'utf8');
  const browser = await chromium.launch({
    ...(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {}),
    headless: true,
    args: ['--no-first-run', '--disable-background-networking'],
  });
  try {
    for (const width of [390, 1440]) {
      const page = await browser.newPage({ viewport: { width, height: 900 } });
      const assets = [];
      const actions = [];
      const requests = [];
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        requests.push(url.origin + url.pathname);
        if (url.origin === site && url.pathname === '/') return route.fulfill({ contentType: 'text/html; charset=utf-8', body: markup });
        if (url.origin === site && url.pathname.includes('/assets/')) {
          const local = url.pathname.slice(url.pathname.indexOf('/assets/'));
          assets.push(local);
          return route.fulfill({ path: path.join(plugin, local), contentType: local.endsWith('.css') ? 'text/css' : 'application/javascript' });
        }
        if (url.origin === site && url.pathname === '/wp-admin/admin-ajax.php') {
          const fields = new URLSearchParams(request.postData());
          const action = fields.get('action');
          actions.push(action);
          if (action === 'shongshoy_ai_bootstrap') return route.fulfill({ json: { success: true, data: {
            allowed: true, nonce: 'fixture', identity: 'a'.repeat(64), turns: [], guest: false,
          } } });
          if (action === 'shongshoy_ai_chat') return route.fulfill({ json: { success: true, data: {
            dispatch: { url: worker + '/v1/dispatch', id: 'a'.repeat(32), expires: 2000000000, signature: 'b'.repeat(64), sealed: 'fixture.sealed' },
          } } });
          if (action === 'shongshoy_ai_finish_edge') {
            assert.equal(fields.get('proof'), 'c'.repeat(64));
            assert.equal(fields.get('result'), '{"answer":"fixture wire"}');
            return route.fulfill({ json: { success: true, data: { answer: 'A **verified** answer. [S1]', language: 'en',
              sources_state: 'cited', related: [], sources: [{ id: 'S1', post_id: 8, title: 'Public fixture source', url: site + '/evidence', heading: 'Evidence', excerpt: 'Public passage' }],
            } } });
          }
        }
        if (url.origin === worker && url.pathname === '/v1/dispatch') {
          const headers = { 'access-control-allow-origin': site, 'access-control-allow-methods': 'POST, OPTIONS', 'access-control-allow-headers': 'Content-Type' };
          if (request.method() === 'OPTIONS') return route.fulfill({ headers, status: 204 });
          assert.equal(JSON.parse(request.postData()).sealed, 'fixture.sealed');
          const receipt = JSON.stringify({ id: 'a'.repeat(32), status: 200, result: '{"answer":"fixture wire"}', proof: 'c'.repeat(64) });
          return route.fulfill({ headers, contentType: 'text/event-stream', body: 'event: progress\ndata: {"state":"generating"}\n\nevent: result\ndata: ' + receipt + '\n\n' });
        }
        return route.abort();
      });
      await page.goto(site, { waitUntil: 'load' });
      const launcher = page.locator('.shai-launcher');
      await launcher.waitFor({ state: 'visible' });
      assert.equal(assets.some(asset => /(?:marked|purify|\/chat\.js)/.test(asset)), false);
      assert.equal(actions.length, 0, 'No AI AJAX call before opening the launcher');
      assert.equal(requests.some(url => url.startsWith(worker)), false);
      await launcher.click();
      const question = page.locator('#shai-question');
      await question.waitFor({ state: 'visible' });
      await question.fill('What does the public fixture say?');
      await page.locator('.shai-send').click();
      const cited = page.getByText('verified', { exact: true });
      await cited.waitFor({ state: 'visible' });
      assert.equal(await page.locator('strong').filter({ hasText: 'verified' }).count(), 1);
      await page.locator('a[href="' + site + '/evidence"]').first().waitFor({ state: 'visible' });
      assert.deepEqual(actions, ['shongshoy_ai_bootstrap', 'shongshoy_ai_chat', 'shongshoy_ai_finish_edge']);
      await page.keyboard.press('Escape');
      await page.locator('.shai-panel').waitFor({ state: 'hidden' });
      assert.deepEqual(errors, []);
      await page.close();
      process.stdout.write(`Passed launcher, first-use assets, encrypted dispatch, and citations at ${width}px\n`);
    }
  } finally { await browser.close(); }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
