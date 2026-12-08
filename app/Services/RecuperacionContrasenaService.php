<?php

/**
 * Archivo: RecuperacionContrasenaService.php
 * Módulo: app/Services
 * Descripción: Verifica el enlace de recuperación con Supabase y consume la autorización antes de cambiar la contraseña.
 * Autor: Axel Rebollo Zeferino
 * Creado: 24/11/2026
 * Modificado: 24/11/2026 · Equipo BigBitByte · Recuperación docente
 */

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class RecuperacionContrasenaService
{
    public const VIGENCIA_MINUTOS = 15;

    public function __construct(private readonly RevocacionSesionService $revocacion) {}

    public function intercambiar(
        #[\SensitiveParameter] string $code,
        #[\SensitiveParameter] string $verifier,
        string $email,
    ): array {
        $url = config('services.supabase.url');
        $key = config('services.supabase.key');
        if (! $url || ! $key) {
            throw new HttpException(503, __('recuperacion.servicio'));
        }
        try {
            $response = Http::acceptJson()->withHeaders(['apikey' => $key])->timeout(10)
                ->post(rtrim($url, '/').'/auth/v1/token?grant_type=pkce', ['auth_code' => $code, 'code_verifier' => $verifier]);
        } catch (ConnectionException) {
            throw new HttpException(503, __('recuperacion.servicio'));
        }
        if ($response->serverError() || $response->status() === 429) {
            throw new HttpException(503, __('recuperacion.servicio'));
        }
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            $this->invalido();
        }

        $user = $this->usuario($token);
        if (mb_strtolower($user['email']) !== mb_strtolower($email)) {
            $this->invalido();
        }

        $user['expira'] = min($user['expira'], time() + self::VIGENCIA_MINUTOS * 60);

        return $user + ['token' => $token];
    }

    private function usuario(#[\SensitiveParameter] string $token): array
    {
        $url = config('services.supabase.url');
        $key = config('services.supabase.key');
        if (! $url || ! $key) {
            throw new HttpException(503, __('recuperacion.servicio'));
        }
        try {
            $response = Http::acceptJson()->withHeaders(['apikey' => $key])->withToken($token)->timeout(10)->get(rtrim($url, '/').'/auth/v1/user');
        } catch (ConnectionException) {
            throw new HttpException(503, __('recuperacion.servicio'));
        }
        if ($response->serverError() || $response->status() === 429) {
            throw new HttpException(503, __('recuperacion.servicio'));
        }
        if (! $response->successful()) {
            $this->invalido();
        }
        // Leer claims solamente después de que Supabase haya validado este mismo JWT.
        $claims = $this->revocacion->claims($token);
        $uid = $response->json('id');
        $email = $response->json('email');
        if (! is_string($uid) || ! Str::isUuid($uid) || ! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ($claims['sub'] ?? null) !== $uid || (int) ($claims['exp'] ?? 0) <= time()
            || $this->revocacion->revoked($token)) {
            $this->invalido();
        }

        return ['id' => $uid, 'email' => $email, 'expira' => (int) $claims['exp']];
    }

    public function cambiar(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password, string $docenteId, int $expira): void
    {
        $user = $this->usuario($token);
        $session = $this->revocacion->sessionId($token) ?? $token;
        Cache::lock('password-reset:'.hash('sha256', $session), 30)->block(3, function () use ($token, $password, $docenteId, $expira, $user): void {
            if (min($expira, $user['expira']) <= time() || $this->revocacion->revoked($token)) {
                $this->invalido();
            }
            if ($user['id'] !== $docenteId) {
                $this->invalido();
            }
            // El enlace queda consumido incluso si falla la red: no se reutiliza una autorización de cambio.
            $this->revocacion->revoke($token, $user['id']);
            try {
                $response = Http::acceptJson()->withHeaders(['apikey' => config('services.supabase.key')])->withToken($token)->timeout(10)
                    ->put(rtrim(config('services.supabase.url'), '/').'/auth/v1/user', ['password' => $password]);
            } catch (ConnectionException) {
                throw new HttpException(503, __('recuperacion.nuevo_enlace'));
            }
            if (! $response->successful() || $response->json('id') !== $user['id']) {
                throw ValidationException::withMessages(['password' => __('recuperacion.nuevo_enlace')]);
            }
            // Revocar también los refresh tokens del proveedor. No abre una sesión del portal.
            try {
                Http::acceptJson()->withHeaders(['apikey' => config('services.supabase.key')])->withToken($token)->timeout(5)
                    ->post(rtrim(config('services.supabase.url'), '/').'/auth/v1/logout?scope=global');
            } catch (ConnectionException) {
                // La autorización de recuperación ya está revocada de forma inmediata en el gateway.
            }
        });
    }

    private function invalido(): never
    {
        throw ValidationException::withMessages(['enlace' => __('recuperacion.enlace_invalido')]);
    }
}
