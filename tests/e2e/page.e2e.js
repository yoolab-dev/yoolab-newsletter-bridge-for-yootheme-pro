// A visitor signs up in a browser. run.sh fills SITE, URL, WANTED and RUN, and looks into AcyMailing afterwards.
async main => {
  const site = 'SITE', url = 'URL';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name: `${site} ${name}`, pass: !!pass, detail: pass ? '' : JSON.stringify(detail) });
  const browser = main.context().browser();
  // A runner that quietly falls back to Chrome would record a test that never ran.
  const agent = await main.evaluate(() => navigator.userAgent);
  const name = /Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit';
  check('runs in WANTED', name === 'WANTED', agent);

  async function visit(who, newsletter, javaScriptEnabled = true) {
    const context = await browser.newContext({ javaScriptEnabled, viewport: { width: newsletter ? 1280 : 390, height: 800 } });
    const page = await context.newPage();
    const errors = [];
    // WebKit reports this notice on the Joomla pages with this plugin switched off too (compared 2026-12-29), and the
    // plugin has no JavaScript of its own. Only this exact text is left out.
    page.on('pageerror', e => e.message === 'ResizeObserver loop completed with undelivered notifications.' || errors.push(e.message));
    const response = await page.goto(url, { waitUntil: 'load' });
    check(`${who}: page answers 200`, response.status() === 200, response.status());
    const form = page.locator('form[action*="bfforms"]').first();
    await form.locator('input[type="text"][name^="f["]').first().fill('Ada Lovelace');
    await form.locator('input[type="email"]').first().fill(`${who}RUN@nl-e2e.test`);
    const boxes = form.locator('input[type="checkbox"]');
    check(`${who}: the newsletter box is there and not ticked`, await boxes.count() === 2 && !await boxes.nth(1).isChecked(), await boxes.count());
    await boxes.nth(0).check();
    if (newsletter) await boxes.nth(1).check();
    await page.waitForTimeout(4000); // Bridged Forms refuses a form sent within seconds
    const answered = page.waitForResponse(r => r.request().method() === 'POST' && /bfforms/.test(r.url()), { timeout: 20000 });
    await form.locator('button[type="submit"], input[type="submit"]').first().click();
    const answer = await answered;
    if (javaScriptEnabled) {
      const text = await answer.text();
      check(`${who}: the form is sent`, answer.status() === 200 && JSON.parse(text).status === 'sent', text.slice(0, 300));
      await page.waitForTimeout(500);
    } else {
      await page.waitForLoadState('load');
      check(`${who}: the form is sent`, answer.status() === 303 && /bf_status=sent/.test(page.url()), [answer.status(), page.url()]);
    }
    // Without JavaScript, Bridged Forms 0.7.2 shows no message for a form designed in the builder: not ours to check.
    if (javaScriptEnabled) check(`${who}: the visitor reads the usual message`, /thank|sent|success/i.test(await page.locator('body').innerText()), (await page.locator('body').innerText()).slice(0, 300));
    check(`${who}: no script error`, errors.length === 0, errors);
    await context.close();
  }

  // At the same time: three visitors with an address each, and each of them waits as long as a person needs.
  await Promise.all([visit('plain', false), visit('ticked', true), visit('noscript', true, false)]);
  return JSON.stringify(results);
}
