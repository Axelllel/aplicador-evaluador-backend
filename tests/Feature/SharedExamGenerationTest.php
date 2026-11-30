<?php

/**
 * Archivo: SharedExamGenerationTest.php
 * Módulo: tests/Feature
 * Descripción: Verifica banco común, creación con IA y orientación inicial sin grupo en el panel.
 * Autor: Axel Rebollo Zeferino
 * Creado: 30/11/2026
 * Modificado: 30/11/2026 · Equipo BigBitByte · Exámenes con IA
 */

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\ConPanelFalso;
use Tests\TestCase;

class SharedExamGenerationTest extends TestCase
{
    use ConPanelFalso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPanel();
        $this->conSesionDelPanel();
        $this->prepararLecturas();
    }

    public function test_sin_grupos_el_aviso_aparece_antes_de_la_lista_y_no_ofrece_un_formulario_inutil(): void
    {
        $this->prepararLecturas(['grupos' => []]);
        $this->get('/examenes')->assertOk()->assertSeeInOrder(['Primero crea un grupo', 'Crear mi primer grupo', 'titulo-lista-de-examenes'], false)
            ->assertSee('data-no-group-notice', false)->assertDontSee('data-ai-exam-form', false);
    }

    public function test_ia_es_principal_y_el_banco_manual_sigue_disponible(): void
    {
        $this->get('/examenes')->assertOk()->assertSeeInOrder(['Generar con IA', 'Seleccionar del banco', 'titulo-lista-de-examenes'], false)
            ->assertSee('data-ai-exam-fields', false)->assertSee('name="composicion[relacion_columnas]"', false)
            ->assertSee('Generar examen con IA');
    }

    public function test_crear_con_ia_envia_composicion_y_abre_el_progreso(): void
    {
        $this->api->responder('POST', '/teacher/exams', ['data' => ['id' => 9, 'generacion_ia' => true]], 201);
        $datos = ['grupo_id' => 1, 'nombre' => 'Historia', 'fecha_apertura' => now()->addHour()->format('Y-m-d\TH:i'), 'fecha_cierre' => now()->addDay()->format('Y-m-d\TH:i'),
            'orden' => 'aleatorio', 'escala' => '0-10', 'plataforma_permitida' => 'ambas', 'resultado_visible' => 'oculto',
            'modo' => 'ia', 'tema' => 'Historia universal', 'nivel' => 'intermedio', 'tiempo_segundos' => 60,
            'composicion' => ['opcion_multiple' => 3, 'relacion_columnas' => 1, 'abierta' => 0, 'programacion' => 0]];
        $this->post('/examenes', $datos)->assertSessionHasNoErrors()->assertRedirect(route('panel.examenes.generacion', ['examen' => 9]));
        $this->assertSame($datos['composicion'], $this->api->llamadasA('POST', '/teacher/exams')[0]['datos']['composicion']);
        $datos['composicion']['opcion_multiple'] = 0;
        $datos['composicion']['relacion_columnas'] = 0;
        $this->post('/examenes', $datos)->assertSessionHasErrors('composicion');
    }

    public function test_preguntas_de_otros_docentes_se_consultan_sin_botones_de_edicion_y_no_consumen_la_cuota_propia(): void
    {
        $this->prepararLecturas(['preguntas' => [['id' => 5, 'tipo' => 'abierta', 'enunciado' => 'Pregunta compartida de historia', 'opciones' => null,
            'respuesta_modelo' => 'Referencia', 'propia' => false, 'en_uso' => false]]]);
        $this->get('/banco-de-preguntas')->assertOk()->assertSee('Pregunta compartida de historia')->assertSee('Compartida · solo consulta')
            ->assertDontSee('confirmar-eliminar-pregunta-5', false);
        $this->get('/banco-de-preguntas/5/editar')->assertNotFound();
    }

    public function test_progreso_y_reintentos_conservan_el_mensaje_de_error_y_el_acceso_a_revision(): void
    {
        $this->api->responder('GET', '/teacher/exams/9/generation', ['data' => ['nombre' => 'Historia', 'creadas' => 20, 'total' => 21, 'estado' => 'fallido']]);
        $this->get('/examenes/9/generacion')->assertOk()->assertSee('20 / 21')->assertSee('Revisar borrador')->assertSee('Detener IA y continuar manualmente');
        $this->api->responder('POST', '/teacher/exams/9/generation/next', ['message' => 'Espera un momento y vuelve a intentar.'], 429);
        $this->postJson('/examenes/9/generacion')->assertStatus(429)->assertJsonPath('message', 'Espera un momento y vuelve a intentar.');
        $this->api->responder('POST', '/teacher/exams/9/generation/cancel', ['data' => ['estado' => 'cancelado']]);
        $this->post('/examenes/9/generacion/manual')->assertRedirect(route('panel.examenes.apartados', ['examen' => 9]));
    }
}
