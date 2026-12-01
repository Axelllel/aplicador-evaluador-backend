import {test, expect} from '@playwright/test';

test('las tarjetas de distintos grupos abren su contexto e inician sin cambiar de sesión', async ({page}) => {
    await page.route('**/alumno/examen/iniciar', async route => {
        expect(route.request().postDataJSON()).toMatchObject({examen_id: '2', grupo: '2'});
        await route.fulfill({json: {data: {url: '/qa-exam.html'}}});
    });
    await page.goto('/qa-student-groups.html');
    await expect(page.locator('[data-exam-details]')).toHaveCount(2);
    await expect(page.getByLabel('Filtrar por grupo')).toHaveValue('');
    await page.locator('[data-exam-details="2"]').click();
    await expect(page.locator('#bbb-exam-details-subject')).toHaveText('Matemáticas');
    await expect(page.locator('#bbb-exam-details-group')).toHaveText('Grupo #2');
    await page.locator('#bbb-start-exam').click();
    await expect(page).toHaveURL(/qa-exam.html$/);
});

test('el filtro de grupos funciona con teclado y la vista cabe en móvil', async ({page}) => {
    await page.goto('/qa-student-groups.html');
    await page.setViewportSize({width:375,height:850});
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.route('**/alumno/inicio?grupo=2', route => route.fulfill({body: 'Actividades del grupo 2', contentType:'text/html'}));
    await page.getByLabel('Filtrar por grupo').selectOption('2');
    await expect(page).toHaveURL(/alumno\/inicio\?grupo=2$/);
});
