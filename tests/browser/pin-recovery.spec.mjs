import {test, expect} from '@playwright/test';

test('el docente confirma solo el nombre del alumno para generar el nuevo PIN', async ({page}) => {
    await page.route('**/grupos/1/alumnos/14/recuperar-pin', async route => {
        const body = new URLSearchParams(route.request().postData());
        expect(body.get('nombre_confirmacion')).toBe('Ana Pérez');
        expect(body.has('motivo')).toBe(false);
        expect(body.has('identidad_verificada')).toBe(false);
        await route.fulfill({contentType:'text/html',body:'<h1>PIN renovado</h1><p>Entrega privada al alumno.</p>'});
    });
    await page.goto('/qa-pin-recovery.html');
    await expect(page.getByLabel('Confirma el nombre completo del alumno')).toBeEmpty();
    await expect(page.locator('[name="motivo"], [name="identidad_verificada"]')).toHaveCount(0);
    await page.setViewportSize({width:375,height:850});
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByLabel('Confirma el nombre completo del alumno').fill('Ana Pérez');
    await page.getByRole('button',{name:'Generar nuevo PIN',exact:true}).click();
    await expect(page.getByRole('heading',{name:'PIN renovado',exact:true})).toBeVisible();
});
