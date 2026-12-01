import { test, expect } from '@playwright/test';
import { readFile } from 'node:fs/promises';

const partial = name => readFile(`public/qa-bank-${name}.html`, 'utf8');

test('el banco busca al escribir, pagina, limpia y conserva el borrador', async ({ page }) => {
    const queries = [];
    await page.route('**/banco-de-preguntas?*', async route => {
        const url = new URL(route.request().url());
        queries.push(url.searchParams);
        const empty = url.searchParams.get('q') === 'inexistente';
        await route.fulfill({ json: {
            html: await partial(empty ? 'empty' : url.searchParams.get('page') === '2' ? 'second' : 'first'),
            total: empty ? 0 : 18, mensaje: empty ? 'No se encontraron preguntas.' : '18 preguntas encontradas.',
        } });
    });
    await page.route('**/banco-de-preguntas', route => route.fulfill({ json: {html: '<p>Banco completo</p>', total: 18, mensaje: '18 preguntas encontradas.'} }));
    await page.goto('/qa-bank.html');
    await page.locator('#nueva-pregunta summary').click();
    const draft = page.locator('#nueva-pregunta [name=enunciado]');
    await draft.fill('Borrador que no debe perderse');
    const input = page.getByLabel('Buscar por tema o enunciado', { exact: true });
    await input.pressSequentially('fotosint', { delay: 20 });
    await expect(page.locator('[data-question-search-status]')).toHaveText('18 preguntas encontradas.');
    expect(queries).toHaveLength(1);
    await expect(input).toBeFocused();
    await page.locator('#resultados-preguntas nav a').last().click();
    await expect(page.getByRole('heading', { name: 'Fotosíntesis y energía 18', exact: true })).toBeVisible();
    expect(queries.at(-1).get('page')).toBe('2');
    await page.locator('#filtro-tipo').selectOption('abierta');
    await expect.poll(() => queries.at(-1).get('tipo')).toBe('abierta');
    expect(queries.at(-1).has('page')).toBe(false);
    await input.fill('inexistente');
    await expect(page.locator('[data-question-count]').first()).toHaveText('0');
    await expect(page.locator('.tp-question-card')).toHaveCount(0);
    await page.locator('#nueva-pregunta summary').click();
    await page.locator('[data-question-results] [data-open-editor]').click();
    await expect(page.locator('#nueva-pregunta')).toHaveAttribute('open', '');
    await page.locator('[data-question-clear]').click();
    await expect(input).toHaveValue('');
    await expect(page.locator('#filtro-tipo')).toHaveValue('');
    await expect(page.locator('[data-question-count]').first()).toHaveText('18');
    await expect(draft).toHaveValue('Borrador que no debe perderse');
    await page.setViewportSize({ width: 375, height: 850 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
});

test('una respuesta anterior no reemplaza la búsqueda nueva y un error permite reintentar', async ({ page }) => {
    let releaseOld;
    const oldResponse = new Promise(resolve => { releaseOld = resolve; });
    let oldStarted;
    const started = new Promise(resolve => { oldStarted = resolve; });
    await page.route('**/banco-de-preguntas?*', async route => {
        const query = new URL(route.request().url()).searchParams.get('q');
        if (query === 'vieja') { oldStarted(); await oldResponse; }
        if (query === 'error') { await route.fulfill({ status: 503, body: 'No disponible' }); return; }
        await route.fulfill({ json: { html: `<p>Resultados ${query}</p>`, total: 1, mensaje: '1 pregunta encontrada.' } });
    });
    await page.goto('/qa-bank.html');
    const input = page.getByLabel('Buscar por tema o enunciado', { exact: true });
    await input.fill('vieja');
    await started;
    await input.fill('nueva');
    await expect(page.locator('[data-question-results]')).toHaveText('Resultados nueva');
    releaseOld();
    await expect(page.locator('[data-question-results]')).toHaveText('Resultados nueva');
    await input.fill('error');
    await expect(page.locator('[data-question-search-status]')).toContainText('Pulsa Buscar');
    await expect(input).toHaveValue('error');
    await expect(page.locator('[data-question-results]')).toHaveAttribute('aria-busy', 'false');
    await input.fill('reintento');
    await page.locator('[data-question-search] button[type=submit]').click();
    await expect(page.locator('[data-question-results]')).toHaveText('Resultados reintento');
});
