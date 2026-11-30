import { test, expect } from '@playwright/test';

test('la IA es principal, el banco es alternativo y sin grupo el aviso está al inicio', async ({ page }, testInfo) => {
    await page.goto('/qa-exams-ai.html');
    await expect(page.locator('[name="modo"][value="ia"]')).toBeChecked();
    await expect(page.locator('[data-ai-exam-fields]')).toBeVisible();
    await expect(page.locator('[data-ai-exam-total]')).toContainText('5 preguntas');
    await page.locator('[name="modo"][value="manual"]').check();
    await expect(page.locator('[data-ai-exam-fields]')).toBeHidden();
    await expect(page.getByRole('button', { name: 'Crear borrador y continuar', exact: true })).toBeVisible();
    await page.locator('[name="modo"][value="ia"]').check();
    await page.locator('[name="composicion[opcion_multiple]"]').fill('0');
    expect(await page.locator('[name="composicion[opcion_multiple]"]').evaluate(input => input.checkValidity())).toBe(false);
    await page.locator('[name="composicion[abierta]"]').fill('3');
    await expect(page.locator('[data-ai-exam-total]')).toContainText('3 preguntas');
    for (const fixture of ['ai', 'no-group']) for (const width of [1366, 375]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto(`/qa-exams-${fixture}.html`);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
        await page.screenshot({ path: testInfo.outputPath(`examen-${fixture}-${width}.png`), fullPage: true });
    }
    await expect(page.getByRole('heading', { name: 'Primero crea un grupo', exact: true })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Crear mi primer grupo', exact: true })).toBeVisible();
    await expect(page.locator('[data-ai-exam-form]')).toHaveCount(0);
    expect(await page.locator('[data-no-group-notice]').evaluate(el => el.getBoundingClientRect().top)).toBeLessThan(700);
});

test('un error de IA conserva el avance y el reintento completa sin enviar solicitudes de más', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    let calls = 0;
    await page.route('**/examenes/9/generacion', async route => {
        calls++;
        if (calls === 2) return route.fulfill({ status: 429, json: { message: 'Espera un momento y vuelve a intentar.' } });
        await route.fulfill({ json: { data: { creadas: calls === 1 ? 2 : 3, total: 3, estado: calls === 1 ? 'pendiente' : 'completo' } } });
    });
    await page.goto('/qa-ai-progress.html');
    await page.getByRole('button', { name: 'Continuar generación', exact: true }).click();
    await expect(page.locator('[data-ai-progress-message]')).toHaveText('Espera un momento y vuelve a intentar.');
    await expect(page.locator('[data-ai-progress-count]')).toHaveText('2 / 3');
    expect(calls).toBe(2);
    await page.getByRole('button', { name: 'Continuar generación', exact: true }).click();
    await expect(page.locator('[data-ai-progress-message]')).toContainText('El borrador está listo');
    await expect(page.locator('[data-ai-progress-count]')).toHaveText('3 / 3');
    await expect(page.getByRole('button', { name: 'Generación completada', exact: true })).toBeDisabled();
    expect(calls).toBe(3);
    expect(errors).toEqual([]);
});
