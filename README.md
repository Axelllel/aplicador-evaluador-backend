# BigBitByte · Backend y base de datos

API web/móvil y portal web de BigBitByte, con Laravel y PostgreSQL/Supabase.

## Seguimiento del proyecto

[Tablero de actividades y avances](https://github.com/users/Axelllel/projects/1) (requiere acceso al proyecto privado). Incluye los PR integrados como evidencia; las fechas Created y Closed corresponden a los registros reales de GitHub. La aceptación funcional y las migraciones ejecutadas se verifican por separado.

## Ramas y despliegue

- `main`: rama estable.
- `develop`: integración del trabajo y origen del despliegue de pruebas en Render; sustituye a `staging`.
- `feature/*`, `feat/*` y `fix/*`: cambios concretos mediante PR hacia `develop`.

GitHub Actions ejecuta las comprobaciones en PR y pushes a `main` y `develop`. Render conserva la URL https://bigbitbyte-staging-api.onrender.com; cambiar la rama no cambia la dirección usada por los clientes.

Si tu copia local todavía tiene la rama `staging`, guarda primero tus cambios y ejecuta:

```bash
git fetch origin
git branch -m staging develop
git branch --set-upstream-to=origin/develop develop
```

Para trabajo nuevo: crear una rama desde `develop`, abrir el PR a `develop` y vincularlo al tablero. Asignar responsables, prioridad y fechas planificadas de acuerdo con el equipo.

## Correo de recuperación docente

En Supabase, consulta **Authentication → Sign In / Providers → Email → Email OTP expiration**. Si cambias el plazo, configura en Laravel `SUPABASE_RECOVERY_LINK_MINUTES` con el mismo valor en minutos. El valor predeterminado es 60 minutos (3600 segundos en la configuración local).

Con `.env.example`, Sail publica el portal en `http://localhost:8000` y Laravel envía `http://localhost:8000/restablecer-contrasena` como retorno. Para usar `127.0.0.1`, fija `APP_URL=http://127.0.0.1:8000` y abre el portal con esa dirección. Si defines `SUPABASE_PASSWORD_RESET_URL`, usa la ruta de recuperación de ese mismo origen. Puedes comprobar la configuración local con `python3 tests/config/test_recuperacion_local.py` (Python 3.11 o posterior).

El portal usa PKCE y el enlace debe abrirse en el mismo navegador y con el mismo origen desde el que se solicitó. La URL de retorno que configura Laravel (`SUPABASE_PASSWORD_RESET_URL`) debe figurar en **Authentication → URL Configuration → Redirect URLs**. En **Authentication → Email Templates → Reset password**, puedes usar [la plantilla de recuperación](supabase/templates/recovery.html). Conserva la variable `{{ .ConfirmationURL }}` y ajusta el plazo de la plantilla si difiere de 60 minutos.

---

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
