import { test, expect } from '@playwright/test';
import { readFile } from 'node:fs/promises';

const html = mode => readFile(`public/qa-recovery-${mode}.html`, 'utf8');

test('recuperación docente con una captura y un aviso genérico', async ({ page }, testInfo) => {
  await page.goto('/qa-login.html');
  const recuperar = page.getByRole('link', { name: '¿Olvidaste tu contraseña?' });
  await expect(recuperar).toHaveAttribute('href', /\/recuperar-contrasena$/);
  await page.route('**/recuperar-contrasena', async route => {
    const submitted = route.request().method() === 'POST';
    if (submitted) {
      const data = new URLSearchParams(route.request().postData());
      expect(data.get('email')).toBe('docente@outlook.com');
      expect(data.has('email_confirmation')).toBe(false);
    }
    await route.fulfill({ contentType: 'text/html; charset=utf-8', body: await html(submitted ? 'enviado' : 'correo') });
  });

  await recuperar.click();
  await page.getByLabel('Correo electrónico registrado', { exact: true }).fill('docente@outlook.com');
  await page.getByRole('button', { name: 'Enviar enlace de recuperación', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Revisa tu correo' })).toBeVisible();
  await expect(page.getByText('Si el correo corresponde a una cuenta registrada', { exact: false })).toBeVisible();
  await expect(page.getByText('@outlook.com', { exact: false })).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'Solicitar otro enlace' })).toBeVisible();

  for (const width of [1366, 375]) {
    await page.setViewportSize({ width, height: 900 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
    await page.screenshot({ path: testInfo.outputPath(`solicitud-recibida-${width}.png`), fullPage: true, animations: 'disabled' });
  }
});

test('el retorno del enlace elimina el código antes de mostrar el formulario', async ({ page }) => {
  let changes = 0;
  await page.route('**/restablecer-contrasena*', async route => {
    const request = route.request();
    if (new URL(request.url()).searchParams.has('code')) {
      await route.fulfill({ status: 302, headers: { Location: '/qa-recovery-restablecer.html' } });
    } else if (request.method() === 'POST') {
      changes++;
      const data = new URLSearchParams(request.postData());
      expect(data.get('password')).toBe('clave-segura-nueva');
      expect(data.has('access_token')).toBe(false);
      expect(data.has('code')).toBe(false);
      await route.fulfill({ contentType: 'text/html; charset=utf-8', body: '<h1>Contraseña actualizada</h1>' });
    } else {
      await route.fulfill({ contentType: 'text/html; charset=utf-8', body: await html('restablecer') });
    }
  });
  await page.goto('/restablecer-contrasena?code=ejemplo-recuperacion');
  await expect(page.getByRole('heading', { name: 'Crea una nueva contraseña' })).toBeVisible();
  expect(page.url()).not.toContain('code=');
  await page.getByLabel('Nueva contraseña', { exact: true }).fill('clave-segura-nueva');
  await page.getByLabel('Confirma la nueva contraseña', { exact: true }).fill('clave-segura-nueva');
  await page.getByRole('button', { name: 'Guardar nueva contraseña', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Contraseña actualizada' })).toBeVisible();
  expect(changes).toBe(1);
});
