import { expect, test } from '@playwright/test';

test('el alta y cada edición usan su propio saldo en centésimas', async ({ page }) => {
    await page.goto('/qa-exam-composition-draft.html');
    const add = page.locator('[data-exam-composer]');
    const weight = add.locator('[data-composition-weight]');
    const submit = add.getByRole('button', { name: 'Agregar al examen' });
    const note = add.getByText('La pregunta se añadirá al examen con el valor que indiques.', { exact: true });
    await expect(note).toBeVisible();
    await add.locator('[name="pregunta_id"]').selectOption('9');
    await add.locator('[name="tiempo_segundos"]').fill('60');
    await expect(weight).toHaveAttribute('max', '0.01');
    await weight.fill('0.02');
    await expect(add.locator('[data-composition-total]')).toContainText('Con este valor, el total sería de 100.01 %');
    await expect(note).toBeHidden();
    await expect(add.locator('[data-composition-total]')).toContainText('excede el límite por 0.01 %');
    await expect(submit).toBeDisabled();
    expect(await add.evaluate(form => form.checkValidity())).toBe(false);
    await weight.fill('0.010');
    await expect(add.locator('[data-composition-total]')).toContainText('dos decimales');
    await expect(submit).toBeDisabled();
    await weight.fill('0.01');
    await expect(submit).toBeEnabled();
    await expect(note).toBeVisible();
    await expect(add.locator('[data-composition-total]')).toContainText('100.00 %');
    expect(await add.evaluate(form => form.checkValidity())).toBe(true);

    const row = page.locator('form').filter({ has: page.locator('#ponderacion-1') });
    const editor = row.locator('[name="nueva_ponderacion"]');
    const save = row.getByRole('button', { name: 'Guardar ponderación' });
    await expect(editor).toHaveAttribute('max', '66.67');
    await editor.fill('66.68');
    await expect(save).toBeDisabled();
    await expect(row.locator('[data-composition-total]')).toContainText('100.01 %');
    await editor.fill('66.65');
    await expect(row.locator('[data-composition-total]')).toContainText('Falta asignar 0.02 %');
    await editor.fill('66.67');
    await expect(row.locator('[data-composition-total]')).toContainText('100.00 %');
    await expect(save).toBeEnabled();
    await expect(page.locator('#ponderacion-2')).toHaveValue('33.33');
});

test('al alcanzar el 100 % se bloquea el alta y cada fila conserva su peso disponible', async ({ page }) => {
    await page.goto('/qa-exam-composition-full.html');
    const add = page.locator('[data-exam-composer]');
    await expect(add.getByText('La pregunta se añadirá al examen con el valor que indiques.', { exact: true })).toBeHidden();
    await expect(add.locator('[data-composition-weight]')).toHaveAttribute('max', '0.00');
    await expect(add.locator('[data-composition-total]')).toContainText('liberar porcentaje');
    await expect(add.getByRole('button', { name: 'Agregar al examen' })).toBeDisabled();
    await add.locator('[data-composition-weight]').fill('0.01');
    await expect(add.locator('[data-composition-total]')).toContainText('excede el límite por 0.01 %');
    await expect(page.locator('#ponderacion-1')).toHaveAttribute('max', '66.67');
    await expect(page.locator('[data-modal-abrir="confirmar-publicar-examen-1"]')).toBeEnabled();
});

test('un borrador antiguo acepta reducciones sucesivas aun sin preguntas disponibles en el banco', async ({ page }) => {
    await page.goto('/qa-exam-composition-legacy.html');
    await expect(page.locator('[data-exam-composer]')).toHaveCount(0);
    await expect(page.getByText('Puedes reducir las ponderaciones en varios pasos', { exact: false })).toBeVisible();
    const row = page.locator('form').filter({ has: page.locator('#ponderacion-1') });
    const editor = row.locator('[data-composition-weight]');
    const submit = row.getByRole('button', { name: 'Guardar ponderación' });
    await expect(editor).toHaveAttribute('max', '79.99');
    await expect(submit).toBeDisabled();
    await editor.fill('80.01');
    await expect(row.locator('[data-composition-total]')).toContainText('reduce su ponderación actual de 80.00 %');
    await expect(submit).toBeDisabled();
    await editor.fill('79.99');
    await expect(row.locator('[data-composition-total]')).toContainText('239.99 %');
    await expect(row.locator('[data-composition-total]')).toContainText('Aún quedarán 139.99 %');
    await expect(submit).toBeEnabled();
    expect(await row.evaluate(form => form.checkValidity())).toBe(true);
    await expect(page.locator('[data-modal-abrir="confirmar-publicar-examen-1"]')).toBeDisabled();
});
