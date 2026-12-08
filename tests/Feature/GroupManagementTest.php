<?php

/**
 * Archivo: GroupManagementTest.php
 * Módulo: tests/Feature
 * Descripción: Comprueba confirmación escrita, destinos y errores de la eliminación de grupos y alumnos.
 * Autor: Axel Rebollo Zeferino
 * Creado: 24/11/2026
 * Modificado: 24/11/2026 · Equipo BigBitByte · Gestión de grupos
 */

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\ConPanelFalso;
use Tests\TestCase;

class GroupManagementTest extends TestCase
{
    use ConPanelFalso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPanel();
        $this->conSesionDelPanel();
        $this->prepararLecturas(['grupos' => $this->gruposDeEjemplo(1)]);
    }

    public function test_group_confirmation_shows_impact_and_requires_the_exact_word_before_calling_api(): void
    {
        $this->api->responder('GET', '/teacher/groups/1/deletion-preview', ['data' => $this->summary()]);
        $this->get('/grupos')->assertOk()->assertSee(route('panel.grupos.confirmar-eliminacion', 1), false);
        $this->get('/grupos/1/eliminar')->assertOk()->assertSee('Esta acción no se puede deshacer.')
            ->assertSee('Exámenes')->assertSee('ELIMINAR')->assertSee('name="_method" value="DELETE"', false);
        foreach (['', 'eliminar', 'BORRAR'] as $word) {
            $this->delete('/grupos/1', ['confirmacion' => $word])->assertSessionHasErrors('confirmacion');
        }
        $this->assertSame([], $this->api->llamadasA('DELETE', '/teacher/groups/1'));
        $this->api->responder('DELETE', '/teacher/groups/1', ['data' => ['accion' => 'grupo_eliminado', 'grupo_id' => 1]]);
        $this->delete('/grupos/1', ['confirmacion' => 'ELIMINAR'])->assertRedirect(route('panel.grupos'))
            ->assertSessionHas('exito', __('grupos.eliminacion.grupo_eliminado'));
        $this->assertCount(1, $this->api->llamadasA('DELETE', '/teacher/groups/1'));
    }

    public function test_student_confirmation_targets_only_the_selected_group_and_keeps_identity_explicit(): void
    {
        $this->api->responder('GET', '/teacher/groups/1/students', ['data' => [['id' => 14, 'nombre' => 'Alumno de prueba', 'fecha_union' => '2026-11-01', 'intentos_en_grupo' => 2, 'intentos_en_curso' => 0]]]);
        $this->get('/grupos/1/alumnos')->assertOk()->assertSee(route('panel.grupos.alumnos.confirmar-eliminacion', ['grupo' => 1, 'alumno' => 14]), false);
        $this->get('/grupos/1/alumnos/14/eliminar')->assertOk()->assertSee('Alumno de prueba')->assertSee('otros grupos se conservan');
        $this->get('/grupos/1/alumnos/99/eliminar')->assertNotFound();
        $this->get('/grupos/99/alumnos/14/eliminar')->assertNotFound();
        $this->delete('/grupos/1/alumnos/14', ['confirmacion' => 'no'])->assertSessionHasErrors('confirmacion');
        $this->assertSame([], $this->api->llamadasA('DELETE', '/teacher/groups/1/students/14'));
        $this->api->responder('DELETE', '/teacher/groups/1/students/14', ['data' => ['accion' => 'alumno_eliminado']]);
        $this->delete('/grupos/1/alumnos/14', ['confirmacion' => 'ELIMINAR'])->assertRedirect(route('panel.grupos.alumnos', 1))
            ->assertSessionHas('exito', __('grupos.eliminacion.alumno_eliminado'));
    }

    public function test_an_active_attempt_blocks_the_confirmation_and_backend_errors_are_visible(): void
    {
        $this->api->responder('GET', '/teacher/groups/1/deletion-preview', ['data' => $this->summary() + []]);
        $summary = $this->summary();
        $summary['intentos_en_curso'] = 1;
        $this->api->responder('GET', '/teacher/groups/1/deletion-preview', ['data' => $summary]);
        $this->get('/grupos/1/eliminar')->assertOk()->assertSee('Hay un examen en curso.')->assertDontSee('name="confirmacion"', false);
        $this->api->responder('DELETE', '/teacher/groups/1', ['message' => 'Hay un examen en curso. Espera a que termine antes de retirar al alumno o al grupo.'], 409);
        $this->from('/grupos/1/eliminar')->delete('/grupos/1', ['confirmacion' => 'ELIMINAR'])
            ->assertRedirect('/grupos/1/eliminar')->assertSessionHas('error', __('grupos.eliminacion.en_curso'));
        $this->api->responder('GET', '/teacher/groups/99/deletion-preview', ['message' => 'No disponible.'], 404);
        $this->get('/grupos/99/eliminar')->assertNotFound();
    }

    public function test_group_creation_can_continue_to_optional_evaluation_setup(): void
    {
        $this->api->responder('POST', '/teacher/groups', ['data' => ['id' => 1]], 201);
        $this->api->responder('GET', '/teacher/groups/1/evaluations', ['data' => []]);
        $this->get('/grupos')->assertOk()
            ->assertSee(route('panel.grupos.create'), false)
            ->assertDontSee('name="configurar_evaluacion"', false);
        $this->get('/grupos/crear')->assertOk()
            ->assertSee('name="materia"', false)
            ->assertSee('name="configurar_evaluacion"', false);
        $this->from('/grupos/crear')->post('/grupos', ['materia' => '', 'configurar_evaluacion' => '1'])
            ->assertRedirect('/grupos/crear')->assertSessionHasErrors('materia')
            ->assertSessionHas('_old_input.configurar_evaluacion', '1');

        $this->post('/grupos', ['materia' => 'Historia', 'configurar_evaluacion' => '0'])
            ->assertRedirect(route('panel.grupos'));
        $this->post('/grupos', ['materia' => 'Historia', 'fecha_fin' => '2099-05-30', 'configurar_evaluacion' => '1'])
            ->assertRedirect(route('panel.grupos.evaluaciones', 1));

        $this->assertSame(['materia' => 'Historia', 'fecha_fin' => '2099-05-30'], $this->api->llamadasA('POST', '/teacher/groups')[1]['datos']);
        $this->get('/grupos/1/evaluaciones')->assertOk()->assertSee('Configura la escala de evaluación');
        $this->get('/grupos/99/evaluaciones')->assertNotFound();
    }

    public function test_group_forms_forward_the_last_day_and_keep_expired_courses_in_history(): void
    {
        $curso = ['id' => 1, 'materia' => 'Álgebra', 'folio_codigo' => 'ABCD1234', 'activo' => true, 'fecha_fin' => '2099-05-30'];
        $cerrado = ['id' => 2, 'materia' => 'Historia anterior', 'folio_codigo' => 'VIEJO123', 'activo' => false, 'fecha_fin' => '2020-01-01'];
        $this->prepararLecturas(['grupos' => [$curso, $cerrado]]);
        $this->get('/grupos/crear')->assertOk()->assertSee('name="fecha_fin"', false);
        $this->get('/grupos')->assertOk()->assertSee('30/05/2099')
            ->assertSee(route('panel.grupos.vigencia', 1), false)->assertDontSee('Historia anterior');
        $this->get('/grupos?estado=finalizados')->assertOk()->assertSee('Historia anterior')
            ->assertDontSee('VIEJO123')->assertSee(route('panel.grupos.alumnos', 2), false);
        $this->get('/grupos/1/vigencia')->assertOk()->assertSee('value="2099-05-30"', false);
        $this->get('/grupos/2/vigencia')->assertNotFound();
        $this->post('/grupos', ['materia' => 'Álgebra', 'fecha_fin' => '1900-01-01'])->assertSessionHasErrors('fecha_fin');
        $this->api->responder('PATCH', '/teacher/groups/1/vigencia', ['data' => $curso]);
        $this->patch('/grupos/1/vigencia', ['fecha_fin' => ''])->assertRedirect(route('panel.grupos'));
        $this->assertSame(['fecha_fin' => null], $this->api->llamadasA('PATCH', '/teacher/groups/1/vigencia')[0]['datos']);
    }

    private function summary(): array
    {
        return ['id' => 1, 'materia' => 'Historia', 'folio_codigo' => 'FOLIO123', 'activo' => true,
            'alumnos' => 3, 'examenes' => 2, 'intentos' => 4, 'evaluaciones' => 1, 'intentos_en_curso' => 0];
    }
}
