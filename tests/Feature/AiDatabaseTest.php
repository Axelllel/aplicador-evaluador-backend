<?php

/**
 * Archivo: AiDatabaseTest.php
 * Módulo: tests/Feature
 * Descripción: Gestiona y verifica el módulo AiDatabaseTest.
 * Autor: Axel Rebollo Zeferino
 * Creado: 22/11/2026
 * Modificado: 22/11/2026 · Equipo BigBitByte · Integración de requisitos pendientes
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\SesionPanelService;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PDO;
use PDOException;
use Tests\TestCase;

class AiDatabaseTest extends TestCase
{
    private const TEACHER = '11111111-1111-4111-8111-111111111111';

    private const OTHER = '22222222-2222-4222-8222-222222222222';

    private const OPERATION = '33333333-3333-4333-8333-333333333333';

    private PDO $admin;

    private static bool $prepared = false;

    protected function setUp(): void
    {
        parent::setUp();
        $port = getenv('AI_TEST_PG_PORT');
        if (! $port) {
            $this->markTestSkipped('Requiere PostgreSQL desechable y AI_TEST_PG_PORT.');
        }
        $root = new PDO('pgsql:host=127.0.0.1;port='.(int) $port.';dbname=postgres', 'postgres');
        if (! self::$prepared) {
            $root->exec('DROP DATABASE IF EXISTS bbb_ai_testing');
            $root->exec("CREATE DATABASE bbb_ai_testing ENCODING 'UTF8' TEMPLATE template0");
        }
        $this->admin = new PDO('pgsql:host=127.0.0.1;port='.(int) $port.';dbname=bbb_ai_testing', 'postgres');
        if (! self::$prepared) {
            $this->admin->exec("CREATE SCHEMA auth; CREATE TABLE auth.users(id uuid PRIMARY KEY); DO $$ BEGIN IF NOT EXISTS(SELECT 1 FROM pg_roles WHERE rolname='anon') THEN CREATE ROLE anon; END IF; IF NOT EXISTS(SELECT 1 FROM pg_roles WHERE rolname='authenticated') THEN CREATE ROLE authenticated; END IF; END $$");
            $this->admin->exec(str_replace('CREATE EXTENSION IF NOT EXISTS pgcrypto;', '', file_get_contents(base_path('supabase/migrations/20261025191750_estructura_base_datos.sql'))));
            foreach (['20261025194447_seguridad_roles.sql', '20261026213000_restringir_acceso_directo.sql',
                '20261026214000_rls_docente_grupo_pregunta.sql', '20261026214500_rls_fase2_tablas_restantes.sql',
                '20261030010000_flujo_examen_evaluacion.sql', '20261120130000_asistencia_ia_groq.sql', '20261123010000_control_tiempo_intentos.sql', '20261123030000_calificacion_en_segundo_plano.sql', '20261123050000_revocacion_sesiones_docente.sql', '20261124010000_calificacion_relacion_columnas.sql', '20261130010000_banco_compartido_examen_ia.sql',
                '20261206230000_vigencia_cursos.sql'] as $file) {
                $sql = file_get_contents(base_path('supabase/migrations/'.$file));
                if ($file === '20261025194447_seguridad_roles.sql' && $this->admin->query("SELECT 1 FROM pg_roles WHERE rolname='laravel_app'")->fetchColumn()) {
                    $sql = str_replace('CREATE ROLE laravel_app', 'ALTER ROLE laravel_app', $sql);
                }
                $this->admin->exec($sql);
            }
            self::$prepared = true;
        }
        $this->admin->exec('TRUNCATE auth.users,public.paquete,public.alumno CASCADE');
        $this->admin->exec("INSERT INTO auth.users VALUES ('".self::TEACHER."'),('".self::OTHER."'); INSERT INTO public.paquete(id,nombre,max_grupos,max_preguntas,max_alumnos,precio) VALUES(1,'Prueba',10,100,30,10)");
        foreach ([self::TEACHER, self::OTHER] as $teacher) {
            $this->admin->exec("INSERT INTO public.docente(id,nombre,correo,paquete_id,estado_pago) VALUES('$teacher','Docente privado','$teacher@example.test',1,'activo'); INSERT INTO public.pago(docente_id,paquete_id,monto,estado,fecha_fin_vigencia) VALUES('$teacher',1,10,'confirmado',now()+interval '30 days')");
        }
        $this->admin->exec("INSERT INTO public.grupo(id,docente_id,materia,folio_codigo) VALUES(1,'".self::TEACHER."','Curso','FOLIO-PRIVADO');
INSERT INTO public.alumno(id,nombre) VALUES(14,'Alumno privado');
INSERT INTO public.alumno_grupo(alumno_id,grupo_id) VALUES(14,1);
INSERT INTO public.examen(id,grupo_id,nombre,fecha_apertura,fecha_cierre,orden,escala,plataforma_permitida,publicado) VALUES(1,1,'Examen',now()-interval '1 day',now()+interval '1 day','fijo','0-10','ambas',true);
INSERT INTO public.apartado(id,examen_id,tipo,cantidad_preguntas) VALUES(1,1,'abierta',1);
INSERT INTO public.pregunta(id,docente_id,tipo,enunciado,respuesta_modelo) VALUES(1,'".self::TEACHER."','abierta','Define variable.','Un valor modificable.');
INSERT INTO public.examen_pregunta(id,apartado_id,pregunta_id,tiempo_segundos,ponderacion,respuesta_modelo_snapshot) VALUES(1,1,1,60,100,'Un valor modificable.');
INSERT INTO public.intento_examen(id,examen_id,alumno_id,estado,fecha_entrega) VALUES(1,1,14,'finalizado',now());
INSERT INTO public.respuesta_alumno(id,intento_id,examen_pregunta_id,respuesta_texto) VALUES(1,1,1,'Un valor que cambia.');");
        config(['database.default' => 'ai_testing', 'database.connections.ai_testing' => ['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => (int) $port,
            'database' => 'bbb_ai_testing', 'username' => 'postgres', 'password' => '', 'charset' => 'utf8', 'prefix' => '', 'sslmode' => 'disable'],
            'services.supabase.url' => 'https://auth.example.test', 'services.supabase.key' => 'fake-public-key',
            'ai.enabled' => true, 'ai.key' => 'fake-private-key', 'ai.teacher_daily_requests' => 20,
            'ai.global_daily_requests' => 100, 'ai.global_daily_tokens' => 150000, 'ai.global_minute_requests' => 50]);
        DB::purge('ai_testing');
        DB::statement('SET ROLE laravel_app');
        Http::preventStrayRequests();
        $this->provider();
        $this->withToken('fake-token');
    }

    protected function tearDown(): void
    {
        if (isset($this->admin)) {
            DB::disconnect('ai_testing');
        }
        parent::tearDown();
    }

    public function test_proposal_persists_without_final_grade_then_teacher_saves_and_audits_the_final_grade(): void
    {
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertOk()->assertJsonPath('data.puntaje', 85)->assertJsonPath('data.reutilizado', false);
        $row = $this->admin->query('SELECT puntaje_ia,calificacion_final,revisada_manual,tokens_consumidos FROM public.respuesta_alumno WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        $this->assertEquals(85, $row['puntaje_ia']);
        $this->assertNull($row['calificacion_final']);
        $this->assertFalse($row['revisada_manual']);
        $this->assertSame(250, $row['tokens_consumidos']);
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.historial_calificacion')->fetchColumn());
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertOk()->assertJsonPath('data.reutilizado', true);
        $this->assertGroqCalls(1);
        $this->getJson('/api/v1/teacher/attempts/1/answers')->assertOk()->assertJsonPath('data.respuestas.0.retroalimentacion_ia.proveedor', 'groq');
        $this->getJson('/api/v1/teacher/exams/1/results')->assertOk()->assertJsonPath('data.resultados.0.calificacion', null);
        $this->patchJson('/api/v1/teacher/answers/1/grade', ['calificacion' => 90, 'motivo' => 'Revisión docente.'])->assertOk();
        $this->assertEquals(90, $this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno WHERE id=1')->fetchColumn());
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.historial_calificacion')->fetchColumn());
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertNotFound();
        $this->getJson('/api/v1/teacher/exams/1/results')->assertOk()->assertJsonPath('data.resultados.0.calificacion', 9);
        $this->assertGroqCalls(1);
    }

    public function test_historical_submission_can_be_prepared_once_and_the_worker_produces_a_proposal_for_teacher_review(): void
    {
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.trabajo_calificacion')->fetchColumn());
        $this->postJson('/api/v1/teacher/attempts/1/prepare-grading')->assertAccepted()->assertJsonPath('data.tareas_preparadas', 2);
        $this->postJson('/api/v1/teacher/attempts/1/prepare-grading')->assertAccepted()->assertJsonPath('data.tareas_preparadas', 0);
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.trabajo_calificacion')->fetchColumn());
        $this->artisan('examenes:procesar-calificaciones')->assertSuccessful();
        $this->assertGroqCalls(1);
        $this->assertEquals(85, $this->admin->query('SELECT puntaje_ia FROM public.respuesta_alumno')->fetchColumn());
        $this->assertNull($this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno')->fetchColumn());
        $this->getJson('/api/v1/teacher/attempts/1/answers')->assertOk()->assertJsonPath('data.intento.ia_automatica_disponible', true)
            ->assertJsonPath('data.respuestas.0.estado_ia', 'completo');
        $this->provider(self::OTHER);
        $this->postJson('/api/v1/teacher/attempts/1/prepare-grading')->assertNotFound();
        $this->assertGroqCalls(0);
    }

    public function test_matching_generation_accepts_an_empty_reference_and_preserves_pairs_in_the_web_editor(): void
    {
        $pairs = [['izquierda' => 'Variable', 'derecha' => 'Valor modificable'], ['izquierda' => 'Constante', 'derecha' => 'Valor fijo']];
        $this->provider(output: ['preguntas' => [['enunciado' => 'Relaciona los conceptos.', 'respuesta_modelo' => '', 'opciones' => [], 'pares' => $pairs]]]);
        $this->withSession([SesionPanelService::CLAVE => SesionPanelService::datosParaSesion([
            'access_token' => 'fake-token', 'refresh_token' => 'fake-refresh', 'expires_in' => 3600,
            'docente' => ['id' => self::TEACHER, 'nombre' => 'Docente', 'correo' => 'private@example.test'],
        ])]);
        $this->post(route('panel.ia.generar'), array_replace($this->generation(), ['tipo' => 'relacion_columnas']))
            ->assertRedirect()->assertSessionMissing('ia_error')->assertSessionHas('ia_borradores.preguntas.0.opciones', $pairs);
        $this->post(route('panel.ia.borrador', ['indice' => 0]))->assertRedirect()->assertSessionHasInput('pares_lista', $pairs);
        $this->assertGroqCalls(1);
    }

    public function test_generation_is_idempotent_private_and_does_not_insert_into_the_bank(): void
    {
        $this->provider(output: $this->questionsOutput());
        $this->postJson('/api/v1/teacher/ai/questions', $this->generation())->assertOk()->assertJsonPath('data.preguntas.0.respuesta_modelo', 'Dos');
        $this->postJson('/api/v1/teacher/ai/questions', $this->generation())->assertOk()->assertJsonPath('data.reutilizado', true);
        $this->postJson('/api/v1/teacher/ai/questions', array_replace($this->generation(), ['tema' => 'Cambio de tema']))->assertConflict();
        $this->assertGroqCalls(1);
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.pregunta')->fetchColumn());
        $this->provider(self::OTHER, $this->questionsOutput());
        $this->postJson('/api/v1/teacher/ai/questions', $this->generation())->assertConflict();
        $this->admin->exec('SET ROLE laravel_app');
        $this->admin->exec("SELECT set_config('app.docente_id','".self::OTHER."',false)");
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.solicitud_ia')->fetchColumn());
        $this->admin->exec('RESET ROLE');
    }

    public function test_web_actions_use_the_real_api_with_short_database_context_and_keep_drafts_in_session(): void
    {
        $this->withSession([SesionPanelService::CLAVE => SesionPanelService::datosParaSesion([
            'access_token' => 'fake-token', 'refresh_token' => 'fake-refresh', 'expires_in' => 3600,
            'docente' => ['id' => self::TEACHER, 'nombre' => 'Docente privado', 'correo' => 'private@example.test'],
        ])]);
        $this->provider(output: $this->questionsOutput());
        $this->post(route('panel.ia.generar'), $this->generation())->assertRedirect(route('panel.banco-de-preguntas').'#generar-con-ia')
            ->assertSessionHas('ia_borradores.preguntas.0.respuesta_modelo', 'Dos');
        $this->assertGroqCalls(1);
        $this->provider();
        $this->post(route('panel.ia.sugerir', ['examen' => 1, 'intento' => 1, 'respuesta' => 1]))
            ->assertRedirect(route('panel.resultados.intento', ['examen' => 1, 'intento' => 1]).'#respuesta-1')->assertSessionMissing('ia_error');
        $this->assertGroqCalls(1);
        $this->assertNull($this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno WHERE id=1')->fetchColumn());
    }

    public function test_invalid_output_does_not_write_a_score_and_three_attempts_stop_further_provider_calls(): void
    {
        $this->provider(output: array_replace($this->proposal(), ['puntaje' => 200]));
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/teacher/ai/answers/1')->assertStatus(502);
        }
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertStatus(429);
        $this->assertGroqCalls(3);
        $row = $this->admin->query('SELECT puntaje_ia,calificacion_final FROM public.respuesta_alumno WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        $this->assertNull($row['puntaje_ia']);
        $this->assertNull($row['calificacion_final']);
        $this->assertSame(3, (int) $this->admin->query('SELECT intentos FROM public.solicitud_ia')->fetchColumn());
    }

    public function test_durable_request_and_token_quotas_stop_calls_before_provider_access(): void
    {
        $this->provider(output: $this->questionsOutput());
        config(['ai.teacher_daily_requests' => 1]);
        $this->postJson('/api/v1/teacher/ai/questions', $this->generation())->assertOk();
        $this->postJson('/api/v1/teacher/ai/questions', array_replace($this->generation(), ['operacion_id' => '44444444-4444-4444-8444-444444444444']))->assertStatus(429);
        $this->assertGroqCalls(1);
        $this->assertSame(250, (int) $this->admin->query('SELECT presupuesto_consumido FROM public.solicitud_ia')->fetchColumn());
        config(['ai.teacher_daily_requests' => 20, 'ai.global_daily_tokens' => 1]);
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertStatus(429);
        $this->assertGroqCalls(1);
    }

    public function test_other_teachers_unfinished_attempts_multiple_choice_and_expired_plans_cannot_use_grading_ai(): void
    {
        $this->provider(self::OTHER);
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertNotFound();
        $this->provider();
        $this->admin->exec("UPDATE public.intento_examen SET estado='en_progreso'");
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertNotFound();
        $this->admin->exec("UPDATE public.intento_examen SET estado='finalizado'; UPDATE public.pregunta SET tipo='opcion_multiple'");
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertNotFound();
        $this->admin->exec("UPDATE public.pregunta SET tipo='abierta'; UPDATE public.pago SET fecha_fin_vigencia=now()-interval '1 hour',fecha_inicio_vigencia=now()-interval '2 hours'");
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertForbidden();
        $this->assertGroqCalls(0);
    }

    public function test_stale_snapshot_and_a_concurrent_manual_grade_are_preserved_without_storing_the_proposal(): void
    {
        $this->provider(during: function (): void {
            $this->admin->exec("UPDATE public.examen_pregunta SET respuesta_modelo_snapshot='Nuevo criterio.'; UPDATE public.respuesta_alumno SET calificacion_final=91,revisada_manual=true");
        });
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertConflict();
        $row = $this->admin->query('SELECT puntaje_ia,calificacion_final FROM public.respuesta_alumno WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        $this->assertNull($row['puntaje_ia']);
        $this->assertEquals(91, $row['calificacion_final']);
    }

    public function test_completed_proposal_is_not_displayed_if_its_original_content_changes(): void
    {
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertOk();
        $this->admin->exec("UPDATE public.respuesta_alumno SET respuesta_texto='Respuesta corregida.'");
        $this->getJson('/api/v1/teacher/attempts/1/answers')->assertOk()->assertJsonPath('data.respuestas.0.retroalimentacion_ia', null)->assertJsonPath('data.respuestas.0.puntaje_ia', null);
    }

    public function test_missing_key_or_migration_is_actionable_and_does_not_call_groq(): void
    {
        config(['ai.key' => null]);
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertStatus(503)->assertJsonFragment(['message' => 'La IA aún no está configurada. Agrega GROQ_API_KEY en el servidor.']);
        config(['ai.key' => 'fake-private-key']);
        $this->admin->exec('DROP FUNCTION public.fn_ia_reservar(uuid,text,text,text,bigint,integer,integer,integer,integer,integer)');
        try {
            $this->postJson('/api/v1/teacher/ai/answers/1')->assertStatus(503)->assertJsonFragment(['message' => 'Falta habilitar la migración de IA en la base de datos. No se realizó la consulta.']);
            $this->assertGroqCalls(0);
        } finally {
            $this->admin->exec(file_get_contents(base_path('supabase/migrations/20261120130000_asistencia_ia_groq.sql')));
        }
    }

    public function test_rls_blocks_direct_proposal_writes_and_public_function_execution_and_migration_is_repeatable(): void
    {
        $this->admin->exec('SET ROLE laravel_app');
        $this->expectState('42501', fn () => $this->admin->exec('UPDATE public.solicitud_ia SET intentos=0'));
        $this->admin->exec('RESET ROLE; SET ROLE authenticated');
        $this->expectState('42501', fn () => $this->admin->query("SELECT public.fn_ia_reservar('".self::OPERATION."','preguntas',repeat('a',64),'modelo',null,100,20,100,10000,6)"));
        $this->admin->exec('RESET ROLE');
        $this->admin->exec(file_get_contents(base_path('supabase/migrations/20261120130000_asistencia_ia_groq.sql')));
        $this->postJson('/api/v1/teacher/ai/answers/1')->assertOk();
    }

    public function test_missing_or_invalid_authentication_never_reaches_the_provider(): void
    {
        $this->withToken('')->postJson('/api/v1/teacher/ai/answers/1')->assertUnauthorized();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['auth.example.test/*' => Http::response([], 401)]);
        $this->withToken('bad-token')->postJson('/api/v1/teacher/ai/answers/1')->assertUnauthorized();
        $this->assertGroqCalls(0);
    }

    public function test_primera_revision_de_nota_automatica_no_pide_motivo_y_una_correccion_posterior_si(): void
    {
        $this->admin->exec('UPDATE public.respuesta_alumno SET calificacion_final=80,revisada_manual=false WHERE id=1');
        $this->patchJson('/api/v1/teacher/answers/1/grade', ['calificacion' => 90])->assertOk();
        $this->assertSame('Primera revisión docente.', $this->admin->query('SELECT motivo FROM public.historial_calificacion')->fetchColumn());
        $this->patchJson('/api/v1/teacher/answers/1/grade', ['calificacion' => 90])->assertOk()->assertJsonPath('data.actualizadas', 0);
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.historial_calificacion')->fetchColumn());
        $this->patchJson('/api/v1/teacher/answers/1/grade', ['calificacion' => 70])->assertUnprocessable()->assertJsonValidationErrors('respuestas.1.motivo');
        $this->patchJson('/api/v1/teacher/answers/1/grade', ['calificacion' => 70, 'motivo' => 'Corrección tras revisar el desarrollo'])->assertOk();
        $this->assertEquals(70, $this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno WHERE id=1')->fetchColumn());
    }

    private function segundaRespuestaParaRevision(): void
    {
        $this->admin->exec("INSERT INTO public.pregunta(id,docente_id,tipo,enunciado,respuesta_modelo) VALUES(2,'".self::TEACHER."','abierta','Otra pregunta','Referencia');
INSERT INTO public.examen_pregunta(id,apartado_id,pregunta_id,tiempo_segundos,ponderacion,respuesta_modelo_snapshot) VALUES(2,1,2,60,50,'Referencia');
INSERT INTO public.respuesta_alumno(id,intento_id,examen_pregunta_id,respuesta_texto,calificacion_final,revisada_manual) VALUES(2,1,2,'Respuesta',50,true);");
    }

    public function test_guardado_conjunto_es_atomico_y_no_duplica_revisiones_sin_cambios(): void
    {
        $this->segundaRespuestaParaRevision();
        $this->patchJson('/api/v1/teacher/attempts/1/grades', ['respuestas' => [
            ['id' => 1, 'calificacion' => 85], ['id' => 2, 'calificacion' => 60],
        ]])->assertUnprocessable()->assertJsonValidationErrors('respuestas.2.motivo');
        $this->assertNull($this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno WHERE id=1')->fetchColumn());
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.historial_calificacion')->fetchColumn());
        $this->patchJson('/api/v1/teacher/attempts/1/grades', ['respuestas' => [
            ['id' => 1, 'calificacion' => 85], ['id' => 2, 'calificacion' => 50],
        ]])->assertOk()->assertJsonPath('data.actualizadas', 1);
        $this->assertEquals(85, $this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno WHERE id=1')->fetchColumn());
        $this->patchJson('/api/v1/teacher/attempts/1/grades', ['respuestas' => [
            ['id' => 1, 'calificacion' => 85], ['id' => 2, 'calificacion' => 50],
        ]])->assertOk()->assertJsonPath('data.actualizadas', 0);
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.historial_calificacion')->fetchColumn());
    }

    public function test_guardado_conjunto_rechaza_respuestas_ajenas_duplicadas_y_notas_invalidas(): void
    {
        $this->patchJson('/api/v1/teacher/attempts/1/grades', ['respuestas' => [
            ['id' => 1, 'calificacion' => 85], ['id' => 999, 'calificacion' => 50],
        ]])->assertNotFound();
        $this->patchJson('/api/v1/teacher/attempts/1/grades', ['respuestas' => [
            ['id' => 1, 'calificacion' => 85], ['id' => 1, 'calificacion' => 50],
        ]])->assertUnprocessable();
        $this->patchJson('/api/v1/teacher/attempts/1/grades', ['respuestas' => [['id' => 1, 'calificacion' => 101]]])->assertUnprocessable();
        $this->provider(self::OTHER);
        $this->patchJson('/api/v1/teacher/attempts/1/grades', ['respuestas' => [['id' => 1, 'calificacion' => 85]]])->assertNotFound();
        $this->assertNull($this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno WHERE id=1')->fetchColumn());
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.historial_calificacion')->fetchColumn());
    }

    public function test_banco_comun_permite_reutilizar_sin_exponer_grupos_y_bloquea_la_edicion_del_autor_si_otro_docente_ya_la_usa(): void
    {
        $this->admin->exec("INSERT INTO public.pregunta(id,docente_id,tipo,enunciado,respuesta_modelo) VALUES(9,'".self::TEACHER."','abierta','Pregunta común nueva','Referencia común');
INSERT INTO public.grupo(id,docente_id,materia,folio_codigo) VALUES(2,'".self::OTHER."','Privado','OTRO-FOLIO');
INSERT INTO public.examen(id,grupo_id,nombre,fecha_apertura,fecha_cierre,orden,escala,plataforma_permitida) VALUES(2,2,'Compartido',now()+interval '1 hour',now()+interval '1 day','fijo','0-10','ambas');
SELECT setval(pg_get_serial_sequence('public.apartado','id'),10); SELECT setval(pg_get_serial_sequence('public.examen_pregunta','id'),10);");
        $this->provider(self::OTHER);
        $this->getJson('/api/v1/teacher/questions')->assertOk()->assertJsonPath('data.0.id', 9)->assertJsonPath('data.0.propia', false);
        $this->getJson('/api/v1/teacher/groups')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 2);
        $this->putJson('/api/v1/teacher/questions/9', ['tipo' => 'abierta', 'enunciado' => 'Alterado'])->assertNotFound();
        $this->deleteJson('/api/v1/teacher/questions/9')->assertNotFound();
        $this->postJson('/api/v1/teacher/exams/2/questions', ['pregunta_id' => 9, 'tiempo_segundos' => 60, 'ponderacion' => 100])->assertCreated();
        $this->postJson('/api/v1/teacher/exams/2/publish', ['composicion_automatica' => true])->assertOk();
        $this->assertSame('Referencia común', $this->admin->query('SELECT respuesta_modelo_snapshot FROM public.examen_pregunta WHERE pregunta_id=9')->fetchColumn());
        $this->provider();
        $this->getJson('/api/v1/teacher/questions')->assertOk()->assertJsonPath('data.0.en_uso', true)->assertJsonPath('data.0.propia', true);
        $this->putJson('/api/v1/teacher/questions/9', ['tipo' => 'abierta', 'enunciado' => 'Alterado'])->assertConflict();
        $this->deleteJson('/api/v1/teacher/questions/9')->assertConflict();
        $this->admin->exec("SELECT set_config('app.docente_id','".self::TEACHER."',false); SET ROLE laravel_app");
        $this->expectState('P2101', fn () => $this->admin->exec("UPDATE public.pregunta SET enunciado='Cambio directo' WHERE id=9"));
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.examen WHERE id=2')->fetchColumn());
    }

    public function test_un_cambio_de_tipo_entre_lectura_y_asignacion_no_deja_un_examen_inconsistente(): void
    {
        $id = $this->crearBorradorIa();
        $this->admin->exec("INSERT INTO public.pregunta(id,docente_id,tipo,enunciado,respuesta_modelo,opciones) VALUES(99,'".self::OTHER."','opcion_multiple','Pregunta de otro autor','Dos','[\"Uno\",\"Dos\"]')");
        $cambiada = false;
        DB::listen(function ($consulta) use (&$cambiada): void {
            if (! $cambiada && str_starts_with($consulta->sql, 'select') && str_contains($consulta->sql, 'from "pregunta"') && in_array(99, $consulta->bindings)) {
                $cambiada = true;
                $this->admin->exec("UPDATE public.pregunta SET tipo='abierta' WHERE id=99");
            }
        });
        $this->postJson('/api/v1/teacher/exams/'.$id.'/questions', ['pregunta_id' => 99, 'tiempo_segundos' => 60, 'ponderacion' => 100])
            ->assertUnprocessable()->assertJsonValidationErrors('pregunta_id');
        $this->assertTrue($cambiada);
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.apartado WHERE examen_id='.$id)->fetchColumn());
    }

    public function test_ia_crea_examen_de_tres_tipos_en_el_banco_y_suma_cien_sin_publicar_ni_repetir_llamadas(): void
    {
        $id = $this->crearBorradorIa(['opcion_multiple' => 1, 'relacion_columnas' => 1, 'abierta' => 1, 'programacion' => 0]);
        $this->getJson('/api/v1/teacher/exams/'.$id.'/generation')->assertOk()->assertJsonPath('data.total', 3)->assertJsonPath('data.creadas', 0);
        $this->postJson('/api/v1/teacher/exams/'.$id.'/publish', ['composicion_automatica' => true])->assertConflict();
        $this->provider(output: $this->questionsOutput());
        $this->postJson('/api/v1/teacher/exams/'.$id.'/generation/next')->assertOk()->assertJsonPath('data.creadas', 1);
        $this->provider(output: ['preguntas' => [['enunciado' => 'Relaciona los conceptos de historia.', 'opciones' => [], 'respuesta_modelo' => '',
            'pares' => [['izquierda' => 'Inicio', 'derecha' => '1939'], ['izquierda' => 'Fin', 'derecha' => '1945']]]]]);
        $this->postJson('/api/v1/teacher/exams/'.$id.'/generation/next')->assertOk()->assertJsonPath('data.creadas', 2);
        $this->provider(output: ['preguntas' => [['enunciado' => 'Explica las causas del conflicto.', 'opciones' => [], 'pares' => [], 'respuesta_modelo' => 'Causas económicas y políticas.']]]);
        $this->postJson('/api/v1/teacher/exams/'.$id.'/generation/next')->assertOk()->assertJsonPath('data.estado', 'completo');
        $this->postJson('/api/v1/teacher/exams/'.$id.'/generation/next')->assertOk()->assertJsonPath('data.creadas', 3);
        $this->assertGroqCalls(1);
        $this->assertSame(4, (int) $this->admin->query('SELECT count(*) FROM public.pregunta')->fetchColumn());
        $this->assertEquals(100, $this->admin->query('SELECT sum(ep.ponderacion) FROM public.examen_pregunta ep JOIN public.apartado a ON a.id=ep.apartado_id WHERE a.examen_id='.$id)->fetchColumn());
        $this->assertFalse($this->admin->query('SELECT publicado FROM public.examen WHERE id='.$id)->fetchColumn());
        $this->postJson('/api/v1/teacher/exams/'.$id.'/publish', ['composicion_automatica' => true])->assertOk();
        $this->provider(self::OTHER);
        $this->getJson('/api/v1/teacher/exams/'.$id.'/generation')->assertNotFound();
        $this->getJson('/api/v1/teacher/questions')->assertOk()->assertJsonCount(4, 'data')->assertJsonPath('data.0.opciones', null);
    }

    public function test_generacion_de_veintiuna_preguntas_se_reanuda_y_no_pierde_el_bloque_anterior_si_groq_falla(): void
    {
        $id = $this->crearBorradorIa(['opcion_multiple' => 21, 'relacion_columnas' => 0, 'abierta' => 0, 'programacion' => 0]);
        $output = ['preguntas' => array_map(fn ($i): array => ['enunciado' => '¿Cuál es el resultado del ejercicio número '.$i.'?', 'respuesta_modelo' => 'Dos', 'opciones' => ['Uno', 'Dos'], 'pares' => []], range(1, 20))];
        $this->provider(output: $output);
        $this->postJson('/api/v1/teacher/exams/'.$id.'/generation/next')->assertOk()->assertJsonPath('data.creadas', 20);
        Http::swap(new Factory);
        Http::fake(['auth.example.test/*' => Http::response(['id' => self::TEACHER]), 'api.groq.com/*' => Http::response([], 429)]);
        $this->postJson('/api/v1/teacher/exams/'.$id.'/generation/next')->assertStatus(429);
        $this->getJson('/api/v1/teacher/exams/'.$id.'/generation')->assertOk()->assertJsonPath('data.creadas', 20)->assertJsonPath('data.estado', 'fallido');
        $this->provider(output: $this->questionsOutput());
        $this->postJson('/api/v1/teacher/exams/'.$id.'/generation/next')->assertOk()->assertJsonPath('data.creadas', 21)->assertJsonPath('data.estado', 'completo');
        $this->assertEquals(100, $this->admin->query('SELECT sum(ep.ponderacion) FROM public.examen_pregunta ep JOIN public.apartado a ON a.id=ep.apartado_id WHERE a.examen_id='.$id)->fetchColumn());
    }

    public function test_una_clave_ausente_o_en_blanco_rechaza_el_alta_sin_dejar_un_borrador(): void
    {
        $this->crearBorradorIa();
        $datos = array_replace($this->datosExamenIa(), ['nombre' => 'QA sin clave']);

        foreach ([null, '', " \t "] as $claveVacia) {
            config(['ai.key' => $claveVacia]);
            $this->postJson('/api/v1/teacher/exams', $datos)->assertServiceUnavailable();
        }

        $this->assertSame(0, (int) $this->admin->query("SELECT count(*) FROM public.examen WHERE nombre = 'QA sin clave'")->fetchColumn());
        $this->assertGroqCalls(0);
    }

    public function test_genera_solo_con_grupo_propio_y_plan_con_cupo_antes_de_consumir_ia(): void
    {
        $datos = $this->datosExamenIa();
        $this->postJson('/api/v1/teacher/exams', array_replace($datos, ['grupo_id' => 999]))->assertNotFound();
        $datos['composicion']['opcion_multiple'] = 100;
        $this->postJson('/api/v1/teacher/exams', $datos)->assertStatus(402);
        $datos['composicion']['opcion_multiple'] = 201;
        $this->postJson('/api/v1/teacher/exams', $datos)->assertUnprocessable();
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.examen')->fetchColumn());
        $this->assertGroqCalls(0);
    }

    public function test_cancelar_evita_insertar_un_bloque_en_curso_y_permite_completar_manual(): void
    {
        $id = $this->crearBorradorIa();
        $this->provider(output: $this->questionsOutput(), during: function () use ($id): void {
            $this->admin->exec("UPDATE public.generacion_examen_ia SET reserva=NULL,estado='cancelado' WHERE examen_id=".$id);
        });
        $this->postJson('/api/v1/teacher/exams/'.$id.'/generation/next')->assertConflict();
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.pregunta')->fetchColumn());
        $this->postJson('/api/v1/teacher/exams/'.$id.'/generation/next')->assertConflict();
        $this->postJson('/api/v1/teacher/exams/'.$id.'/generation/cancel')->assertOk();
        $this->postJson('/api/v1/teacher/exams/'.$id.'/questions', ['pregunta_id' => 1, 'tiempo_segundos' => 60, 'ponderacion' => 100])->assertCreated();
        $this->postJson('/api/v1/teacher/exams/'.$id.'/publish', ['composicion_automatica' => true])->assertOk();
    }

    public function test_preguntas_duplicadas_de_ia_no_se_guardan_y_el_borrador_sigue_disponible(): void
    {
        $id = $this->crearBorradorIa(['opcion_multiple' => 2, 'relacion_columnas' => 0, 'abierta' => 0, 'programacion' => 0]);
        $question = $this->questionsOutput()['preguntas'][0];
        $this->provider(output: ['preguntas' => [$question, $question]]);
        $this->postJson('/api/v1/teacher/exams/'.$id.'/generation/next')->assertStatus(502);
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.pregunta')->fetchColumn());
    }

    public function test_ponderacion_ia_conserva_el_lote_tras_un_422_y_reparte_exactamente_cien_en_el_reintento(): void
    {
        $id = $this->crearBorradorIa(['opcion_multiple' => 1, 'relacion_columnas' => 0, 'abierta' => 2, 'programacion' => 0]);
        $ruta = "/api/v1/teacher/exams/$id/generation/next";
        $pesos = "SELECT ep.ponderacion FROM examen_pregunta ep JOIN apartado a ON a.id=ep.apartado_id WHERE a.examen_id=$id ORDER BY ep.id";
        $this->provider(output: $this->questionsOutput());
        $this->postJson($ruta)->assertOk()->assertJsonPath('data.creadas', 1);

        $abierta = ['enunciado' => 'Explica qué es una variable.', 'respuesta_modelo' => 'Es un valor que puede cambiar.', 'opciones' => [], 'pares' => []];
        $this->provider(output: ['preguntas' => [$abierta, array_replace($abierta, ['enunciado' => 'Explica qué es una constante.'])]]);
        // Fallar tras la primera asignación nueva, cuando ya se redujo el peso anterior y se creó el apartado.
        $fallar = true;
        DB::listen(function ($consulta) use (&$fallar): void {
            if ($fallar && str_starts_with($consulta->sql, 'insert into "examen_pregunta"')) {
                $fallar = false;
                throw ValidationException::withMessages(['ponderacion' => 'Rechazo del lote de prueba.']);
            }
        });
        $this->postJson($ruta)->assertUnprocessable()->assertJsonValidationErrors('ponderacion');
        $this->assertSame(1, (int) $this->admin->query("SELECT count(*) FROM apartado WHERE examen_id=$id")->fetchColumn());
        $this->assertSame(['100.00'], $this->admin->query($pesos)->fetchAll(PDO::FETCH_COLUMN));
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM pregunta')->fetchColumn());
        $this->getJson("/api/v1/teacher/exams/$id/generation")->assertOk()->assertJsonPath('data.creadas', 1);

        // La misma conexión ve incluso los totales intermedios que luego confirmará la transacción.
        $totales = [];
        DB::listen(function ($consulta) use ($id, &$totales): void {
            if (str_starts_with($consulta->sql, 'update "examen_pregunta"') || str_starts_with($consulta->sql, 'insert into "examen_pregunta"')) {
                $totales[] = DB::table('examen_pregunta as ep')->join('apartado as a', 'a.id', '=', 'ep.apartado_id')
                    ->where('a.examen_id', $id)->sum('ep.ponderacion');
            }
        });
        $this->postJson($ruta)->assertOk()->assertJsonPath('data.estado', 'completo');
        $this->postJson($ruta)->assertOk()->assertJsonPath('data.creadas', 3);
        $this->assertSame(['33.34', '66.67', '100.00'], $totales);
        $this->assertSame(['33.34', '33.33', '33.33'], $this->admin->query($pesos)->fetchAll(PDO::FETCH_COLUMN));
        $this->assertGroqCalls(1);
    }

    public function test_un_cambio_de_ponderacion_durante_la_ia_conserva_la_edicion_y_permite_reintentar(): void
    {
        $id = $this->crearBorradorIa(['opcion_multiple' => 1, 'relacion_columnas' => 0, 'abierta' => 1, 'programacion' => 0]);
        $ruta = "/api/v1/teacher/exams/$id/generation/next";
        $this->provider(output: $this->questionsOutput());
        $this->postJson($ruta)->assertOk();
        $asignacion = (int) $this->admin->query("SELECT ep.id FROM examen_pregunta ep JOIN apartado a ON a.id=ep.apartado_id WHERE a.examen_id=$id")->fetchColumn();
        $this->provider(output: ['preguntas' => [['enunciado' => 'Explica la diferencia entre suma y producto.', 'respuesta_modelo' => 'Son operaciones distintas.', 'opciones' => [], 'pares' => []]]],
            during: fn () => $this->admin->exec("UPDATE examen_pregunta SET ponderacion=80.25 WHERE id=$asignacion"));
        $this->postJson($ruta)->assertConflict();
        $this->assertSame('80.25', $this->admin->query("SELECT ponderacion FROM examen_pregunta WHERE id=$asignacion")->fetchColumn());
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM pregunta')->fetchColumn());
        $this->postJson($ruta)->assertOk()->assertJsonPath('data.estado', 'completo');
        $this->assertSame('50.00', $this->admin->query("SELECT ponderacion FROM examen_pregunta WHERE id=$asignacion")->fetchColumn());
        $this->assertGroqCalls(1);
    }

    private function datosExamenIa(): array
    {
        return ['grupo_id' => 1, 'nombre' => 'IA borrador', 'fecha_apertura' => now()->addHour()->toIso8601String(), 'fecha_cierre' => now()->addDay()->toIso8601String(),
            'orden' => 'fijo', 'escala' => '0-10', 'plataforma_permitida' => 'ambas', 'resultado_visible' => 'oculto', 'modo' => 'ia',
            'tema' => 'Historia universal', 'nivel' => 'basico', 'tiempo_segundos' => 90, 'instrucciones' => 'Nivel secundaria.',
            'composicion' => ['opcion_multiple' => 1, 'relacion_columnas' => 0, 'abierta' => 0, 'programacion' => 0]];
    }

    private function crearBorradorIa(?array $composicion = null): int
    {
        foreach (['examen', 'pregunta', 'apartado', 'examen_pregunta'] as $table) {
            $this->admin->exec("SELECT setval(pg_get_serial_sequence('public.$table','id'), (SELECT coalesce(max(id),1) FROM public.$table))");
        }
        $datos = $this->datosExamenIa();
        if ($composicion !== null) {
            $datos['composicion'] = $composicion;
        }

        return (int) $this->postJson('/api/v1/teacher/exams', $datos)->assertCreated()->assertJsonPath('data.generacion_ia', true)->json('data.id');
    }

    private function provider(string $teacher = self::TEACHER, ?array $output = null, ?callable $during = null): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['auth.example.test/*' => Http::response(['id' => $teacher]), 'api.groq.com/*' => function (Request $request) use ($output, $during) {
            $this->assertSame(0, DB::transactionLevel(), 'La espera de Groq no debe mantener transacciones abiertas.');
            $this->assertEmpty(DB::selectOne("SELECT current_setting('app.docente_id',true) AS id")->id);
            $body = $request->data();
            $this->assertSame('json_schema', $body['response_format']['type']);
            $this->assertTrue($body['response_format']['json_schema']['strict']);
            $this->assertSame(['Bearer fake-private-key'], $request->header('Authorization'));
            $content = $body['messages'][1]['content'];
            foreach (['Alumno privado', 'Docente privado', 'FOLIO-PRIVADO', self::TEACHER, 'alumno_id'] as $private) {
                $this->assertStringNotContainsString($private, $content);
            }
            if ($during) {
                $during();
            }

            return Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode($output ?? $this->proposal())]]], 'usage' => ['total_tokens' => 250]]);
        }]);
    }

    private function assertGroqCalls(int $count): void
    {
        $this->assertCount($count, Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'api.groq.com/')));
    }

    private function proposal(): array
    {
        return ['puntaje' => 85, 'justificacion' => 'Identifica un valor modificable.', 'requiere_revision' => false, 'observaciones' => []];
    }

    private function questionsOutput(): array
    {
        return ['preguntas' => [['enunciado' => '¿Cuánto es uno más uno?', 'respuesta_modelo' => 'Dos', 'opciones' => ['Uno', 'Dos'], 'pares' => []]]];
    }

    private function generation(): array
    {
        return ['operacion_id' => self::OPERATION, 'tema' => 'Aritmética', 'tipo' => 'opcion_multiple', 'nivel' => 'basico', 'cantidad' => 1];
    }

    private function expectState(string $state, callable $operation): void
    {
        try {
            $operation();
            $this->fail('Se esperaba SQLSTATE '.$state);
        } catch (PDOException $exception) {
            $this->assertSame($state, $exception->getCode());
        }
    }
}
