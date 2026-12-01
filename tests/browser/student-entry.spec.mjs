import {test, expect} from '@playwright/test';

test('pide nombre antes del grupo y confirma el perfil y PIN solo al inscribirse', async ({page}) => {
    let joins = 0;
    await page.route('**/alumno/ingresar', async route => {
        joins++;
        expect(route.request().postDataJSON()).toEqual({folio_codigo:'FOLIO123',nombre:'Ana Pérez'});
        await route.fulfill({status:201,json:{data:{alumno_id:14,nombre:'Ana Pérez',materia:'Historia',estado:'inscrito',codigo_acceso:'ABCD27',home_url:'/qa-student-groups.html'}}});
    });
    await page.goto('/qa-student-entry.html');
    await expect(page.getByLabel('Nombre completo')).toBeVisible();
    await expect(page.getByLabel('Folio del grupo')).toBeHidden();
    await page.locator('#profile-continue').click();
    await expect(page.locator('#name-feedback')).toBeVisible();
    await page.getByLabel('Nombre completo').fill('Ana Pérez');
    await page.locator('#profile-continue').click();
    expect(joins).toBe(0);
    await expect(page.getByLabel('Folio del grupo')).toBeVisible();
    await page.locator('#back-button').click();
    await expect(page.getByLabel('Nombre completo')).toHaveValue('Ana Pérez');
    await page.locator('#profile-continue').click();
    await page.getByLabel('Folio del grupo').fill('folio123');
    await page.locator('#join-button').click();
    await expect(page.locator('#success-code')).toHaveText('ABCD27');
    expect(joins).toBe(1);
    expect(await page.evaluate(() => JSON.stringify(sessionStorage))).not.toContain('ABCD27');
    await page.setViewportSize({width:375,height:850});
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
});

test('el alumno existente entra con PIN sin nombre ni folio y puede reintentar errores', async ({page}) => {
    let requests = 0;
    await page.route('**/alumno/ingresar-pin', async route => {
        requests++;
        expect(route.request().postDataJSON()).toEqual({codigo_acceso:'ABCD27'});
        await route.fulfill(requests===1 ? {status:401,json:{message:'PIN inválido'}} : {json:{data:{nombre:'Ana',requiere_grupo:false,home_url:'/qa-student-groups.html'}}});
    });
    await page.goto('/qa-student-entry.html');
    await page.getByRole('button',{name:'Ya tengo mi PIN',exact:true}).click();
    await expect(page.getByLabel('PIN personal', {exact:true})).toBeVisible();
    const pinInput = page.getByLabel('PIN personal', {exact:true});
    await pinInput.fill('ab');
    await expect(pinInput).toHaveValue('AB');
    await pinInput.pressSequentially('cd27');
    await expect(pinInput).toHaveValue('ABCD27');
    await pinInput.fill('abcd27');
    await expect(pinInput).toHaveValue('ABCD27');
    await page.locator('#pin-button').click();
    await expect(page.locator('#pin-feedback')).toContainText('El PIN no es válido');
    await expect(page.locator('#pin-button')).toBeEnabled();
    await page.locator('#pin-button').click();
    await expect(page).toHaveURL(/qa-student-groups.html$/);
});

test('un PIN válido sin inscripciones permite agregar grupo sin crear otro alumno', async ({page}) => {
    await page.route('**/alumno/ingresar-pin', route => route.fulfill({json:{data:{nombre:'Ana',requiere_grupo:true}}}));
    await page.route('**/alumno/ingresar', async route => {
        expect(route.request().postDataJSON()).toEqual({folio_codigo:'FOLIO123'});
        await route.fulfill({status:201,json:{data:{estado:'inscrito',materia:'Historia'}}});
    });
    await page.goto('/qa-student-entry.html');
    await page.locator('#mode-returning').click();
    await page.getByLabel('PIN personal', {exact:true}).fill('ABCD27');
    await page.locator('#pin-button').click();
    await expect(page.getByLabel('Folio del grupo')).toBeVisible();
    await expect(page.locator('#back-button')).toBeHidden();
    await page.getByLabel('Folio del grupo').fill('FOLIO123');
    await page.locator('#join-button').click();
    await expect(page.locator('#entry-step-success')).toBeVisible();
    await expect(page.locator('#success-code-box')).toBeHidden();
});
