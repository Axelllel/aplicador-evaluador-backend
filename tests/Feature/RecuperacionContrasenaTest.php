<?php

/**
 * Archivo: RecuperacionContrasenaTest.php
 * Módulo: tests/Feature
 * Descripción: Comprueba el envío con una sola captura del correo, prueba de recuperación válida, caducidad y cambio sin crear sesión.
 * Autor: Axel Rebollo Zeferino
 * Creado: 24/11/2026
 * Modificado: 24/11/2026 · Equipo BigBitByte · Recuperación docente
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Web\RecuperacionContrasenaController as Recovery;
use App\Services\RevocacionSesionService;
use App\Services\SesionPanelService;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class RecuperacionContrasenaTest extends TestCase
{
    private const UID = '11111111-1111-4111-8111-111111111111';

    private const CODE = '33333333-3333-4333-8333-333333333333';

    private const VERIFIER = '1234567890abcdef1234567890abcdef1234567890abcdef1234567890abcdef';

    private const EMAIL = 'docente@outlook.com';

    private bool $revocado = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['services.supabase.url' => 'https://auth.example.test', 'services.supabase.key' => 'public-key',
            'services.supabase.password_reset_url' => 'https://bigbitbyte.example/restablecer-contrasena']);
        Http::preventStrayRequests();
        $revocacion = Mockery::mock(RevocacionSesionService::class)->makePartial();
        $revocacion->shouldReceive('revoked')->andReturnUsing(fn () => $this->revocado);
        $revocacion->shouldReceive('revoke')->andReturnUsing(function (): void {
            $this->revocado = true;
        });
        $this->app->instance(RevocacionSesionService::class, $revocacion);
    }

    private function token(): string
    {
        return 'header.'.rtrim(strtr(base64_encode(json_encode(['sub' => self::UID, 'session_id' => '22222222-2222-4222-8222-222222222222', 'exp' => time() + 3600,
            'amr' => [['method' => 'otp', 'timestamp' => time()]]])), '+/', '-_'), '=').'.verified-by-provider';
    }

    private function proveedor(int $status = 200, string $email = self::EMAIL): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'auth.example.test/auth/v1/token?grant_type=pkce' => Http::response(['access_token' => $this->token()]),
            'auth.example.test/auth/v1/user' => Http::response(['id' => self::UID, 'email' => $email], $status),
            'auth.example.test/auth/v1/logout*' => Http::response([], 204),
        ]);
    }

    public function test_el_login_enlaza_a_un_formulario_con_una_captura_del_correo(): void
    {
        $this->get('/login')->assertOk()->assertSee(route('password.request'), false)->assertSee('¿Olvidaste tu contraseña?');
        $this->get('/recuperar-contrasena')->assertOk()
            ->assertSee('Enviar enlace de recuperación')
            ->assertDontSee('email_confirmation')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
        Http::assertNothingSent();
    }

    public function test_una_solicitud_valida_se_delega_a_supabase_y_muestra_un_aviso_generico(): void
    {
        Http::fake(['auth.example.test/auth/v1/recover*' => Http::response([], 200)]);
        $this->post('/recuperar-contrasena', ['email' => self::EMAIL])
            ->assertRedirect(route('password.sent'))->assertSessionHas(Recovery::SOLICITUD.'.email', self::EMAIL);
        Http::assertSentCount(1);
        $verifier = session(Recovery::SOLICITUD.'.verifier');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        Http::assertSent(fn ($request) => $request['email'] === self::EMAIL
            && $request['code_challenge'] === $challenge && $request['code_challenge_method'] === 's256'
            && ! isset($request['code_verifier']));
        $this->get('/recuperar-contrasena/enviado')->assertOk()->assertSee('Si el correo corresponde a una cuenta registrada')
            ->assertSee('El enlace vence 60 minutos después de solicitarlo y solo se puede usar una vez.')
            ->assertSee('Solicitar otro enlace')
            ->assertDontSee(self::EMAIL)
            ->assertDontSee('d*****@outlook.com');
    }

    public function test_la_api_devuelve_el_mismo_aviso_ante_respuestas_que_distinguen_la_cuenta(): void
    {
        Http::fake(['auth.example.test/auth/v1/recover*' => Http::sequence()
            ->push([], 200)
            ->push(['error_code' => 'user_not_found'], 404)
            ->push(['error_code' => 'over_email_send_rate_limit'], 429)]);
        $mensaje = $this->postJson('/api/v1/auth/recover', ['email' => self::EMAIL])->assertOk()->json();
        $this->postJson('/api/v1/auth/recover', ['email' => 'sin-cuenta@example.test'])->assertOk()->assertExactJson($mensaje);
        $this->postJson('/api/v1/auth/recover', ['email' => self::EMAIL])->assertOk()->assertExactJson($mensaje);
    }

    public function test_el_destino_del_enlace_es_fijo_y_no_acepta_una_url_del_cliente(): void
    {
        Http::fake(['auth.example.test/auth/v1/recover*' => Http::response([], 200)]);
        $this->postJson('/api/v1/auth/recover', ['email' => self::EMAIL, 'web_redirect' => true, 'redirect_to' => 'https://evil.example'])->assertOk();
        Http::assertSent(fn ($request) => $request->url() === 'https://auth.example.test/auth/v1/recover?redirect_to='.urlencode('https://bigbitbyte.example/restablecer-contrasena') && $request['email'] === self::EMAIL);
    }

    public function test_el_error_del_correo_no_se_presenta_como_envio_exitoso(): void
    {
        Http::fake(['auth.example.test/auth/v1/recover*' => Http::response([], 503)]);
        $this->post('/recuperar-contrasena', ['email' => self::EMAIL])
            ->assertRedirect(route('password.request'))->assertSessionHas('error');
    }

    public function test_un_codigo_sin_solicitud_en_ese_navegador_no_autoriza_el_cambio(): void
    {
        $this->get('/restablecer-contrasena?code='.self::CODE)->assertRedirect(route('password.reset'))
            ->assertSessionMissing(Recovery::AUTORIZACION)->assertSessionHas('error');
        $this->post('/restablecer-contrasena', ['password' => 'clave-nueva-segura', 'password_confirmation' => 'clave-nueva-segura'])
            ->assertRedirect(route('password.reset'));
        Http::assertNothingSent();
    }

    public function test_el_codigo_rechazado_por_supabase_no_autoriza_el_cambio(): void
    {
        Http::fake(['auth.example.test/auth/v1/token?grant_type=pkce' => Http::response(['error_code' => 'bad_code_verifier'], 400)]);
        $this->withSession([Recovery::SOLICITUD => ['email' => self::EMAIL, 'verifier' => self::VERIFIER, 'expira' => time() + 60]]);
        $this->get('/restablecer-contrasena?code='.self::CODE)->assertRedirect(route('password.reset'))
            ->assertSessionMissing(Recovery::AUTORIZACION)->assertSessionHas('error');
        Http::assertSentCount(1);
    }

    public function test_el_codigo_de_otra_cuenta_no_autoriza_el_cambio(): void
    {
        $this->proveedor(email: 'otra@example.test');
        $this->withSession([Recovery::SOLICITUD => ['email' => self::EMAIL, 'verifier' => self::VERIFIER, 'expira' => time() + 60]]);
        $this->get('/restablecer-contrasena?code='.self::CODE)->assertRedirect(route('password.reset'))
            ->assertSessionMissing(Recovery::AUTORIZACION)->assertSessionHas('error');
    }

    public function test_el_enlace_crea_solo_una_autorizacion_temporal_y_la_contrasena_se_actualiza_una_vez(): void
    {
        $this->proveedor();
        $this->withSession([Recovery::SOLICITUD => ['email' => self::EMAIL, 'verifier' => self::VERIFIER, 'expira' => time() + 60]]);
        $this->get('/restablecer-contrasena?code='.self::CODE)->assertRedirect(route('password.reset'))
            ->assertSessionMissing(Recovery::SOLICITUD)
            ->assertSessionMissing(SesionPanelService::CLAVE)->assertSessionMissing(SesionPanelService::CLAVE_ADMIN);
        Http::assertSent(fn ($request) => $request->url() === 'https://auth.example.test/auth/v1/token?grant_type=pkce'
            && $request['auth_code'] === self::CODE && $request['code_verifier'] === self::VERIFIER);
        $cipher = session(Recovery::AUTORIZACION.'.token');
        $token = Crypt::decryptString($cipher);
        $this->assertNotSame($token, $cipher);
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer '.$token));
        $this->get('/restablecer-contrasena')->assertOk()->assertSee('Crea una nueva contraseña')
            ->assertSee('Tienes hasta 15 minutos desde la verificación del enlace')
            ->assertDontSee($token)
            ->assertDontSee(self::EMAIL);
        $this->post('/restablecer-contrasena', ['password' => 'corta', 'password_confirmation' => 'distinta'])->assertSessionHasErrors('password')
            ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
        $this->post('/restablecer-contrasena', ['password' => 'clave-nueva-segura', 'password_confirmation' => 'clave-nueva-segura'])
            ->assertRedirect(route('login'))->assertSessionHas('exito')->assertSessionMissing(Recovery::AUTORIZACION)->assertSessionMissing(SesionPanelService::CLAVE);
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request->url() === 'https://auth.example.test/auth/v1/user' && $request['password'] === 'clave-nueva-segura');
        $this->assertTrue($this->revocado);
        Http::assertSentCount(5);
        $this->get('/restablecer-contrasena?code='.self::CODE)->assertSessionMissing(Recovery::AUTORIZACION)->assertSessionHas('error');
        Http::assertSentCount(5);
    }

    public function test_la_autorizacion_caducada_no_envia_ningun_cambio_al_proveedor(): void
    {
        $this->withSession([Recovery::AUTORIZACION => ['id' => self::UID, 'email' => self::EMAIL, 'expira' => time() - 1, 'token' => Crypt::encryptString($this->token())]]);
        $this->post('/restablecer-contrasena', ['password' => 'clave-nueva-segura', 'password_confirmation' => 'clave-nueva-segura'])->assertRedirect(route('password.reset'))->assertSessionMissing(Recovery::AUTORIZACION);
        Http::assertNothingSent();
    }
}
