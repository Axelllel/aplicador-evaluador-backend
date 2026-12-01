<?php

/**
 * Archivo: StudentPinLoginTest.php
 * Módulo: tests/Feature
 * Descripción: Ingreso sin folio y protección de identidad, sesión y secretos.
 * Autor: Axel Rebollo Zeferino
 * Creado: 01/12/2026
 * Modificado: 01/12/2026 · Axel Rebollo Zeferino · Nombre antes del primer grupo
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\CredencialAlumnoService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentPinLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::shouldReceive('getConnections')->andReturn([]);
        config(['services.student_pin.pepper' => 'test-only-pepper']);
    }

    public function test_usa_el_pin_y_no_el_nombre_ni_el_id_del_cliente_para_abrir_la_sesion(): void
    {
        $data = ['alumno_id' => 14, 'nombre' => 'Ana', 'grupo_id' => 2, 'materia' => 'Historia', 'credencial_version' => 3,
            'folio_codigo' => 'FOLIO123', 'grupos' => [['grupo_id' => 2]], 'requiere_grupo' => false];
        DB::shouldReceive('selectOne')->once()->with('SELECT public.fn_autenticar_alumno_pin(?::text) AS data',
            [app(CredencialAlumnoService::class)->hashCodigo('ABCD27')], false)->andReturn((object) ['data' => json_encode($data)]);
        $this->postJson('/alumno/ingresar-pin', ['codigo_acceso' => 'abcd27', 'alumno_id' => 15, 'nombre' => 'Falso'])
            ->assertOk()->assertJsonPath('data.alumno_id', 14)->assertJsonPath('data.requiere_grupo', false)
            ->assertSessionHas('bbb.student.alumno_id', 14)->assertSessionHas('bbb.student.nombre', 'Ana')
            ->assertSessionHas('bbb.student.credencial_version', 3)->assertJsonMissingPath('data.codigo_acceso');
        $this->assertStringNotContainsString('ABCD27', json_encode(session()->all()));
    }

    public function test_un_pin_incorrecto_no_crea_sesion_y_una_dependencia_ausente_no_filtra_secretos(): void
    {
        $error = new \PDOException('Datos reservados');
        $error->errorInfo = ['P1004', null, 'PIN inválido'];
        DB::shouldReceive('selectOne')->once()->andThrow(new QueryException('pgsql', 'select', [], $error));
        $this->postJson('/alumno/ingresar-pin', ['codigo_acceso' => 'ZZZZ00'])->assertUnauthorized()->assertSessionMissing('bbb.student');
        $error = new \PDOException('Consulta con datos reservados');
        $error->errorInfo = ['42883', null, 'Función ausente'];
        DB::shouldReceive('selectOne')->once()->andThrow(new QueryException('pgsql', 'select', [], $error));
        $this->postJson('/api/v1/student/login', ['codigo_acceso' => 'ABCD27'])->assertServiceUnavailable()
            ->assertJsonPath('code', 'MIGRATION_REQUIRED')->assertDontSee('reservados')->assertDontSee('ABCD27');
    }

    public function test_exige_pin_y_limita_los_intentos_sin_consultar_por_nombre(): void
    {
        DB::shouldReceive('selectOne')->never();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/student/login', ['nombre' => 'Ana'])->assertUnprocessable()->assertJsonValidationErrors('codigo_acceso');
        }
        $this->postJson('/api/v1/student/login', ['nombre' => 'Ana'])->assertTooManyRequests();
    }

    public function test_un_perfil_sin_grupos_debe_unirse_antes_de_ver_el_portal(): void
    {
        $data = ['alumno_id' => 14, 'nombre' => 'Ana', 'grupo_id' => null, 'materia' => null, 'folio_codigo' => null,
            'credencial_version' => 1, 'grupos' => [], 'requiere_grupo' => true];
        DB::shouldReceive('selectOne')->once()->with('SELECT public.fn_autenticar_alumno_pin(?::text) AS data',
            [app(CredencialAlumnoService::class)->hashCodigo('ABCD27')], false)->andReturn((object) ['data' => json_encode($data)]);
        $this->postJson('/alumno/ingresar-pin', ['codigo_acceso' => 'ABCD27'])->assertOk()->assertJsonPath('data.requiere_grupo', true);
        DB::shouldReceive('selectOne')->with('SELECT public.fn_version_credencial_alumno(?::bigint) AS version', [14], false)->andReturn((object) ['version' => 1]);
        DB::shouldReceive('select')->with('SELECT * FROM public.fn_grupos_portal_alumno(?::bigint)', [14])->andReturn([]);
        $this->get('/alumno/inicio')->assertRedirect(route('student.entry'));
        $this->get('/alumno/ingreso')->assertOk()->assertSee('data-enrolled="1"', false);
        $this->postJson('/alumno/ingresar-pin', ['codigo_acceso' => 'ABCD27'])->assertConflict()->assertSessionHas('bbb.student.alumno_id', 14);
        DB::shouldReceive('selectOne')->once()->with('SELECT * FROM public.fn_unirse_otro_grupo(CAST(? AS text), CAST(? AS bigint))', ['FOLIO123', 14], false)
            ->andReturn((object) ['grupo_id' => 2, 'materia' => 'Historia']);
        $this->postJson('/alumno/ingresar', ['folio_codigo' => 'FOLIO123', 'nombre' => 'Otro nombre'])
            ->assertCreated()->assertSessionHas('bbb.student.alumno_id', 14)->assertSessionHas('bbb.student.grupo_id', 2)
            ->assertSessionHas('bbb.student.nombre', 'Ana');
    }
}
