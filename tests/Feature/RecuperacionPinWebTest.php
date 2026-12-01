<?php

/**
 * Archivo: RecuperacionPinWebTest.php
 * Módulo: tests/Feature
 * Descripción: Solicitudes verificadas y entrega única del PIN sin caché ni sesión.
 * Autor: Axel Rebollo Zeferino
 * Creado: 01/12/2026
 * Modificado: 01/12/2026 · Axel Rebollo Zeferino · Recuperación controlada
 */

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\ConPanelFalso;
use Tests\TestCase;

class RecuperacionPinWebTest extends TestCase
{
    use ConPanelFalso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPanel();
        $this->conSesionDelPanel();
        $this->prepararLecturas();
        $this->api->responder('GET', '/teacher/groups/1/students', ['data' => [
            ['id' => 14, 'nombre' => 'Ana', 'fecha_union' => '2026-11-01', 'intentos_en_grupo' => 2],
        ]]);
    }

    public function test_el_docente_confirma_el_nombre_y_recibe_el_pin_sin_motivo_ni_segunda_persona(): void
    {
        $this->get('/grupos/1/alumnos')->assertOk()->assertSee('Recuperar acceso');
        $this->get('/grupos/1/alumnos/14/recuperar-pin')->assertOk()->assertSee('Ana')->assertSee('Generar nuevo PIN')
            ->assertDontSee('name="motivo"', false)->assertDontSee('name="identidad_verificada"', false);
        $this->get('/grupos/99/alumnos/14/recuperar-pin')->assertNotFound();
        $this->get('/grupos/1/alumnos/99/recuperar-pin')->assertNotFound();
        $this->post('/grupos/1/alumnos/14/recuperar-pin')->assertSessionHasErrors('nombre_confirmacion');
        $this->assertSame([], $this->api->llamadasA('POST', '/teacher/groups/1/students/14/pin-reset'));
        $this->api->responder('POST', '/teacher/groups/1/students/14/pin-reset', ['data' => ['alumno_id' => 14, 'codigo_acceso' => 'EFGH56']]);
        $this->post('/grupos/1/alumnos/14/recuperar-pin', ['nombre_confirmacion' => 'Ana'])->assertOk()->assertSee('EFGH56')
            ->assertHeader('Cache-Control', 'no-store, private')->assertSessionMissing('codigo_acceso');
        $this->assertStringNotContainsString('EFGH56', json_encode(session()->all()));
        $this->assertSame([], $this->api->llamadasA('POST', '/teacher/groups/1/students/14/pin-recovery'));
        $this->get('/recuperacion-pin')->assertOk()->assertSee('Ana')->assertDontSee('Pendiente de autorización')->assertDontSee('EFGH56');
        $this->get('/recuperacion-pin?grupo=99')->assertNotFound();
    }

    public function test_un_nombre_distinto_muestra_el_error_sin_emitir_pin(): void
    {
        $this->api->responder('POST', '/teacher/groups/1/students/14/pin-reset', ['errors' => ['nombre_confirmacion' => ['El nombre no coincide con el registrado para este alumno.']]], 422);
        $this->from('/grupos/1/alumnos/14/recuperar-pin')->post('/grupos/1/alumnos/14/recuperar-pin', ['nombre_confirmacion' => 'Otra persona'])
            ->assertRedirect('/grupos/1/alumnos/14/recuperar-pin')->assertSessionHasErrors('nombre_confirmacion');
    }

    public function test_entrega_el_pin_solo_en_la_respuesta_y_no_lo_guarda_en_sesion(): void
    {
        $this->api->responder('POST', '/support/pin-recovery/1/authorize', ['data' => ['codigo_acceso' => 'EFGH56', 'alumno_id' => 14]]);
        $this->post('/recuperacion-pin/1/autorizar', ['entrega_presencial' => '1'])->assertOk()->assertSee('EFGH56')
            ->assertHeader('Cache-Control', 'no-store, private')->assertSessionMissing('codigo_acceso');
        $this->assertStringNotContainsString('EFGH56', json_encode(session()->all()));
        $this->api->responder('GET', '/support/pin-recovery', ['data' => []]);
        $this->get('/recuperacion-pin')->assertOk()->assertDontSee('EFGH56');
        $this->get('/recuperacion-pin/1/autorizar')->assertStatus(405);
    }

    public function test_no_muestra_un_pin_cuando_la_api_rechaza_la_autorizacion(): void
    {
        $this->api->responder('POST', '/support/pin-recovery/1/authorize', ['message' => 'Operación no disponible'], 403);
        $this->from('/recuperacion-pin')->post('/recuperacion-pin/1/autorizar', ['entrega_presencial' => '1'])
            ->assertRedirect('/recuperacion-pin')->assertSessionHas('error', fn ($value) => str_contains($value, 'no pertenece a tus grupos'));
    }
}
