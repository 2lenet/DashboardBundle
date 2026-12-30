// Smoke test of the dashboard in a real browser: node smoke.mjs <url> [chromium|webkit]
// It needs an empty database: it saves the configuration of a widget, then resets it.
import {readFileSync} from 'node:fs';
import {chromium, webkit} from 'playwright';

const [url = 'http://127.0.0.1:8080', project = 'chromium'] = process.argv.slice(2);
const base = url.replace(/\/$/, '');
const axe = readFileSync(new URL('./node_modules/axe-core/axe.min.js', import.meta.url), 'utf8');

// Defects of the current templates, with the lot that reworks them. Remove a rule when its lot is done.
const KNOWN = {
    'heading-order': 'the titles of the widgets are <h5> (4.3)',
    'page-has-heading-one': 'the title of the page is an <h2> (4.2)',
};

let failures = 0;
const check = (name, isOk, detail = '') => {
    console.log(`${isOk ? 'ok  ' : 'FAIL'} ${name}${isOk || detail === '' ? '' : ` (${JSON.stringify(detail)})`}`);
    failures += isOk ? 0 : 1;
};

const browser = await {chromium, webkit}[project].launch();
const open = async (path, options = {}, init = null) => {
    const context = await browser.newContext({httpCredentials: {username: 'alice', password: 'alice'}, locale: 'fr-FR', viewport: {width: 1280, height: 800}, ...options});
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    page.problems = [];
    page.fetched = [];
    page.on('pageerror', (error) => page.problems.push(error.message));
    page.on('console', (message) => message.type() === 'error' && page.problems.push(message.text()));
    page.on('request', (request) => {
        const widget = request.url().match(/render_static_widget\/([\w-]+)/);
        widget && page.fetched.push(widget[1]);
    });
    init && await page.addInitScript(init);
    await page.goto(base + path);

    return page;
};
const widget = (page, key) => page.locator(`[data-widget-index="${key}"]`);
const tab = (page, name) => page.getByRole('tab', {name});
const has = (page, key, text) => widget(page, key).getByText(text).first().waitFor();
const drawn = (page, key) => page.waitForFunction((index) => {
    const canvas = document.querySelector(`[data-widget-index="${index}"] canvas`);

    return canvas?.width > 0 && canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data.some((byte) => byte > 0);
}, key).then(() => true, () => false);
const checkAccessibility = async (page, name) => {
    await page.evaluate((source) => (0, eval)(source), axe);
    const {violations} = await page.evaluate(() => window.axe.run(document, {runOnly: ['wcag2a', 'wcag2aa', 'wcag21aa', 'best-practice']}));
    const unknown = violations.filter(({id}) => !(id in KNOWN)).map(({id, nodes}) => [id, nodes[0].html.slice(0, 160)]);
    check(`axe: ${name}`, unknown.length === 0, unknown);
};

