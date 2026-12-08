<?php

/**
 * Archivo: StudentAttemptTest.php
 * Módulo: tests/Feature
 * Descripción: Gestiona y verifica el módulo StudentAttemptTest.
 * Autor: Axel Rebollo Zeferino
 * Creado: 22/11/2026
 * Modificado: 22/11/2026 · Equipo BigBitByte · Integración de requisitos pendientes
 */

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentAttemptTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::shouldReceive('getConnections')->andReturn([]);
    }

    #[DataProvider('invalidCredentials')]
    public function test_start_rejects_missing_or_invalid_credentials_with_422(array $body, array $errors): void
    {
        DB::shouldReceive('selectOne')->never();
        $this->postJson('/api/v1/student/exams/1/start', $body)
            ->assertUnprocessable()->assertJsonValidationErrors($errors);
    }

    public static function invalidCredentials(): array
    {
        return [
            'id is not a credential' => [['alumno_id' => 14], ['codigo_acceso']],
            'malformed PIN' => [['folio_codigo' => 'FOLIO123', 'codigo_acceso' => '123456'], ['codigo_acceso']],
            'malformed folio' => [['folio_codigo' => "' OR 1=1 --", 'codigo_acceso' => 'ABCD27'], ['folio_codigo']],
        ];
    }

    public function test_missing_migration_returns_actionable_503_without_sql_or_credentials(): void
    {
        $error = new \PDOException('SQL with confidential parameters');
        $error->errorInfo = ['42883', null, 'function missing'];
        DB::shouldReceive('selectOne')->once()->andThrow(new QueryException('pgsql', 'select', [], $error));

        $this->postJson('/api/v1/student/exams/1/start', ['folio_codigo' => 'FOLIO123', 'codigo_acceso' => 'ABCD27'])
            ->assertServiceUnavailable()->assertJsonPath('code', 'MIGRATION_REQUIRED')
            ->assertDontSee('confidential')->assertDontSee('ABCD27');
    }

    public function test_pin_guesses_are_limited_to_five_per_minute(): void
    {
        DB::shouldReceive('selectOne')->never();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/student/exams/1/start')->assertUnprocessable();
        }
        $this->postJson('/api/v1/student/exams/1/start')->assertTooManyRequests();
    }

    public function test_questions_report_a_missing_read_function_without_exposing_sql_or_token(): void
    {
        $token = '11111111-1111-4111-8111-111111111111';
        $error = new \PDOException('SQL with confidential parameters');
        $error->errorInfo = ['42883', null, 'function missing'];
        DB::shouldReceive('selectOne')->once()->andThrow(new QueryException('pgsql', 'select', [], $error));

        $this->postJson('/api/v1/student/attempts/questions', ['token_sesion' => $token])
            ->assertServiceUnavailable()->assertJsonPath('code', 'MIGRATION_REQUIRED')
            ->assertDontSee('confidential')->assertDontSee($token);
    }

    public function test_questions_require_a_valid_attempt_token(): void
    {
        DB::shouldReceive('selectOne')->never();

        $this->postJson('/api/v1/student/attempts/questions', ['alumno_id' => 14, 'token_sesion' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('token_sesion');
    }

    public function test_result_keeps_the_summary_and_adds_question_details(): void
    {
        $token = '11111111-1111-4111-8111-111111111111';
        DB::shouldReceive('selectOne')->once()->with('SELECT public.fn_revision_portal_alumno(CAST(? AS uuid)) AS data', [$token])
            ->andReturn((object) ['data' => json_encode(['calificacion' => 8, 'estado' => 'final', 'detalle_disponible' => true,
                'preguntas' => [['respuesta_texto' => 'Respuesta propia', 'puntaje' => 80]]])]);
        $this->postJson('/api/v1/student/attempts/result', ['token_sesion' => $token])->assertOk()
            ->assertJsonPath('data.calificacion', 8)->assertJsonPath('data.preguntas.0.respuesta_texto', 'Respuesta propia');
    }

    public function test_result_preserves_a_published_zero_when_only_the_summary_function_is_installed(): void
    {
        $token = '11111111-1111-4111-8111-111111111111';
        $error = new \PDOException('undefined function');
        $error->errorInfo = ['42883', null, 'function missing'];
        DB::shouldReceive('selectOne')->once()->with('SELECT public.fn_revision_portal_alumno(CAST(? AS uuid)) AS data', [$token])
            ->andThrow(new QueryException('pgsql', 'select', [], $error));
        DB::shouldReceive('selectOne')->once()->with('SELECT public.fn_resultado_alumno(CAST(? AS uuid)) AS data', [$token])
            ->andReturn((object) ['data' => json_encode(['calificacion' => 0, 'estado' => 'final', 'escala' => '0-10'])]);
        $this->postJson('/api/v1/student/attempts/result', ['token_sesion' => $token])->assertOk()
            ->assertJsonPath('data.calificacion', 0)->assertJsonPath('data.detalle_disponible', false);
    }
}
