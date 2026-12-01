<?php

/**
 * Archivo: IngresoAlumnoPinTest.php
 * Módulo: tests/Feature
 * Descripción: Gestiona y verifica el módulo IngresoAlumnoPinTest.
 * Autor: Axel Rebollo Zeferino
 * Creado: 22/11/2026
 * Modificado: 22/11/2026 · Equipo BigBitByte · Integración de requisitos pendientes
 */

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IngresoAlumnoPinTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::shouldReceive('getConnections')->andReturn([]);
    }

    public function test_el_portal_crea_el_perfil_y_muestra_el_pin(): void
    {
        config(['services.student_pin.pepper' => 'clave-local-de-prueba']);

        DB::shouldReceive('selectOne')
            ->once()
            ->withArgs(fn (string $sql, array $datos) => str_contains($sql, 'fn_crear_alumno_con_pin')
                && $datos[0] === 'GRUPO1'
                && $datos[1] === 'Ana Pérez'
                && preg_match('/^[0-9a-f]{64}$/', $datos[2]) === 1)
            ->andReturn($this->perfil());

        $respuesta = $this->postJson(route('student.join'), [
            'folio_codigo' => 'GRUPO1',
            'nombre' => 'Ana Pérez',
        ]);

        $respuesta->assertCreated()
            ->assertJsonPath('data.alumno_id', 17)
            ->assertJsonPath('data.modo', 'nuevo')
            ->assertSessionHas('bbb.student.alumno_id', 17);
        $this->assertMatchesRegularExpression('/^[A-Z]{4}[0-9]{2}$/', $respuesta->json('data.codigo_acceso'));
    }

    public function test_el_portal_reingresa_al_mismo_perfil_con_el_pin(): void
    {
        config(['services.student_pin.pepper' => 'clave-local-de-prueba']);

        DB::shouldReceive('selectOne')
            ->once()
            ->withArgs(fn (string $sql, array $datos) => str_contains($sql, 'fn_ingresar_alumno_sesion_pin')
                && $datos === ['GRUPO1', hash_hmac('sha256', 'ABCD27', 'clave-local-de-prueba')])
            ->andReturn($this->perfil());

        $this->postJson(route('student.join'), [
            'folio_codigo' => 'GRUPO1',
            'codigo_acceso' => 'ABCD27',
        ])->assertOk()
            ->assertJsonPath('data.alumno_id', 17)
            ->assertJsonPath('data.modo', 'reingreso')
            ->assertJsonMissingPath('data.codigo_acceso')
            ->assertSessionHas('bbb.student.alumno_id', 17);
    }

    public function test_no_se_puede_crear_un_perfil_sin_el_primer_grupo(): void
    {
        DB::shouldReceive('selectOne')->never();
        $this->postJson(route('student.join'), ['nombre' => 'Ana Pérez'])
            ->assertUnprocessable()->assertJsonValidationErrors('folio_codigo')
            ->assertSessionMissing('bbb.student');
    }

    private function perfil(): object
    {
        return (object) [
            'alumno_id' => 17,
            'credencial_version' => 1,
            'grupo_id' => 4,
            'materia' => 'Historia',
            'nombre' => 'Ana Pérez',
        ];
    }
}