try {
    const page = await open('/');
    await has(page, 'text', 'Text of the widget');
    await has(page, 'filter', 'Level 1');
    await widget(page, 'broken').locator('[data-2lenet--dashboard2-bundle--widget-target="error"]:not([hidden])').waitFor();
    check('the widgets of the first tab only are fetched, once', page.fetched.sort().join() === 'broken,filter,text', page.fetched);
    check('a widget without the role is absent', await widget(page, 'secret').count() === 0);
    check('the title is escaped', await widget(page, 'text').getByText('Text <b>').count() > 0);
    check('a widget that fails is reported in the console', page.problems.some((text) => text.includes('"broken" could not be loaded')), page.problems);
    check('the other panel is hidden', await page.locator('[role="tabpanel"]:visible').count() === 1);
    await checkAccessibility(page, 'first tab');

    // Configuration
    const filter = widget(page, 'filter');
    const toggle = filter.locator('button[aria-expanded]');
    const saved = () => page.evaluate(() => {
        window.rendered = [];
        document.addEventListener('lle-dashboard:widget-rendered', (event) => window.rendered.push([event.target.dataset.widgetIndex, event.detail.widgetIndex]));
    });
    await saved();
    await toggle.focus();
    await page.keyboard.press('Enter');
    check('the keyboard opens the configuration', await toggle.getAttribute('aria-expanded') === 'true' && await filter.locator('input[type="number"]').isVisible());
    await checkAccessibility(page, 'configuration open');
    await filter.locator('input[type="number"]').fill('42');
    await filter.getByRole('button', {name: 'Enregistrer'}).click();
    await page.waitForFunction(() => window.rendered.length === 1);
    check('an invalid value: the panel stays open with the error', await filter.locator('input[type="number"]').isVisible() && await toggle.getAttribute('aria-expanded') === 'true');
    await filter.locator('input[type="number"]').fill('7');
    await filter.getByRole('button', {name: 'Enregistrer'}).click();
    await has(page, 'filter', 'Level 7');
    check('the event tells which widget was rendered', JSON.stringify(await page.evaluate(() => window.rendered.at(-1))) === '["filter","filter"]');
    await page.reload();
    await has(page, 'filter', 'Level 7');
    check('the configuration is kept', true);
    await toggle.click();
    await filter.getByRole('button', {name: 'Configuration par défaut'}).click();
    await has(page, 'filter', 'Level 1');
    check('the configuration is reset', true);

    // Tabs
    page.fetched.length = 0;
    await tab(page, 'Charts').focus();
    await page.keyboard.press('Enter');
    check('the keyboard opens a tab', await tab(page, 'Charts').getAttribute('aria-selected') === 'true');
    check('the tab is in the address', page.url().endsWith('#tab-charts'), page.url());
    check('the chart of the bundle is drawn', await drawn(page, 'chart'));
    check('the chart of the project is drawn', await drawn(page, 'inline-chart'));
    await tab(page, 'Activity').click();
    await page.waitForFunction(() => document.querySelector('[data-widget-index="broken"] [data-2lenet--dashboard2-bundle--widget-target="error"]:not([hidden])'));
    check('back on the first tab, only the widget that failed is fetched again', page.fetched.sort().join() === 'broken,chart,inline-chart', page.fetched);
    await tab(page, 'Charts').click();
    await checkAccessibility(page, 'charts');
    const direct = await open('/#tab-charts');
    check('the address opens the tab', await drawn(direct, 'chart') && direct.fetched.sort().join() === 'chart,inline-chart', direct.fetched);
    const unknown = await open('/#tab-%E0');
    await has(unknown, 'text', 'Text of the widget');
    check('an unknown tab in the address: the first one', await tab(unknown, 'Activity').getAttribute('aria-selected') === 'true');

    // Chart.js forgotten by the project
    const forgotten = await open('/?without-chart#tab-charts');
    await forgotten.waitForFunction(() => document.querySelector('[data-widget-index="inline-chart"] script'));
    check('Chart.js missing: the console tells what to add', forgotten.problems.some((text) => text.includes("import Chart from 'chart.js/auto'")), forgotten.problems);
    check('Chart.js missing: the chart of the bundle is still drawn', await drawn(forgotten, 'chart'));

    // Print
    const print = await open('/dashboard/print_static_widget/text', {}, () => {
        window.print = () => { window.printed = (window.printed ?? 0) + 1; };
    });
    await print.waitForFunction(() => window.printed === 1);
    check('the print page opens the print dialog', await print.getByText('Text of the widget').count() === 1 && print.problems.length === 0, print.problems);
    const forbidden = await page.context().request.get(`${base}/dashboard/render_static_widget/secret`);
    check('a widget without the role: 403', forbidden.status() === 403, forbidden.status());

    // Right to left
    const arabic = await open('/', {locale: 'ar'});
    await has(arabic, 'filter', 'Level 1');
    const [box, actions] = await Promise.all([widget(arabic, 'filter'), widget(arabic, 'filter').locator('.static-widget-actions')].map((locator) => locator.boundingBox()));
    check('right to left: the buttons are on the left', await arabic.locator('html').getAttribute('dir') === 'rtl' && actions.x - box.x < box.width / 2, [box, actions]);
} catch (error) {
    check('the test runs to its end', false, error.message);
}
await browser.close();
console.log(failures === 0 ? 'Everything passed.' : `${failures} failure(s).`);
process.exit(failures === 0 ? 0 : 1);
