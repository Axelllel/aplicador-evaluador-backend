import { test, expect } from '@playwright/test';

const result = {
    calificacion: 8.5, escala: '0-10', estado: 'aproximado', detalle_disponible: true,
    calificadas: 2, total_preguntas: 3,
    preguntas: [
        {tipo: 'relacion_columnas', enunciado: 'Relaciona los conceptos.', respuesta_texto: '["Valor modificable","Valor fijo"]', conceptos: ['Variable','Constante'], respondida: true, puntaje: 100, ponderacion: 30, estado_calificacion: 'final'},
        {tipo: 'programacion', enunciado: 'Imprime un mensaje.', respuesta_texto: '<script>window.resultXss = true</script>\nprint("Hola")', respondida: true, puntaje: 75, ponderacion: 50, estado_calificacion: 'provisional'},
        {tipo: 'opcion_multiple', enunciado: 'Pregunta sin respuesta.', respuesta_texto: null, respondida: false, puntaje: 0, ponderacion: 20, estado_calificacion: 'final'},
    ],
};

test('el alumno revisa sus respuestas, relaciones y puntajes sin ejecutar contenido guardado', async ({page}) => {
    await page.route('**/alumno/api/resultado?*', route => route.fulfill({json: {data: result}}));
    await page.goto('/qa-student-results.html');
    await expect(page.locator('#bbb-result-score-val')).toHaveText('8.5');
    await expect(page.getByRole('heading', {name:/Opción múltiple y relación de columnas/})).toBeVisible();
    await expect(page.getByRole('heading', {name:/Abiertas y programación/})).toBeVisible();
    await expect(page.getByRole('heading', {name:/Revisión del docente/})).toHaveCount(0);
    await expect(page.locator('#bbb-result-objective')).toContainText('100/100 · Final');
    await expect(page.locator('#bbb-result-objective')).toContainText('Variable → Valor modificable');
    await expect(page.locator('#bbb-result-objective')).toContainText('Constante → Valor fijo');
    await expect(page.locator('#bbb-result-objective')).toContainText('Sin responder.');
    await expect(page.locator('#bbb-result-manual')).toContainText('75/100 · Provisional');
    await expect(page.locator('#bbb-result-manual pre')).toHaveText('<script>window.resultXss = true</script>\nprint("Hola")');
    expect(await page.evaluate(() => window.resultXss)).toBeUndefined();
    await expect(page.locator('#bbb-result-detail-note')).toBeHidden();
    await page.setViewportSize({width:375,height:850});
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
});

for (const [escala, maximo, decimal] of [['0-10', 10, 8.55], ['0-100', 100, 85.51]]) {
    test(`muestra el decimal y el cero publicados en escala ${escala}`, async ({page}) => {
        let calificacion = decimal;
        await page.route('**/alumno/api/resultado?*', route => route.fulfill({
            json: {data: {calificacion, escala, estado: 'final', calificadas: 1, total_preguntas: 1}},
        }));
        for (const nota of [decimal, 0]) {
            calificacion = nota;
            await page.goto('/qa-student-results.html');
            await expect(page.locator('#bbb-result-score')).toBeVisible();
            await expect(page.locator('#bbb-result-score-val')).toHaveText(String(nota));
            await expect(page.locator('#bbb-score-scale')).toHaveText(`/ ${maximo}`);
        }
    });
}

test('un resultado oculto no muestra respuestas ni puntajes y una versión antigua explica la falta de detalle', async ({page}) => {
    await page.route('**/alumno/api/resultado?*', route => route.fulfill({json: {data: {estado:'pendiente', calificadas:1, total_preguntas:1, preguntas:[{tipo:'abierta',enunciado:'Pregunta'}]}}}));
    await page.goto('/qa-student-results.html');
    await expect(page.locator('#bbb-result-title')).toHaveText('El resultado aún no está publicado');
    await expect(page.locator('#bbb-result-questions pre')).toHaveCount(0);
    await expect(page.locator('#bbb-result-score')).toBeHidden();
    await page.unroute('**/alumno/api/resultado?*');
    await page.route('**/alumno/api/resultado?*', route => route.fulfill({json: {data: {calificacion:8,escala:'0-10',estado:'final',calificadas:1,total_preguntas:1}}}));
    await page.reload();
    await expect(page.locator('#bbb-result-score-val')).toHaveText('8');
    await expect(page.locator('#bbb-result-detail-note')).toBeVisible();
});
