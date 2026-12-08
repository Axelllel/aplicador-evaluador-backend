<?php

/**
 * Archivo: ExamCompositionWebTest.php
 * Módulo: tests/Feature
 * Descripción: Valida el flujo web sin creación manual de apartados y su contrato con la API.
 * Autor: Axel Rebollo Zeferino
 * Creado: 20/11/2026
 * Modificado: 20/11/2026 · Composición automática del examen
 */

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\ConPanelFalso;
use Tests\TestCase;

class ExamCompositionWebTest extends TestCase
{
    use ConPanelFalso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPanel();
        $this->conSesionDelPanel();
        $this->prepararLecturas();
        $this->api->responder('GET', '/teacher/exams/1/sections', ['data' => []]);
    }

    public function test_a_draft_with_no_sections_can_receive_questions_directly(): void
    {
        $this->get('/examenes/1/apartados')->assertOk()
            ->assertSee('name="pregunta_id"', false)->assertSee('data-exam-composer', false)
            ->assertDontSee('Nuevo apartado')->assertDontSee('name="apartado_id"', false)
            ->assertSee('Falta asignar 100.00 %');
    }

    public function test_the_add_form_sends_only_the_question_time_and_weight_to_the_automatic_endpoint(): void
    {
        $this->api->responder('POST', '/teacher/exams/1/questions', ['data' => ['examen_pregunta_id' => 5]], 201);
        $this->post('/examenes/1/preguntas', ['pregunta_id' => 3, 'tiempo_segundos' => 90, 'ponderacion' => '25.50'])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.examenes.apartados', ['examen' => 1]));
        $this->assertSame(['pregunta_id' => 3, 'tiempo_segundos' => 90, 'ponderacion' => 25.5], $this->api->llamadasA('POST', '/teacher/exams/1/questions')[0]['datos']);
    }

    public function test_el_alta_con_apartado_explicito_muestra_el_saldo_del_422_y_conserva_la_seleccion(): void
    {
        $error = __('examenes.errores.tope_ponderacion', ['disponible' => '0.01']);
        $rutaApi = '/teacher/exams/1/sections/7/questions';
        $this->api->responder('POST', $rutaApi, ['errors' => ['ponderacion' => [$error]]], 422);
        $this->from('/examenes/1/apartados')->post('/examenes/1/preguntas', [
            'apartado_id' => 7, 'pregunta_id' => 3, 'tiempo_segundos' => 60, 'ponderacion' => '0.02',
        ])->assertRedirect('/examenes/1/apartados')->assertSessionHasErrors(['ponderacion' => $error])
            ->assertSessionHasInput('pregunta_id', 3)->assertSessionHasInput('ponderacion', '0.02');
        $this->assertCount(1, $this->api->llamadasA('POST', $rutaApi));
    }

    public function test_el_422_de_una_edicion_conserva_el_valor_y_el_error_solo_en_su_fila(): void
    {
        $this->prepararLecturas(['preguntas' => []]);
        $this->api->responder('GET', '/teacher/exams/1/sections', ['data' => [[
            'tipo' => 'abierta', 'preguntas' => [
                ['examen_pregunta_id' => 10, 'pregunta_id' => 1, 'enunciado' => 'Primera', 'tiempo_segundos' => 60, 'ponderacion' => '66.67'],
                ['examen_pregunta_id' => 11, 'pregunta_id' => 2, 'enunciado' => 'Segunda', 'tiempo_segundos' => 60, 'ponderacion' => '33.33'],
            ],
        ]]]);
        $error = __('examenes.errores.tope_ponderacion', ['disponible' => '33.33']);
        $this->api->responder('PATCH', '/teacher/exams/1/questions/11/weight', ['errors' => ['ponderacion' => [$error]]], 422);
        $respuesta = $this->from('/examenes/1/apartados')->patch('/examenes/1/preguntas/11/ponderacion', ['nueva_ponderacion' => '33.34'])
            ->assertRedirect('/examenes/1/apartados')->assertSessionHasErrors(['nueva_ponderacion' => $error])
            ->assertSessionHasInput('examen_pregunta_id', 11)->assertSessionHasInput('nueva_ponderacion', '33.34');
        $cookie = $respuesta->getCookie(config('session.cookie'), decrypt: false);
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->get('/examenes/1/apartados')->assertOk()->assertDontSee('data-exam-composer', false)
            ->assertSee('data-composition-text', false)->assertSee('value="66.67"', false)->assertSee('value="33.34"', false)
            ->assertSee('id="error-ponderacion-11"', false)->assertDontSee('id="error-ponderacion-10"', false)->assertSee($error);
    }

    public function test_publication_explicitly_requests_automatic_counts(): void
    {
        $this->api->responder('POST', '/teacher/exams/1/publish', ['data' => ['id' => 1, 'publicado' => true]]);
        $this->post('/examenes/1/publicar')->assertSessionHasNoErrors();
        $this->assertSame(['composicion_automatica' => true], $this->api->llamadasA('POST', '/teacher/exams/1/publish')[0]['datos']);
    }

    public function test_invalid_weight_retains_the_selected_question_and_does_not_call_the_api(): void
    {
        $this->from('/examenes/1/apartados')->post('/examenes/1/preguntas', ['pregunta_id' => 3, 'tiempo_segundos' => 90, 'ponderacion' => '25.555'])
            ->assertSessionHasErrors('ponderacion')->assertSessionHasInput('pregunta_id', 3);
        $this->assertSame([], $this->api->llamadasA('POST', '/teacher/exams/1/questions'));
    }
}
