<?php

/**
 * Archivo: StudentMultiGroupTest.php
 * Módulo: tests/Feature
 * Descripción: Persistencia de inscripciones y actividades bajo una misma sesión PIN.
 * Autor: Axel Rebollo Zeferino
 * Creado: 01/12/2026
 * Modificado: 01/12/2026 · Axel Rebollo Zeferino · Acceso multigrupo
 */

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentMultiGroupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::shouldReceive('getConnections')->andReturn([]);
        DB::shouldReceive('selectOne')->with('SELECT public.fn_version_credencial_alumno(?::bigint) AS version', [14], false)
            ->andReturn((object) ['version' => 1]);
        DB::shouldReceive('select')->with('SELECT * FROM public.fn_grupos_portal_alumno(?::bigint)', [14])
            ->andReturn([
                (object) ['grupo_id' => 1, 'materia' => 'Historia', 'folio_codigo' => 'FOLIO123', 'activo' => true],
                (object) ['grupo_id' => 2, 'materia' => 'Matemáticas', 'folio_codigo' => 'OTRO123', 'activo' => true],
            ]);
        $this->withSession(['bbb.student' => [
            'alumno_id' => 14, 'credencial_version' => 1, 'grupo_id' => 1,
            'materia' => 'Historia', 'nombre' => 'Ana', 'folio_codigo' => 'FOLIO123',
        ]]);
    }

    public function test_recupera_todos_los_grupos_tras_reingresar_sin_depender_de_la_sesion_anterior(): void
    {
        DB::shouldReceive('select')->once()->with('SELECT * FROM public.fn_actividades_portal_alumno(?::bigint,?::bigint)', [14, null])
            ->andReturn([$this->exam(1), $this->exam(2)]);
        DB::shouldReceive('select')->with('SELECT * FROM public.fn_entregas_portal_alumno(CAST(? AS bigint), CAST(? AS bigint))', [14, null])->andReturn([]);
        $this->get(route('student.home'))->assertOk()->assertSee('Actividades de todos tus grupos')
            ->assertSee('Examen 1')->assertSee('Examen 2')->assertSee('data-exam-group="2"', false)
            ->assertSessionHas('bbb.groups.2.materia', 'Matemáticas');
    }

    public function test_filtrar_y_consultar_calificaciones_no_cambia_la_identidad(): void
    {
        DB::shouldReceive('select')->once()->with('SELECT * FROM public.fn_actividades_portal_alumno(?::bigint,?::bigint)', [14, 2])
            ->andReturn([$this->exam(2)]);
        DB::shouldReceive('select')->with('SELECT * FROM public.fn_entregas_portal_alumno(CAST(? AS bigint), CAST(? AS bigint))', [14, null])->andReturn([]);
        $this->get(route('student.home', ['grupo' => 2]))->assertOk()->assertSee('Examen 2')->assertDontSee('Examen 1')
            ->assertSessionHas('bbb.student.alumno_id', 14)->assertSessionHas('bbb.student.grupo_id', 1);
        $this->get(route('student.grades'))->assertOk()->assertSee('Resultados de todos tus grupos');
        $this->get(route('student.home', ['grupo' => 99]))->assertNotFound();
    }

    public function test_inicia_el_examen_en_el_grupo_de_la_tarjeta_sin_salir(): void
    {
        DB::shouldReceive('selectOne')->once()->withArgs(fn (string $sql, array $args, bool $read) => str_contains($sql, 'fn_iniciar_intento_web') && $args === [14, 2, 2, 14, 2, 1] && ! $read)
            ->andReturn((object) ['intento_id' => 20, 'token_sesion' => '11111111-1111-4111-8111-111111111111',
                'fecha_inicio' => now()->toIso8601String(), 'nombre' => 'Examen 2', 'reanudado' => false]);
        $this->postJson(route('student.start'), ['examen_id' => 2, 'grupo' => 2])->assertCreated()
            ->assertSessionHas('bbb.attempt.grupo_id', 2)->assertSessionHas('bbb.student.alumno_id', 14);
    }

    private function exam(int $group): object
    {
        return (object) ['examen_id' => $group, 'grupo_id' => $group, 'nombre' => 'Examen '.$group,
            'materia' => $group === 1 ? 'Historia' : 'Matemáticas', 'disponible' => true];
    }
}
