<?php

/**
 * Archivo: StudentAttemptDatabaseTest.php
 * Módulo: tests/Feature
 * Descripción: Gestiona y verifica el módulo StudentAttemptDatabaseTest.
 * Autor: Axel Rebollo Zeferino
 * Creado: 22/11/2026
 * Modificado: 22/11/2026 · Equipo BigBitByte · Integración de requisitos pendientes
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\VerifySupabaseToken;
use App\Models\Docente;
use App\Services\CredencialAlumnoService;
use App\Services\DatabaseUserContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentAttemptDatabaseTest extends TestCase
{
    private const TEACHER = '11111111-1111-4111-8111-111111111111';

    private PDO $admin;

    private static bool $prepared = false;

    protected function setUp(): void
    {
        parent::setUp();
        $port = getenv('ATTEMPT_TEST_PG_PORT');
        if (! $port) {
            $this->markTestSkipped('Requiere PostgreSQL desechable y ATTEMPT_TEST_PG_PORT.');
        }
        $root = new PDO('pgsql:host=127.0.0.1;port='.(int) $port.';dbname=postgres', 'postgres');
        if (! self::$prepared) {
            $root->exec('DROP DATABASE IF EXISTS bbb_attempt_testing');
            $root->exec("CREATE DATABASE bbb_attempt_testing ENCODING 'UTF8' TEMPLATE template0");
        }
        $this->admin = new PDO('pgsql:host=127.0.0.1;port='.(int) $port.';dbname=bbb_attempt_testing', 'postgres');
        if (! self::$prepared) {
            $this->admin->exec("CREATE SCHEMA auth; CREATE TABLE auth.users(id uuid PRIMARY KEY); DO $$ BEGIN IF NOT EXISTS(SELECT 1 FROM pg_roles WHERE rolname='anon') THEN CREATE ROLE anon; END IF; IF NOT EXISTS(SELECT 1 FROM pg_roles WHERE rolname='authenticated') THEN CREATE ROLE authenticated; END IF; END $$");
            $this->admin->exec(str_replace('CREATE EXTENSION IF NOT EXISTS pgcrypto;', '', file_get_contents(base_path('supabase/migrations/20261025191750_estructura_base_datos.sql'))));
            foreach (['20261025194447_seguridad_roles.sql', '20261026211000_fn_registrar_respuesta.sql',
                '20261026213000_restringir_acceso_directo.sql', '20261026214000_rls_docente_grupo_pregunta.sql',
                '20261026214500_rls_fase2_tablas_restantes.sql', '20261030010000_flujo_examen_evaluacion.sql',
                '20261107053500_validar_folio_grupo.sql', '20261109130000_alumno_inscripcion_grupo_adicional.sql',
                '20261109100000_examenes_publicados_portal_alumno.sql', '20261109120000_revision_y_resultados_portal_alumno.sql',
                '20261109140000_historial_entregas_portal_alumno.sql', '20261109150000_credencial_alumno_pin.sql', '20261120200000_inicio_intento_movil_pin.sql', '20261120130000_asistencia_ia_groq.sql', '20261123010000_control_tiempo_intentos.sql', '20261123020000_recuperacion_pin_controlada.sql', '20261123030000_calificacion_en_segundo_plano.sql', '20261123040000_administracion_controlada.sql', '20261123050000_revocacion_sesiones_docente.sql', '20261124010000_calificacion_relacion_columnas.sql', '20261124020000_gestion_grupos_alumnos.sql', '20261123060000_evidencia_incidencias.sql', '20261130020000_detalle_resultados_alumno.sql', '20261201010000_portal_multigrupo_recuperacion_docente.sql', '20261201020000_ingreso_alumno_solo_pin.sql', '20261201030000_restablecer_pin_docente_nombre.sql', '20261204010000_examen_movil_sin_folio.sql', '20261206210000_revision_notas_publicadas.sql', '20261206230000_vigencia_cursos.sql',
                '20261206230100_actividades_cursos_finalizados.sql', '20261207030000_examen_de_entrega_movil.sql',
                '20261208010000_preguntas_compartidas_intento.sql'] as $file) {
                $sql = file_get_contents(base_path('supabase/migrations/'.$file));
                if ($file === '20261025194447_seguridad_roles.sql' && $this->admin->query("SELECT 1 FROM pg_roles WHERE rolname='laravel_app'")->fetchColumn()) {
                    $sql = str_replace('CREATE ROLE laravel_app', 'ALTER ROLE laravel_app', $sql);
                }
                $this->admin->exec($sql);
            }
            self::$prepared = true;
        }
        config(['database.default' => 'attempt_testing', 'database.connections.attempt_testing' => [
            'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => (int) $port,
            'database' => 'bbb_attempt_testing', 'username' => 'postgres', 'password' => '',
            'charset' => 'utf8', 'prefix' => '', 'sslmode' => 'disable',
        ], 'services.student_pin.pepper' => 'test-only-pepper']);
        DB::purge('attempt_testing');
        DB::statement('SET ROLE laravel_app');
    }

    protected function tearDown(): void
    {
        if (isset($this->admin)) {
            DB::disconnect('attempt_testing');
        }
        parent::tearDown();
    }

    public function test_logout_revokes_the_access_token_and_its_refresh_session_without_affecting_a_new_login(): void
    {
        $this->fixture();
        config(['services.supabase.url' => 'https://auth.example.test', 'services.supabase.key' => 'test-key', 'services.supabase.mfa_phone_enabled' => false]);
        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstance(Factory::class);
        Http::fake(['auth.example.test/auth/v1/user' => Http::response(['id' => self::TEACHER]), 'auth.example.test/auth/v1/logout*' => Http::response([], 204)]);
        $session = '22222222-2222-4222-8222-222222222222';
        $token = fn (string $id, int $offset = 0) => 'eyJhbGciOiJIUzI1NiJ9.'.rtrim(strtr(base64_encode(json_encode(['exp' => time() + 3600 + $offset, 'session_id' => $id, 'aal' => 'aal1'])), '+/', '-_'), '=').'.verified-by-provider';
        $first = $token($session);
        $this->withToken($first)->getJson('/api/v1/teacher/groups')->assertOk();
        $this->withToken($first)->postJson('/api/v1/auth/logout')->assertOk()->assertJsonPath('data.token_revocado', true)->assertJsonPath('data.sesion_proveedor_revocada', true);
        $this->withToken($first)->getJson('/api/v1/teacher/groups')->assertUnauthorized()->assertJsonPath('code', 'TOKEN_REVOKED');
        $this->withToken($token($session, 10))->getJson('/api/v1/teacher/groups')->assertUnauthorized();
        $this->withToken($token('33333333-3333-4333-8333-333333333333'))->getJson('/api/v1/teacher/groups')->assertOk();
        $this->withToken($first)->postJson('/api/v1/auth/logout')->assertOk();
        $row = $this->admin->query('SELECT token_hash,session_id FROM public.sesion_docente_revocada ORDER BY revocada_en DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(hash('sha256', $first), $row['token_hash']);
        $this->assertSame($session, $row['session_id']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/logout?scope=local') && $request->hasHeader('Authorization', 'Bearer '.$first));
    }

    public function test_logout_remains_locally_revoked_when_the_auth_provider_cannot_revoke_refresh(): void
    {
        $this->fixture();
        config(['services.supabase.url' => 'https://auth.example.test', 'services.supabase.key' => 'test-key']);
        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstance(Factory::class);
        Http::fake(['auth.example.test/auth/v1/user' => Http::response(['id' => self::TEACHER]), 'auth.example.test/auth/v1/logout*' => Http::response([], 503)]);
        $this->withToken('verified-logout-fallback')->postJson('/api/v1/auth/logout')->assertOk()->assertJsonPath('data.token_revocado', true)->assertJsonPath('data.sesion_proveedor_revocada', false);
        $this->withToken('verified-logout-fallback')->getJson('/api/v1/teacher/groups')->assertUnauthorized();
        $this->withToken('')->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_proctoring_evidence_is_validated_and_only_visible_to_the_owner(): void
    {
        $this->fixture();
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->json('data.token_sesion');
        $evidence = ['tecnologia' => 'MediaPipe BlazeFace 0.10.32', 'rostros' => 0, 'duracion_segundos' => 6, 'confianza' => 0];
        $this->postJson('/api/v2/student/attempts/incidents', ['token_sesion' => $token, 'tipo_alerta' => 'rostro_no_detectado', 'nivel_severidad' => 'media', 'evidencia_detalle' => $evidence])->assertCreated();
        $this->assertEquals($evidence, json_decode($this->admin->query('SELECT evidencia_detalle FROM public.incidencia_proctoring')->fetchColumn(), true));
        $this->postJson('/api/v2/student/attempts/incidents', ['token_sesion' => $token, 'tipo_alerta' => 'rostro_no_detectado', 'nivel_severidad' => 'media', 'evidencia_detalle' => ['fotografia' => 'no permitida']])->assertUnprocessable();
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.incidencia_proctoring')->fetchColumn());
        config(['services.supabase.url' => 'https://auth.example.test', 'services.supabase.key' => 'test-key']);
        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstance(Factory::class);
        Http::fake(['auth.example.test/*' => Http::response(['id' => self::TEACHER])]);
        $this->withToken('evidence-owner')->getJson('/api/v1/teacher/attempts/1/incidents')->assertOk()->assertJsonPath('data.0.evidencia_detalle.rostros', 0);
        $other = '22222222-2222-4222-8222-222222222222';
        $this->admin->exec("INSERT INTO auth.users VALUES('$other'); INSERT INTO public.docente(id,nombre,correo) VALUES('$other','Otro','otro@example.test')");
        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstance(Factory::class);
        Http::fake(['auth.example.test/*' => Http::response(['id' => $other])]);
        $this->withToken('evidence-outsider')->getJson('/api/v1/teacher/attempts/1/incidents')->assertNotFound();

    }

    public function test_mobile_and_web_restore_all_memberships_with_the_same_pin_and_scope_activities(): void
    {
        $this->fixture();
        // Reproduce el entorno que no tiene la migración opcional de detalles.
        $this->assertNull($this->admin->query("SELECT to_regprocedure('public.fn_examenes_portal_alumno_detalles(bigint,bigint)')")->fetchColumn());
        $this->admin->exec('INSERT INTO public.alumno_grupo(alumno_id,grupo_id) VALUES(14,2)');
        $dashboard = $this->postJson('/api/v1/student/dashboard', ['codigo_acceso' => 'abcd27'])->assertOk();
        $dashboard->assertJsonCount(2, 'data.grupos')->assertJsonCount(2, 'data.examenes');
        $this->assertEqualsCanonicalizing([1, 2], array_column($dashboard->json('data.examenes'), 'grupo_id'));
        $otherFolio = $this->credentials();
        $otherFolio['folio_codigo'] = 'OTRO123';
        $this->postJson('/api/v1/student/dashboard', $otherFolio)->assertOk()->assertJsonPath('data.alumno.id', 14)
            ->assertJsonCount(2, 'data.grupos')->assertJsonCount(2, 'data.examenes');
        $this->assertCount(2, DB::select('SELECT * FROM public.fn_grupos_portal_alumno(?)', [14]));
        $this->assertCount(1, DB::select('SELECT * FROM public.fn_grupos_portal_alumno(?)', [15]));
        $this->assertCount(2, DB::select('SELECT * FROM public.fn_actividades_portal_alumno(?)', [14]));
        $this->assertCount(1, DB::select('SELECT * FROM public.fn_actividades_portal_alumno(?,?)', [14, 2]));
        $this->assertCount(0, DB::select('SELECT * FROM public.fn_actividades_portal_alumno(?,?)', [15, 2]));
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.alumno')->fetchColumn());
        $this->postJson('/api/v1/student/dashboard', ['folio_codigo' => 'FOLIO123', 'codigo_acceso' => 'ZZZZ00'])->assertUnauthorized();
        $this->assertFalse((bool) $this->admin->query("SELECT has_function_privilege('anon','public.fn_grupos_portal_alumno(bigint)','EXECUTE')")->fetchColumn());
    }

    public function test_teacher_recovery_is_scoped_to_enrollment_and_requires_an_independent_authorizer(): void
    {
        $this->fixture();
        $this->admin->exec('INSERT INTO public.alumno_grupo(alumno_id,grupo_id) VALUES(14,2)');
        $other = '22222222-2222-4222-8222-222222222222';
        $this->admin->exec("INSERT INTO auth.users VALUES('$other'); INSERT INTO public.docente(id,nombre,correo) VALUES('$other','Soporte','soporte@example.test'); INSERT INTO public.operador_soporte(usuario_id,funcion) VALUES('".self::TEACHER."','autorizador'),('$other','autorizador')");
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        $data = ['identidad_verificada' => true, 'motivo' => 'Pérdida del PIN; identidad comprobada'];
        $this->postJson('/api/v1/teacher/groups/1/students/14/pin-recovery', ['motivo' => $data['motivo']])->assertUnprocessable();
        $this->postJson('/api/v1/teacher/groups/2/students/15/pin-recovery', $data)->assertForbidden();
        $case = $this->postJson('/api/v1/teacher/groups/1/students/14/pin-recovery', $data)->assertCreated()
            ->assertJsonMissingPath('data.codigo_acceso')->json('data.caso_id');
        $this->postJson('/api/v1/teacher/groups/1/students/14/pin-recovery', $data)->assertConflict();
        $this->getJson('/api/v1/support/pin-recovery')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.puede_autorizar', false);
        $this->postJson('/api/v1/support/pin-recovery/'.$case.'/authorize')->assertConflict()->assertJsonMissingPath('data.codigo_acceso');
        $this->assertSame(1, (int) $this->admin->query('SELECT version FROM public.credencial_alumno WHERE alumno_id=14')->fetchColumn());
        $this->assertNull($this->admin->query('SELECT autorizado_en FROM public.recuperacion_pin')->fetchColumn());
        $this->actingAs((new Docente)->forceFill(['id' => $other]));
        $this->postJson('/api/v1/teacher/groups/1/students/15/pin-recovery', $data)->assertForbidden();
        $this->getJson('/api/v1/support/pin-recovery')->assertOk()->assertJsonPath('data.0.puede_autorizar', true);
        $pin = $this->postJson('/api/v1/support/pin-recovery/'.$case.'/authorize')->assertOk()->json('data.codigo_acceso');
        $this->getJson('/api/v1/support/pin-recovery')->assertOk()->assertJsonPath('data.0.puede_autorizar', false)->assertDontSee($pin);
        $this->postJson('/api/v1/student/dashboard', $this->credentials())->assertUnauthorized();
        $this->postJson('/api/v1/student/dashboard', ['folio_codigo' => 'OTRO123', 'codigo_acceso' => $pin])->assertOk()->assertJsonCount(2, 'data.grupos');
        $this->postJson('/api/v1/support/pin-recovery/'.$case.'/authorize')->assertConflict();
    }

    public function test_pin_only_login_restores_the_profile_and_groups_without_enrolling_or_creating_students(): void
    {
        $this->fixture();
        $this->admin->exec('INSERT INTO public.alumno_grupo(alumno_id,grupo_id) VALUES(14,2)');
        $this->postJson('/api/v1/student/login', ['codigo_acceso' => 'abcd27', 'alumno_id' => 15])
            ->assertOk()->assertJsonPath('data.alumno_id', 14)->assertJsonCount(2, 'data.grupos')
            ->assertJsonPath('data.requiere_grupo', false)->assertJsonMissingPath('data.codigo_hash');
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.alumno')->fetchColumn());
        $this->assertSame(3, (int) $this->admin->query('SELECT count(*) FROM public.alumno_grupo')->fetchColumn());
        $this->postJson('/api/v1/student/login', ['codigo_acceso' => 'ZZZZ00'])->assertUnauthorized();
        $this->admin->exec('DELETE FROM public.alumno_grupo WHERE alumno_id=14');
        $this->postJson('/api/v1/student/login', ['codigo_acceso' => 'ABCD27'])->assertOk()
            ->assertJsonCount(0, 'data.grupos')->assertJsonPath('data.grupo_id', null)->assertJsonPath('data.requiere_grupo', true);
        $this->admin->exec('UPDATE public.credencial_alumno SET revocado_en=now() WHERE alumno_id=14');
        $this->postJson('/api/v1/student/login', ['codigo_acceso' => 'ABCD27'])->assertUnauthorized();
        $this->assertFalse((bool) $this->admin->query("SELECT has_function_privilege('anon','public.fn_autenticar_alumno_pin(text)','EXECUTE')")->fetchColumn());
    }

    public function test_the_teacher_resets_a_pin_by_name_preserving_groups_answers_and_audit(): void
    {
        $this->fixture();
        $this->admin->exec('INSERT INTO public.alumno_grupo(alumno_id,grupo_id) VALUES(14,2)');
        $first = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data');
        $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $first['token_sesion'], 'examen_pregunta_id' => 1])->assertOk();
        $this->postJson('/api/v2/student/attempts/answers', ['token_sesion' => $first['token_sesion'], 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Conservada'])->assertOk();
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        $case = $this->postJson('/api/v1/teacher/groups/1/students/14/pin-recovery', ['motivo' => 'Solicitud anterior al nuevo procedimiento', 'identidad_verificada' => true])->assertCreated()->json('data.caso_id');
        $this->postJson('/api/v1/teacher/groups/1/students/14/pin-reset', ['nombre_confirmacion' => 'Otra persona'])->assertUnprocessable()->assertJsonValidationErrors('nombre_confirmacion');
        $this->assertSame(1, (int) $this->admin->query('SELECT version FROM public.credencial_alumno WHERE alumno_id=14')->fetchColumn());
        $pin = $this->postJson('/api/v1/teacher/groups/1/students/14/pin-reset', ['nombre_confirmacion' => '  ALUMNO  ', 'codigo_acceso' => 'PIN_ELEGIDO_POR_CLIENTE'])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.alumno_id', 14)->json('data.codigo_acceso');
        $this->assertMatchesRegularExpression('/^[A-Z]{4}[0-9]{2}$/', $pin);
        $this->assertNotSame('ABCD27', $pin);
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.operador_soporte')->fetchColumn());
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.evento_credencial_alumno WHERE caso_id IS NULL')->fetchColumn());
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.alumno_grupo WHERE alumno_id=14')->fetchColumn());
        $this->assertSame('Conservada', $this->admin->query('SELECT respuesta_texto FROM public.respuesta_alumno')->fetchColumn());
        $this->postJson('/api/v1/student/login', ['codigo_acceso' => 'ABCD27'])->assertUnauthorized();
        $this->postJson('/api/v1/student/login', ['codigo_acceso' => $pin])->assertOk()->assertJsonCount(2, 'data.grupos');
        $this->postJson('/api/v2/student/attempts/questions', ['token_sesion' => $first['token_sesion']])->assertForbidden();
        $this->withSession(['bbb.student' => ['alumno_id' => 14, 'credencial_version' => 1]])->postJson('/alumno/api/tiempo')->assertUnauthorized()->assertJsonPath('code', 'SESSION_REVOKED');
        // Una autorización de la solicitud antigua no debe revocar el PIN nuevo.
        $other = '22222222-2222-4222-8222-222222222222';
        $this->admin->exec("INSERT INTO auth.users VALUES('$other'); INSERT INTO public.operador_soporte(usuario_id,funcion) VALUES('$other','autorizador')");
        $this->actingAs((new Docente)->forceFill(['id' => $other]));
        $this->postJson('/api/v1/support/pin-recovery/'.$case.'/authorize')->assertConflict();
        $this->postJson('/api/v1/student/login', ['codigo_acceso' => $pin])->assertOk();
    }

    public function test_reset_rejects_other_teachers_and_unenrolled_students_without_modifying_the_credential(): void
    {
        $this->fixture();
        $other = '22222222-2222-4222-8222-222222222222';
        $this->admin->exec("INSERT INTO auth.users VALUES('$other'); INSERT INTO public.docente(id,nombre,correo) VALUES('$other','Otro docente','otro@example.test')");
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => $other]));
        $this->postJson('/api/v1/teacher/groups/1/students/14/pin-reset', ['nombre_confirmacion' => 'Alumno'])->assertForbidden()->assertJsonMissingPath('data.codigo_acceso');
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        $this->postJson('/api/v1/teacher/groups/2/students/15/pin-reset', ['nombre_confirmacion' => 'Otro'])->assertForbidden();
        $this->postJson('/api/v1/teacher/groups/1/students/14/pin-reset')->assertUnprocessable()->assertJsonValidationErrors('nombre_confirmacion');
        $this->assertSame(1, (int) $this->admin->query('SELECT version FROM public.credencial_alumno WHERE alumno_id=14')->fetchColumn());
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.evento_credencial_alumno')->fetchColumn());
        $this->assertFalse((bool) $this->admin->query("SELECT has_function_privilege('anon','public.fn_restablecer_pin_docente(bigint,bigint,text,text)','EXECUTE')")->fetchColumn());
    }

    public function test_group_evaluation_persists_weighted_grades_only_for_enrolled_students(): void
    {
        $this->fixture();
        config(['services.supabase.url' => 'https://auth.example.test', 'services.supabase.key' => 'test-key', 'services.supabase.mfa_phone_enabled' => false]);
        Http::fake(['auth.example.test/*' => Http::response(['id' => self::TEACHER])]);
        $this->withToken('evaluation-owner');
        $ruta = '/api/v1/teacher/groups/1/evaluations';
        $rubros = [['tipo' => 'Exámenes', 'porcentaje' => 60], ['tipo' => 'Proyecto', 'porcentaje' => 40]];

        $this->postJson($ruta, ['nombre' => 'Final', 'rubros' => [$rubros[0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('rubros');
        $evaluacion = $this->postJson($ruta, ['nombre' => 'Final', 'rubros' => $rubros])
            ->assertCreated()->json('data.id');
        $detalle = $ruta.'/'.$evaluacion;
        $resultado = $this->getJson($detalle)->assertOk()->assertJsonPath('data.alumnos.0.total', null);
        [$examenes, $proyecto] = array_column($resultado->json('data.rubros'), 'id');

        $this->patchJson($detalle.'/students/14/grades', ['notas' => [999 => 100]])->assertUnprocessable();
        $this->patchJson($detalle.'/students/99/grades', ['notas' => [$examenes => 80]])->assertNotFound();
        $this->patchJson($detalle.'/students/14/grades', ['notas' => [$examenes => 80]])->assertOk();
        $this->getJson($detalle)->assertOk()->assertJsonPath('data.alumnos.0.total', null);
        $this->patchJson($detalle.'/students/14/grades', ['notas' => [$proyecto => 90]])->assertOk();
        $this->getJson($detalle)->assertOk()->assertJsonPath('data.alumnos.0.total', 84);

        $otro = '22222222-2222-4222-8222-222222222222';
        $this->admin->exec("INSERT INTO auth.users VALUES('$otro'); INSERT INTO public.docente(id,nombre,correo) VALUES('$otro','Otro','otro@example.test')");
        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstance(Factory::class);
        Http::fake(['auth.example.test/*' => Http::response(['id' => $otro])]);
        $this->withToken('evaluation-outsider')->getJson($detalle)->assertNotFound();
        $this->patchJson($detalle.'/students/14/grades', ['notas' => [$proyecto => 100]])->assertNotFound();
    }

    private function fixture(): void
    {
        $this->admin->exec('TRUNCATE public.sesion_docente_revocada, auth.users, public.paquete, public.alumno, public.codigo_alumno_reservado RESTART IDENTITY CASCADE');
        $teacher = self::TEACHER;
        $this->admin->exec("INSERT INTO auth.users VALUES('$teacher');
INSERT INTO public.paquete(id,nombre,max_grupos,max_preguntas,max_alumnos,precio) VALUES(1,'Prueba',10,100,30,10);
INSERT INTO public.docente(id,nombre,correo,paquete_id,estado_pago) VALUES('$teacher','Docente','docente@example.test',1,'activo');
INSERT INTO public.pago(docente_id,paquete_id,monto,estado,fecha_fin_vigencia) VALUES('$teacher',1,10,'confirmado',now()+interval '1 day');
INSERT INTO public.grupo(id,docente_id,materia,folio_codigo) VALUES(1,'$teacher','Curso','FOLIO123'),(2,'$teacher','Otro','OTRO123');
INSERT INTO public.alumno(id,nombre) VALUES(14,'Alumno'),(15,'Otro');
INSERT INTO public.alumno_grupo(alumno_id,grupo_id) VALUES(14,1),(15,1);
INSERT INTO public.examen(id,grupo_id,nombre,fecha_apertura,fecha_cierre,orden,escala,plataforma_permitida,publicado) VALUES(1,1,'Examen',now()-interval '1 hour',now()+interval '1 day','fijo','0-10','ambas',true),(2,2,'Otro examen',now()-interval '1 hour',now()+interval '1 day','fijo','0-10','ambas',true);
INSERT INTO public.apartado(id,examen_id,tipo,cantidad_preguntas) VALUES(1,1,'abierta',1);
INSERT INTO public.pregunta(id,docente_id,tipo,enunciado,respuesta_modelo) VALUES(1,'$teacher','abierta','Define variable.','Un valor modificable.');
INSERT INTO public.examen_pregunta(id,apartado_id,pregunta_id,tiempo_segundos,ponderacion,respuesta_modelo_snapshot) VALUES(1,1,1,60,100,'Un valor modificable.');");
        $statement = $this->admin->prepare('INSERT INTO public.credencial_alumno(alumno_id,codigo_hash) VALUES(14,?)');
        $statement->execute([app(CredencialAlumnoService::class)->hashCodigo('ABCD27')]);
    }

    private function credentials(): array
    {
        return ['folio_codigo' => 'folio123', 'codigo_acceso' => 'abcd27'];
    }

    public function test_start_without_cookies_persists_the_pin_owner_and_token_can_answer_and_finish(): void
    {
        $this->fixture();
        $response = $this->postJson('/api/v1/student/exams/1/start', $this->credentials() + ['alumno_id' => 15, 'plataforma' => 'web'])
            ->assertCreated()->assertJsonPath('data.examen_id', 1)->assertJsonPath('data.reanudado', false)
            ->assertJsonMissingPath('data.pase')->assertJsonMissingPath('data.codigo_acceso');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertFalse($response->headers->has('Set-Cookie'));
        $token = $response->json('data.token_sesion');
        $this->assertSame(14, (int) $this->admin->query('SELECT alumno_id FROM public.intento_examen')->fetchColumn());
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.alumno')->fetchColumn());

        $this->postJson('/api/v2/student/attempts/questions', ['token_sesion' => $token])
            ->assertOk()->assertJsonPath('data.version_contrato', 2)->assertJsonMissingPath('data.preguntas.0.enunciado')
            ->assertJsonMissingPath('data.preguntas.0.respuesta_modelo')->assertDontSee('Un valor modificable.');
        $empty = $this->postJson('/api/v2/student/attempts/questions', ['token_sesion' => $token])->assertOk();
        $this->assertInstanceOf(\stdClass::class, json_decode($empty->getContent())->data->respuestas);
        $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $token, 'examen_pregunta_id' => 1])->assertOk();
        $this->postJson('/api/v2/student/attempts/answers', ['token_sesion' => $token, 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Un dato que cambia.'])
            ->assertOk();
        $this->assertSame('Un dato que cambia.', $this->admin->query('SELECT respuesta_texto FROM public.respuesta_alumno')->fetchColumn());
        $this->postJson('/api/v2/student/attempts/finish', ['token_sesion' => $token])
            ->assertOk()->assertJsonPath('data.estado', 'finalizado');
        $this->assertSame('finalizado', $this->admin->query('SELECT estado FROM public.intento_examen')->fetchColumn());
    }

    public function test_retry_returns_same_attempt_token_and_start_time_without_losing_answers(): void
    {
        $this->fixture();
        $first = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data');
        $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $first['token_sesion'], 'examen_pregunta_id' => 1])->assertOk();
        $this->postJson('/api/v2/student/attempts/answers', ['token_sesion' => $first['token_sesion'], 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Guardada.'])->assertOk();
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())
            ->assertOk()->assertJsonPath('data.reanudado', true)
            ->assertJsonPath('data.intento_id', $first['intento_id'])
            ->assertJsonPath('data.token_sesion', $first['token_sesion'])
            ->assertJsonPath('data.fecha_inicio', $first['fecha_inicio']);
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.intento_examen')->fetchColumn());
        $this->assertSame('Guardada.', $this->admin->query('SELECT respuesta_texto FROM public.respuesta_alumno')->fetchColumn());

        $this->postJson('/api/v2/student/attempts/questions', ['token_sesion' => $first['token_sesion']])
            ->assertOk()->assertJsonPath('data.nombre', 'Examen')
            ->assertJsonPath('data.respuestas.1', 'Guardada.')
            ->assertJsonPath('data.preguntas.0.examen_pregunta_id', 1)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonMissingPath('data.preguntas.0.respuesta_modelo_snapshot');
    }

    public function test_resume_only_returns_the_current_attempt_answers_and_preserves_text_and_question_order(): void
    {
        $this->fixture();
        $this->admin->exec("UPDATE public.examen SET orden='aleatorio' WHERE id=1;
INSERT INTO public.pregunta(id,docente_id,tipo,enunciado,respuesta_modelo,opciones) VALUES
(2,'".self::TEACHER."','opcion_multiple','Elige una opción.','A','{\"A\":\"Uno\",\"B\":\"Dos\"}'),
(3,'".self::TEACHER."','programacion','Escribe código.','Referencia reservada.',null);
INSERT INTO public.apartado(id,examen_id,tipo,cantidad_preguntas) VALUES(2,1,'opcion_multiple',1),(3,1,'programacion',1);
INSERT INTO public.examen_pregunta(id,apartado_id,pregunta_id,tiempo_segundos,ponderacion,respuesta_modelo_snapshot) VALUES(2,2,2,60,25,'A'),(3,3,3,60,25,'Referencia reservada.');");
        $first = $this->postJson('/api/v1/student/exams/1/start', ['codigo_acceso' => 'abcd27'])->assertCreated()->json('data');
        $before = $this->postJson('/api/v2/student/attempts/questions', ['token_sesion' => $first['token_sesion']])->assertOk()->json('data.preguntas');
        $code = "print(\"México\");\n// Código guardado sin cambios";
        foreach ([2 => 'B', 3 => $code] as $question => $answer) {
            $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $first['token_sesion'], 'examen_pregunta_id' => $question])->assertOk();
            $this->postJson('/api/v2/student/attempts/answers', ['token_sesion' => $first['token_sesion'], 'examen_pregunta_id' => $question, 'respuesta_texto' => $answer])->assertOk();
        }
        $other = $this->admin->query("INSERT INTO public.intento_examen(examen_id,alumno_id,numero_intento,estado) VALUES(1,15,1,'en_progreso') RETURNING id")->fetchColumn();
        $statement = $this->admin->prepare('INSERT INTO public.respuesta_alumno(intento_id,examen_pregunta_id,respuesta_texto) VALUES(?,1,?)');
        $statement->execute([$other, 'Respuesta privada de otro alumno.']);

        $this->postJson('/api/v1/student/exams/1/start', ['codigo_acceso' => 'abcd27'])->assertOk()
            ->assertJsonPath('data.reanudado', true)->assertJsonPath('data.token_sesion', $first['token_sesion']);
        $response = $this->postJson('/api/v2/student/attempts/questions', ['token_sesion' => $first['token_sesion']])
            ->assertOk()->assertJsonPath('data.respuestas.2', 'B')->assertJsonPath('data.respuestas.3', $code)
            ->assertJsonMissingPath('data.respuestas.1')
            ->assertDontSee('Respuesta privada de otro alumno.')->assertDontSee('Referencia reservada.');

        $this->assertSame($before, $response->json('data.preguntas'));
        $this->assertCount(2, $response->json('data.respuestas'));
    }

    #[DataProvider('unavailableQuestionSessions')]
    public function test_saved_answers_are_not_returned_when_the_session_is_no_longer_available(string $change): void
    {
        $this->fixture();
        $first = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data');
        $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $first['token_sesion'], 'examen_pregunta_id' => 1])->assertOk();
        $this->postJson('/api/v2/student/attempts/answers', ['token_sesion' => $first['token_sesion'], 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Respuesta reservada.'])->assertOk();
        $this->admin->exec($change);

        $this->postJson('/api/v2/student/attempts/questions', ['token_sesion' => $first['token_sesion']])
            ->assertStatus(str_contains($change, "estado='finalizado'") || str_contains($change, 'fecha_cierre=') ? 409 : 403)->assertDontSee('Respuesta reservada.');
    }

    public static function unavailableQuestionSessions(): array
    {
        return [
            'finished' => ["UPDATE public.intento_examen SET estado='finalizado'"],
            'annulled' => ["UPDATE public.intento_examen SET estado='anulado'"],
            'not enrolled' => ['DELETE FROM public.alumno_grupo WHERE alumno_id=14'],
            'inactive group' => ['UPDATE public.grupo SET activo=false'],
            'draft' => ['UPDATE public.examen SET publicado=false'],
            'out of schedule' => ["UPDATE public.examen SET fecha_cierre=now()-interval '1 minute'"],
            'unknown token' => ['UPDATE public.intento_examen SET token_sesion=gen_random_uuid()'],
        ];
    }

    #[DataProvider('closedStates')]
    public function test_closed_attempt_cannot_be_reopened_and_returns_409(string $state): void
    {
        $this->fixture();
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated();
        $this->admin->exec("UPDATE public.intento_examen SET estado='$state'");
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())
            ->assertConflict()->assertJsonPath('code', 'ATTEMPT_CLOSED')->assertJsonMissingPath('data.token_sesion');
        $this->assertSame($state, $this->admin->query('SELECT estado FROM public.intento_examen')->fetchColumn());
    }

    public static function closedStates(): array
    {
        return [['finalizado'], ['anulado']];
    }

    public function test_invalid_or_revoked_pin_cannot_start_or_recover_an_attempt_and_returns_401(): void
    {
        $this->fixture();
        $this->postJson('/api/v1/student/exams/1/start', array_replace($this->credentials(), ['codigo_acceso' => 'ZZZZ99']))
            ->assertUnauthorized()->assertJsonPath('code', 'INVALID_CREDENTIAL');
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated();
        $this->admin->exec('UPDATE public.credencial_alumno SET revocado_en=now()');
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())
            ->assertUnauthorized()->assertJsonMissingPath('data.token_sesion');
    }

    #[DataProvider('unavailableExams')]
    public function test_exam_restrictions_apply_to_start_and_resume_with_404(string $change): void
    {
        $this->fixture();
        $this->admin->exec($change);
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())
            ->assertNotFound()->assertJsonPath('code', 'EXAM_UNAVAILABLE');
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.intento_examen')->fetchColumn());
    }

    public static function unavailableExams(): array
    {
        return [
            'web only' => ["UPDATE public.examen SET plataforma_permitida='web'"],
            'draft' => ['UPDATE public.examen SET publicado=false'],
            'inactive group' => ['UPDATE public.grupo SET activo=false'],
            'no enrollment' => ['DELETE FROM public.alumno_grupo WHERE alumno_id=14'],
            'other group' => ['UPDATE public.examen SET grupo_id=2 WHERE id=1'],
            'not open' => ["UPDATE public.examen SET fecha_apertura=now()+interval '1 hour'"],
            'closed' => ["UPDATE public.examen SET fecha_cierre=now()-interval '1 minute'"],
            'expired plan' => ["UPDATE public.pago SET fecha_inicio_vigencia=now()-interval '2 days',fecha_fin_vigencia=now()-interval '1 day'"],
            'suspended teacher' => ["UPDATE public.docente SET estado_pago='pendiente'"],
        ];
    }

    public function test_mismatched_folio_unknown_exam_and_removed_membership_do_not_disclose_attempt_tokens(): void
    {
        $this->fixture();
        $this->postJson('/api/v1/student/exams/1/start', array_replace($this->credentials(), ['folio_codigo' => 'OTRO123']))->assertNotFound();
        $this->postJson('/api/v1/student/exams/2/start', ['codigo_acceso' => 'abcd27'])->assertNotFound()
            ->assertJsonMissingPath('data.token_sesion');
        $this->postJson('/api/v1/student/exams/999/start', $this->credentials())->assertNotFound();
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated();
        $this->admin->exec('DELETE FROM public.alumno_grupo WHERE alumno_id=14');
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())
            ->assertNotFound()->assertJsonMissingPath('data.token_sesion');
    }

    public function test_legacy_encrypted_pass_still_starts_an_attempt_without_a_cookie(): void
    {
        $this->fixture();
        $pass = Crypt::encryptString(json_encode(['kind' => 'bbb-exam-grant-v1', 'exam' => 1, 'student' => 14, 'exp' => time() + 1800]));
        $this->postJson('/api/v1/student/attempts/start', ['pase' => $pass, 'plataforma' => 'movil'])
            ->assertCreated()->assertJsonStructure(['data' => ['intento_id', 'token_sesion', 'fecha_inicio']]);
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertOk()->assertJsonPath('data.reanudado', true);
    }

    public function test_public_database_roles_cannot_execute_the_function_and_migration_is_repeatable(): void
    {
        $this->fixture();
        foreach (['anon', 'authenticated'] as $role) {
            $this->admin->exec('SET ROLE '.$role);
            try {
                $this->admin->query("SELECT * FROM public.fn_iniciar_intento_movil('FOLIO123',repeat('a',64),1)");
                $this->fail('El cliente no debe invocar la función directamente.');
            } catch (PDOException $exception) {
                $this->assertSame('42501', $exception->getCode());
            } finally {
                $this->admin->exec('RESET ROLE');
            }
        }
        $this->admin->exec(file_get_contents(base_path('supabase/migrations/20261120200000_inicio_intento_movil_pin.sql')));
        $this->admin->exec(file_get_contents(base_path('supabase/migrations/20261123020000_recuperacion_pin_controlada.sql')));
        $this->admin->exec(file_get_contents(base_path('supabase/migrations/20261204010000_examen_movil_sin_folio.sql')));
        $this->admin->exec(file_get_contents(base_path('supabase/migrations/20261206230000_vigencia_cursos.sql')));
        $this->admin->exec(file_get_contents(base_path('supabase/migrations/20261206230100_actividades_cursos_finalizados.sql')));
        $this->admin->exec(file_get_contents(base_path('supabase/migrations/20261207030000_examen_de_entrega_movil.sql')));
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated();
    }

    public function test_shared_question_can_be_opened_and_answered_only_in_the_assigned_exam(): void
    {
        $this->fixture();
        $author = '22222222-2222-4222-8222-222222222222';
        $this->admin->exec("INSERT INTO auth.users VALUES('$author');
            INSERT INTO public.docente(id,nombre,correo) VALUES('$author','Autor','autor@example.test');
            UPDATE public.pregunta SET docente_id='$author' WHERE id=1;
            INSERT INTO public.apartado(id,examen_id,tipo,cantidad_preguntas) VALUES(2,2,'abierta',1);
            INSERT INTO public.examen_pregunta(id,apartado_id,pregunta_id,tiempo_segundos,ponderacion)
            VALUES(2,2,1,60,100)");

        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $shared = ['token_sesion' => $token, 'examen_pregunta_id' => 1];
        $otherExam = ['token_sesion' => $token, 'examen_pregunta_id' => 2];

        $this->postJson('/api/v1/student/attempts/answers', $otherExam + ['respuesta_texto' => 'No pertenece.'])->assertForbidden();
        $this->postJson('/api/v1/student/attempts/answers', $shared + ['respuesta_texto' => 'Respuesta inicial.'])->assertOk();
        $this->postJson('/api/v2/student/attempts/open-question', $otherExam)->assertForbidden();
        $this->postJson('/api/v2/student/attempts/open-question', $shared)
            ->assertOk()->assertJsonPath('data.pregunta.enunciado', 'Define variable.')
            ->assertJsonPath('data.puede_responder', true)->assertJsonMissingPath('data.pregunta.respuesta_modelo');
        $this->postJson('/api/v2/student/attempts/answers', $shared + ['respuesta_texto' => 'Respuesta actualizada.'])->assertOk();
        $this->assertSame('Respuesta actualizada.', $this->admin->query('SELECT respuesta_texto FROM public.respuesta_alumno')->fetchColumn());
    }

    public function test_question_access_is_required_and_reopening_does_not_reset_its_deadline(): void
    {
        $this->fixture();
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $this->postJson('/api/v2/student/attempts/answers', ['token_sesion' => $token, 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Sin abrir'])
            ->assertConflict()->assertJsonPath('code', 'QUESTION_NOT_OPEN');
        $first = $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $token, 'examen_pregunta_id' => 1])
            ->assertOk()->assertJsonPath('data.puede_responder', true)->json('data');
        $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $token, 'examen_pregunta_id' => 1])
            ->assertOk()->assertJsonPath('data.primer_acceso', $first['primer_acceso'])
            ->assertJsonPath('data.pregunta_fecha_limite', $first['pregunta_fecha_limite']);
        $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $token, 'examen_pregunta_id' => 999])
            ->assertForbidden();
    }

    public function test_late_answer_is_rejected_and_previous_answer_survives_even_with_fake_client_time(): void
    {
        $this->fixture();
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $body = ['token_sesion' => $token, 'examen_pregunta_id' => 1];
        $this->postJson('/api/v2/student/attempts/open-question', $body)->assertOk();
        $this->postJson('/api/v2/student/attempts/answers', $body + ['respuesta_texto' => 'Confirmada'])->assertOk();
        $this->admin->exec("UPDATE public.tiempo_pregunta_intento SET primer_acceso=clock_timestamp()-interval '2 minutes',fecha_limite=clock_timestamp()-interval '1 second'");
        $this->postJson('/api/v2/student/attempts/answers', $body + ['respuesta_texto' => 'Tardía', 'fecha_cliente' => '2000-01-01'])
            ->assertConflict()->assertJsonPath('code', 'QUESTION_EXPIRED');
        $this->assertSame('Confirmada', $this->admin->query('SELECT respuesta_texto FROM public.respuesta_alumno')->fetchColumn());
    }

    public function test_global_expiry_is_persisted_without_browser_and_closure_is_idempotent(): void
    {
        $this->fixture();
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $this->admin->exec("UPDATE public.intento_examen SET fecha_inicio=clock_timestamp()-interval '2 minutes'");
        $this->artisan('examenes:cerrar-vencidos')->assertSuccessful();
        $first = $this->postJson('/api/v2/student/attempts/finish', ['token_sesion' => $token])->assertOk()->json('data.fecha_entrega');
        $this->postJson('/api/v2/student/attempts/finish', ['token_sesion' => $token])->assertOk()->assertJsonPath('data.fecha_entrega', $first);
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.cierre_intento')->fetchColumn());
        $this->assertSame('tiempo_agotado', $this->admin->query('SELECT motivo FROM public.cierre_intento')->fetchColumn());
        $this->artisan('examenes:cerrar-vencidos')->expectsOutput('Intentos finalizados: 0')->assertSuccessful();
    }

    public function test_reading_time_closes_at_exam_closure_and_returns_no_questions(): void
    {
        $this->fixture();
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $this->admin->exec("UPDATE public.examen SET fecha_cierre=clock_timestamp()-interval '1 second' WHERE id=1");
        $this->postJson('/api/v2/student/attempts/questions', ['token_sesion' => $token])
            ->assertConflict()->assertJsonPath('code', 'ATTEMPT_CLOSED')->assertJsonMissingPath('data.preguntas');
        $this->assertSame('finalizado', $this->admin->query('SELECT estado FROM public.intento_examen')->fetchColumn());
        $this->assertSame('cierre_examen', $this->admin->query('SELECT motivo FROM public.cierre_intento')->fetchColumn());
    }

    public function test_pin_recovery_requires_independent_operators_preserves_answers_and_revokes_old_secrets(): void
    {
        $this->fixture();
        $first = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data');
        $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $first['token_sesion'], 'examen_pregunta_id' => 1])->assertOk();
        $this->postJson('/api/v2/student/attempts/answers', ['token_sesion' => $first['token_sesion'], 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Se conserva'])->assertOk();
        $other = '22222222-2222-4222-8222-222222222222';
        $this->admin->exec("INSERT INTO auth.users VALUES('$other'); INSERT INTO public.docente(id,nombre,correo) VALUES('$other','Autorizador','soporte@example.test'); INSERT INTO public.operador_soporte(usuario_id,funcion) VALUES('".self::TEACHER."','verificador'),('$other','autorizador')");
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        $case = $this->postJson('/api/v1/support/pin-recovery', ['alumno_id' => 14, 'folio_caso' => 'SOP-0001',
            'referencia_identidad' => 'Expediente institucional validado', 'referencia_canal' => 'Contacto institucional validado',
            'motivo' => 'Pérdida del código personal', 'identidad_verificada' => true])->assertCreated()->json('data.caso_id');
        $this->postJson('/api/v1/support/pin-recovery/'.$case.'/authorize')->assertForbidden();
        $this->actingAs((new Docente)->forceFill(['id' => $other]));
        $pin = $this->postJson('/api/v1/support/pin-recovery/'.$case.'/authorize')->assertOk()
            ->assertJsonPath('data.alumno_id', 14)->assertHeader('Cache-Control', 'no-store, private')->json('data.codigo_acceso');
        $this->assertMatchesRegularExpression('/^[A-Z]{4}[0-9]{2}$/', $pin);
        $this->postJson('/api/v1/support/pin-recovery/'.$case.'/authorize')->assertConflict();
        $this->postJson('/api/v2/student/attempts/questions', ['token_sesion' => $first['token_sesion']])->assertForbidden();
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertUnauthorized();
        $this->postJson('/api/v1/student/exams/1/start', ['folio_codigo' => 'FOLIO123', 'codigo_acceso' => $pin])
            ->assertOk()->assertJsonPath('data.intento_id', $first['intento_id'])->assertJsonPath('data.reanudado', true);
        $this->assertSame('Se conserva', $this->admin->query('SELECT respuesta_texto FROM public.respuesta_alumno')->fetchColumn());
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.evento_credencial_alumno')->fetchColumn());
        $this->withSession(['bbb.student' => ['alumno_id' => 14, 'credencial_version' => 1]])
            ->postJson('/alumno/api/tiempo')->assertUnauthorized()->assertJsonPath('code', 'SESSION_REVOKED')->assertSessionMissing('bbb.student');
    }

    public function test_a_teacher_without_support_authorization_cannot_create_a_recovery_case(): void
    {
        $this->fixture();
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        $this->postJson('/api/v1/support/pin-recovery', ['alumno_id' => 14, 'folio_caso' => 'SOP-0002',
            'referencia_identidad' => 'Solo nombre', 'referencia_canal' => 'Sin verificar', 'motivo' => 'Solicitud inválida', 'identidad_verificada' => true])->assertForbidden();
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.recuperacion_pin')->fetchColumn());
    }

    public function test_submission_enqueues_once_and_worker_reservations_cannot_be_stolen_or_acknowledged_with_another_secret(): void
    {
        $this->fixture();
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $token, 'examen_pregunta_id' => 1])->assertOk();
        $this->postJson('/api/v2/student/attempts/answers', ['token_sesion' => $token, 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Variable'])->assertOk();
        $this->postJson('/api/v2/student/attempts/finish', ['token_sesion' => $token])->assertOk();
        $this->postJson('/api/v2/student/attempts/finish', ['token_sesion' => $token])->assertOk();
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.trabajo_calificacion')->fetchColumn());
        $first = DB::selectOne('SELECT * FROM public.fn_tomar_trabajo_calificacion(false)');
        $this->assertSame('objetivas', $first->tipo);
        $this->assertNull(DB::selectOne('SELECT * FROM public.fn_tomar_trabajo_calificacion(false)'));
        DB::selectOne("SELECT public.fn_resolver_trabajo_calificacion(?::bigint,'00000000-0000-4000-8000-000000000000',NULL)", [$first->trabajo_id]);
        $this->assertSame('procesando', $this->admin->query("SELECT estado FROM public.trabajo_calificacion WHERE tipo='objetivas'")->fetchColumn());
        DB::selectOne('SELECT public.fn_resolver_trabajo_calificacion(?::bigint,?::uuid,NULL)', [$first->trabajo_id, $first->reserva]);
        $this->assertSame('completo', $this->admin->query("SELECT estado FROM public.trabajo_calificacion WHERE tipo='objetivas'")->fetchColumn());
    }

    public function test_public_roles_cannot_access_new_secrets_or_worker_and_support_functions(): void
    {
        $this->fixture();
        foreach (['anon', 'authenticated'] as $role) {
            foreach (['SELECT public.fn_tomar_trabajo_calificacion(true)', "SELECT public.fn_autorizar_recuperacion_pin(1,repeat('a',64))", 'SELECT codigo_hash FROM public.codigo_alumno_reservado', 'SELECT referencia_identidad FROM public.recuperacion_pin'] as $query) {
                $this->admin->exec('SET ROLE '.$role);
                try {
                    $this->admin->query($query);
                    $this->fail('Acceso público indebido.');
                } catch (PDOException $exception) {
                    $this->assertSame('42501', $exception->getCode());
                } finally {
                    $this->admin->exec('RESET ROLE');
                }
            }
        }
    }

    #[DataProvider('examGradeScales')]
    public function test_background_worker_saves_an_estimate_without_promoting_it_to_a_final_grade(string $scale, float $expected): void
    {
        $this->fixture();
        $this->admin->prepare('UPDATE public.examen SET escala=? WHERE id=1')->execute([$scale]);
        config(['ai.enabled' => true, 'ai.automatic_grading' => true, 'ai.key' => 'test-only-key']);
        Http::preventStrayRequests();
        Http::fake(['api.groq.com/*' => function () {
            $this->assertSame(0, DB::transactionLevel());

            return Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode([
                'puntaje' => 85.51, 'justificacion' => 'Concepto correcto.', 'requiere_revision' => false, 'observaciones' => [],
            ])]]], 'usage' => ['total_tokens' => 250]]);
        }]);
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $token, 'examen_pregunta_id' => 1])->assertOk();
        $this->postJson('/api/v2/student/attempts/answers', ['token_sesion' => $token, 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Valor modificable'])->assertOk();
        $this->postJson('/api/v2/student/attempts/finish', ['token_sesion' => $token])->assertOk();
        $this->artisan('examenes:procesar-calificaciones')->assertSuccessful();
        $this->artisan('examenes:procesar-calificaciones')->assertSuccessful();
        Http::assertSentCount(1);
        $row = $this->admin->query('SELECT puntaje_ia,calificacion_final FROM public.respuesta_alumno')->fetch(PDO::FETCH_ASSOC);
        $this->assertEquals(85.51, $row['puntaje_ia']);
        $this->assertNull($row['calificacion_final']);
        config(['services.supabase.url' => 'https://auth.example.test', 'services.supabase.key' => 'test-key']);
        Http::fake(['auth.example.test/*' => Http::response(['id' => self::TEACHER])]);
        $this->withToken('docente-de-prueba')->getJson('/api/v1/teacher/attempts/1/answers')->assertOk()
            ->assertJsonPath('data.respuestas.0.estado_automatico', 'completo')
            ->assertJsonPath('data.respuestas.0.puntaje_ia', 85.51)->assertJsonPath('data.respuestas.0.calificacion_final', null);
        $this->postJson('/api/v2/student/attempts/result', ['token_sesion' => $token])->assertForbidden();
        $this->admin->exec("UPDATE public.examen SET resultado_visible='aproximado' WHERE id=1");
        $this->postJson('/api/v2/student/attempts/result', ['token_sesion' => $token])
            ->assertOk()->assertJsonPath('data.calificacion', $expected)->assertJsonPath('data.estado', 'aproximado')
            ->assertJsonPath('data.preguntas.0.puntaje', 85.51)
            ->assertJsonPath('data.preguntas.0.estado_calificacion', 'provisional')
            ->assertJsonPath('data.preguntas.0.respuesta_texto', 'Valor modificable');
        $this->postJson('/api/v1/student/dashboard', $this->credentials())->assertOk()
            ->assertJsonPath('data.entregas.0.estado', 'aproximado')->assertJsonPath('data.entregas.0.calificacion', $expected);
        $this->admin->exec("UPDATE public.examen SET resultado_visible='final' WHERE id=1");
        $this->postJson('/api/v2/student/attempts/result', ['token_sesion' => $token])->assertForbidden();
    }

    public function test_mobile_delivery_identifies_its_exam_separately_from_its_attempt(): void
    {
        $this->fixture();
        $this->admin->exec("INSERT INTO public.intento_examen (id, examen_id, alumno_id, estado, fecha_entrega)
            VALUES (70, 1, 14, 'finalizado', now())");

        $this->postJson('/api/v1/student/dashboard', $this->credentials())->assertOk()
            ->assertJsonPath('data.entregas.0.id', 70)
            ->assertJsonPath('data.entregas.0.examen_id', 1);
    }

    public function test_matching_submission_is_graded_proportionally_and_reprocessing_preserves_teacher_grades(): void
    {
        $this->fixture();
        $pairs = [['izquierda' => 'Variable', 'derecha' => 'Valor modificable'], ['izquierda' => 'Constante', 'derecha' => 'Valor fijo']];
        $statement = $this->admin->prepare("UPDATE public.pregunta SET tipo='relacion_columnas',opciones=?::jsonb,respuesta_modelo=? WHERE id=1");
        $model = "Variable = Valor modificable\nConstante = Valor fijo";
        $statement->execute([json_encode($pairs), $model]);
        $statement = $this->admin->prepare('UPDATE public.examen_pregunta SET respuesta_modelo_snapshot=? WHERE id=1');
        $statement->execute([$model]);
        $this->admin->exec("UPDATE public.apartado SET tipo='relacion_columnas' WHERE id=1");
        Http::preventStrayRequests();
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $token, 'examen_pregunta_id' => 1])->assertOk();
        $this->postJson('/api/v2/student/attempts/answers', ['token_sesion' => $token, 'examen_pregunta_id' => 1, 'respuesta_texto' => '["Valor fijo","Valor fijo"]'])->assertOk();
        $this->postJson('/api/v2/student/attempts/finish', ['token_sesion' => $token])->assertOk();
        $this->artisan('examenes:procesar-calificaciones')->assertSuccessful();
        $this->assertEquals(50, $this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno')->fetchColumn());
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.historial_calificacion')->fetchColumn());
        Http::assertNothingSent();
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        $context = app(DatabaseUserContext::class);
        $context->ejecutarComoDocente(fn () => DB::selectOne("SELECT public.fn_calificar_respuesta(1,80,'Revisión del docente')"));
        $context->ejecutarComoDocente(fn () => DB::selectOne('SELECT public.fn_preparar_calificacion_intento(1)'));
        $this->artisan('examenes:procesar-calificaciones')->assertSuccessful();
        $this->assertEquals(80, $this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno')->fetchColumn());
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.historial_calificacion')->fetchColumn());
    }

    public function test_matching_reference_is_frozen_and_unknown_answer_formats_are_not_given_a_fabricated_zero(): void
    {
        $this->fixture();
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        $this->admin->exec("INSERT INTO public.intento_examen(id,examen_id,alumno_id,estado,fecha_entrega) VALUES(1,1,14,'finalizado',now())");
        $pairs = [['izquierda' => 'Variable', 'derecha' => 'Referencia modificada'], ['izquierda' => 'Constante', 'derecha' => 'Otra modificación']];
        $model = "Variable = Valor modificable\nConstante = Valor fijo";
        $q = $this->admin->prepare("UPDATE public.pregunta SET tipo='relacion_columnas',opciones=?::jsonb WHERE id=1");
        $q->execute([json_encode($pairs)]);
        $q = $this->admin->prepare('UPDATE public.examen_pregunta SET respuesta_modelo_snapshot=? WHERE id=1');
        $q->execute([$model]);
        $this->admin->exec("INSERT INTO public.respuesta_alumno(id,intento_id,examen_pregunta_id,respuesta_texto) VALUES(1,1,1,'formato anterior desconocido')");
        $context = app(DatabaseUserContext::class);
        $this->assertSame(0, (int) $context->ejecutarComoDocente(fn () => DB::selectOne('SELECT public.fn_autocalificar_intento(1) AS n'))->n);
        $this->assertNull($this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno')->fetchColumn());
        $q = $this->admin->prepare('UPDATE public.respuesta_alumno SET respuesta_texto=? WHERE id=1');
        $q->execute(['{"Variable":"Valor modificable","Constante":"Valor fijo"}']);
        $this->assertSame(1, (int) $context->ejecutarComoDocente(fn () => DB::selectOne('SELECT public.fn_autocalificar_intento(1) AS n'))->n);
        $this->assertEquals(100, $this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno')->fetchColumn());
        $this->admin->exec("INSERT INTO auth.users VALUES('22222222-2222-4222-8222-222222222222'); INSERT INTO public.docente(id,nombre,correo) VALUES('22222222-2222-4222-8222-222222222222','Otro','otro@example.test')");
        $this->actingAs((new Docente)->forceFill(['id' => '22222222-2222-4222-8222-222222222222']));
        try {
            $context->ejecutarComoDocente(fn () => DB::selectOne('SELECT public.fn_preparar_calificacion_intento(1)'));
            $this->fail('No debe preparar intentos ajenos.');
        } catch (QueryException $exception) {
            $this->assertSame('P0001', $exception->errorInfo[0]);
        }
    }

    public function test_expiration_closes_enrollment_and_new_attempts_and_keeps_previous_work_and_capacity(): void
    {
        $this->fixture();
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        DB::selectOne("SELECT set_config('app.docente_id',?,false)", [self::TEACHER]);
        $this->admin->exec("SELECT setval(pg_get_serial_sequence('public.grupo','id'),2)");
        $this->admin->exec('UPDATE public.paquete SET max_grupos=2');
        $this->postJson('/api/v1/teacher/groups', ['materia' => 'Otro curso'])->assertStatus(402);
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())
            ->assertCreated()->json('data.token_sesion');

        $this->admin->exec("UPDATE public.grupo SET vence_en=statement_timestamp() WHERE id=1");
        $this->getJson('/api/v1/teacher/groups')->assertOk()
            ->assertJsonPath('data.0.activo', false)->assertJsonPath('data.1.activo', true);
        $this->assertFalse((bool) $this->admin->query("SELECT public.fn_validar_folio_grupo('FOLIO123')")->fetchColumn());
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.fn_actividades_portal_alumno(14,1)')->fetchColumn());
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.fn_actividades_portal_alumno(15,1)')->fetchColumn());
        $this->postJson('/api/v1/student/dashboard', $this->credentials())->assertOk()
            ->assertJsonPath('data.examenes.0.estado', 'disponible')->assertJsonPath('data.grupos.0.activo', false);
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())
            ->assertOk()->assertJsonPath('data.reanudado', true)->assertJsonPath('data.token_sesion', $token);
        $this->admin->prepare('INSERT INTO public.credencial_alumno(alumno_id,codigo_hash) VALUES(15,?)')
            ->execute([app(CredencialAlumnoService::class)->hashCodigo('WXYZ72')]);
        $this->postJson('/api/v1/student/exams/1/start', ['codigo_acceso' => 'WXYZ72'])->assertNotFound();
        $this->postJson('/api/v1/student/dashboard', ['codigo_acceso' => 'WXYZ72'])->assertOk()
            ->assertJsonPath('data.examenes.0.estado', 'cerrado');
        $this->postJson('/api/v1/grupos/unirse', ['folio_codigo' => 'FOLIO123', 'nombre' => 'Nuevo alumno'])
            ->assertNotFound();
        $this->patchJson('/api/v1/teacher/groups/1/vigencia', ['fecha_fin' => null])->assertNotFound();
        $this->postJson('/api/v2/student/attempts/finish', ['token_sesion' => $token])
            ->assertOk()->assertJsonPath('data.estado', 'finalizado');
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.fn_entregas_portal_alumno(14,NULL)')->fetchColumn());
        $this->postJson('/api/v1/teacher/groups', ['materia' => 'Siguiente curso'])
            ->assertCreated()->assertJsonPath('data.fecha_fin', null);
    }

    public function test_the_owner_can_set_change_and_clear_the_last_teaching_day(): void
    {
        $this->fixture();
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        DB::selectOne("SELECT set_config('app.docente_id',?,false)", [self::TEACHER]);
        $this->admin->exec("SELECT setval(pg_get_serial_sequence('public.grupo','id'),2)");
        config(['app.timezone_docente' => 'America/Mexico_City']);
        $hoy = now('America/Mexico_City')->toDateString();
        $corte = now('America/Mexico_City')->addDay()->startOfDay();
        $fecha = $corte->copy()->addMonth()->toDateString();
        $id = $this->postJson('/api/v1/teacher/groups', ['materia' => 'Calendario', 'fecha_fin' => $hoy])
            ->assertCreated()->assertJsonPath('data.fecha_fin', $hoy)->assertJsonPath('data.fecha_fin_minima', $hoy)
            ->assertJsonPath('data.activo', true)->json('data.id');
        $instante = $this->admin->query("SELECT extract(epoch FROM vence_en)::bigint FROM public.grupo WHERE id=".(int) $id)->fetchColumn();
        $this->assertSame($corte->timestamp, (int) $instante);
        $examen = [
            'grupo_id' => $id, 'nombre' => 'Prueba', 'orden' => 'fijo', 'escala' => '0-10',
            'plataforma_permitida' => 'ambas', 'fecha_apertura' => $corte->toIso8601String(),
            'fecha_cierre' => $corte->copy()->addHour()->toIso8601String(),
        ];
        $this->postJson('/api/v1/teacher/exams', $examen)->assertUnprocessable()->assertJsonValidationErrors('fecha_apertura');
        $ruta = '/api/v1/teacher/groups/'.$id.'/vigencia';
        foreach ([[], ['fecha_fin' => '2024-02-30'], ['fecha_fin' => '1900-01-01']] as $invalido) {
            $this->patchJson($ruta, $invalido)->assertUnprocessable()->assertJsonValidationErrors('fecha_fin');
        }
        $this->patchJson($ruta, ['fecha_fin' => $fecha])->assertOk()->assertJsonPath('data.fecha_fin', $fecha);
        $this->getJson('/api/v1/teacher/groups')->assertJsonPath('data.2.fecha_fin', $fecha);
        $this->patchJson($ruta, ['fecha_fin' => null])->assertOk()->assertJsonPath('data.fecha_fin', null);

        $otro = '22222222-2222-4222-8222-222222222222';
        $this->actingAs((new Docente)->forceFill(['id' => $otro]));
        DB::selectOne("SELECT set_config('app.docente_id',?,false)", [$otro]);
        $this->patchJson($ruta, ['fecha_fin' => $fecha])->assertNotFound();
        $this->getJson('/api/v1/teacher/groups')->assertJsonCount(0, 'data');
    }

    public function test_group_deletion_cascades_academic_data_but_preserves_other_teachers_students_pins_and_bank(): void
    {
        $this->seedDeletionGraph();
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        DB::selectOne("SELECT set_config('app.docente_id',?,false)", [self::TEACHER]);
        $this->getJson('/api/v1/teacher/groups/1/deletion-preview')->assertOk()->assertJsonPath('data.intentos', 2)->assertJsonPath('data.alumnos', 2);
        $this->deleteJson('/api/v1/teacher/groups/1', ['confirmacion' => 'no'])->assertUnprocessable();
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.grupo')->fetchColumn());
        $this->deleteJson('/api/v1/teacher/groups/1', ['confirmacion' => 'ELIMINAR', 'docente_id' => 'forged'])
            ->assertOk()->assertJsonPath('data.intentos_eliminados', 2);
        foreach (['grupo', 'examen', 'intento_examen', 'respuesta_alumno', 'historial_calificacion', 'calificacion_rubro', 'tiempo_pregunta_intento', 'cierre_intento', 'incidencia_proctoring'] as $table) {
            $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.'.$table)->fetchColumn(), $table.' debe conservar solo el dato del otro grupo.');
        }
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.pregunta')->fetchColumn());
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.alumno')->fetchColumn());
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.credencial_alumno WHERE alumno_id=14')->fetchColumn());
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.pago')->fetchColumn());
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.trabajo_calificacion WHERE intento_id IN (1,3)')->fetchColumn());
        $this->assertSame('eliminar_grupo', $this->admin->query('SELECT accion FROM public.evento_eliminacion_grupo')->fetchColumn());
        $this->assertSame(250, (int) $this->admin->query('SELECT presupuesto_consumido FROM public.solicitud_ia')->fetchColumn());
        $this->assertNull($this->admin->query('SELECT respuesta_id FROM public.solicitud_ia')->fetchColumn());
        $this->deleteJson('/api/v1/teacher/groups/1', ['confirmacion' => 'ELIMINAR'])->assertNotFound();
        $this->deleteJson('/api/v1/teacher/groups/2', ['confirmacion' => 'ELIMINAR'])->assertNotFound();
    }

    public function test_student_deletion_is_limited_to_one_group_even_when_the_same_pin_has_other_enrollments(): void
    {
        $this->seedDeletionGraph();
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        DB::selectOne("SELECT set_config('app.docente_id',?,false)", [self::TEACHER]);
        $this->deleteJson('/api/v1/teacher/groups/2/students/14', ['confirmacion' => 'ELIMINAR'])->assertNotFound();
        $this->deleteJson('/api/v1/teacher/groups/1/students/14', ['confirmacion' => 'ELIMINAR'])->assertOk()->assertJsonPath('data.intentos_eliminados', 1);
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.alumno_grupo WHERE grupo_id=1 AND alumno_id=14')->fetchColumn());
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.alumno_grupo WHERE grupo_id=2 AND alumno_id=14')->fetchColumn());
        foreach (['intento_examen', 'respuesta_alumno', 'historial_calificacion', 'calificacion_rubro', 'cierre_intento', 'tiempo_pregunta_intento', 'incidencia_proctoring'] as $table) {
            $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.'.$table)->fetchColumn(), $table.' conserva al compañero y al otro grupo.');
        }
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.credencial_alumno WHERE alumno_id=14')->fetchColumn());
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.examen')->fetchColumn());
        $this->getJson('/api/v1/teacher/groups/1/students')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 15);
    }

    public function test_active_attempts_prevent_both_deletions_and_an_unenrolled_student_cannot_start_an_attempt(): void
    {
        $this->fixture();
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated();
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        DB::selectOne("SELECT set_config('app.docente_id',?,false)", [self::TEACHER]);
        $this->deleteJson('/api/v1/teacher/groups/1/students/14', ['confirmacion' => 'ELIMINAR'])->assertConflict();
        $this->deleteJson('/api/v1/teacher/groups/1', ['confirmacion' => 'ELIMINAR'])->assertConflict();
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.intento_examen')->fetchColumn());
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.evento_eliminacion_grupo')->fetchColumn());
        $this->admin->exec("UPDATE public.intento_examen SET estado='anulado'");
        $this->deleteJson('/api/v1/teacher/groups/1/students/14', ['confirmacion' => 'ELIMINAR'])->assertOk();
        try {
            $this->admin->exec('INSERT INTO public.intento_examen(examen_id,alumno_id) VALUES(1,14)');
            $this->fail('No puede iniciar un alumno sin inscripción.');
        } catch (PDOException $exception) {
            $this->assertSame('P0001', $exception->getCode());
        }
    }

    public function test_public_roles_cannot_delete_groups_and_the_migration_is_repeatable(): void
    {
        $this->fixture();
        $this->deleteJson('/api/v1/teacher/groups/1', ['confirmacion' => 'ELIMINAR'])->assertUnauthorized();
        foreach (['anon', 'authenticated'] as $role) {
            foreach (['SELECT public.fn_eliminar_grupo_docente(1)', 'SELECT public.fn_eliminar_alumno_grupo(1,14)', 'SELECT id FROM public.evento_eliminacion_grupo'] as $query) {
                $this->admin->exec('SET ROLE '.$role);
                try {
                    $this->admin->query($query);
                    $this->fail('Acceso público indebido.');
                } catch (PDOException $exception) {
                    $this->assertSame('42501', $exception->getCode());
                } finally {
                    $this->admin->exec('RESET ROLE');
                }
            }
        }
        $this->admin->exec(file_get_contents(base_path('supabase/migrations/20261124020000_gestion_grupos_alumnos.sql')));
    }

    public function test_an_empty_group_is_deleted_and_stops_consuming_plan_capacity(): void
    {
        $this->fixture();
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        DB::selectOne("SELECT set_config('app.docente_id',?,false)", [self::TEACHER]);
        $this->admin->exec('DELETE FROM public.examen WHERE id=2');
        $this->getJson('/api/v1/teacher/groups/2/deletion-preview')->assertOk()->assertJsonPath('data.examenes', 0);
        $this->deleteJson('/api/v1/teacher/groups/2', ['confirmacion' => 'ELIMINAR'])->assertOk()->assertJsonPath('data.intentos_eliminados', 0);
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.grupo WHERE activo')->fetchColumn());
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.examen')->fetchColumn());
    }

    public function test_a_failure_after_cascading_deletes_rolls_back_everything(): void
    {
        $this->seedDeletionGraph();
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        DB::selectOne("SELECT set_config('app.docente_id',?,false)", [self::TEACHER]);
        $this->admin->exec("CREATE FUNCTION public.fail_deletion_audit_test() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Injected test failure'; END; $$;
CREATE TRIGGER fail_deletion_audit_test BEFORE INSERT ON public.evento_eliminacion_grupo FOR EACH ROW EXECUTE FUNCTION public.fail_deletion_audit_test()");
        try {
            $this->deleteJson('/api/v1/teacher/groups/1', ['confirmacion' => 'ELIMINAR'])->assertStatus(503);
            foreach (['intento_examen', 'respuesta_alumno', 'historial_calificacion', 'calificacion_rubro', 'cierre_intento', 'tiempo_pregunta_intento'] as $table) {
                $this->assertSame(3, (int) $this->admin->query('SELECT count(*) FROM public.'.$table)->fetchColumn(), 'Debe revertir '.$table);
            }
            $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.grupo')->fetchColumn());
        } finally {
            $this->admin->exec('DROP TRIGGER fail_deletion_audit_test ON public.evento_eliminacion_grupo; DROP FUNCTION public.fail_deletion_audit_test()');
        }
    }

    public function test_missing_deletion_migration_returns_service_unavailable_without_removing_data(): void
    {
        $this->fixture();
        $this->withoutMiddleware(VerifySupabaseToken::class);
        $this->actingAs((new Docente)->forceFill(['id' => self::TEACHER]));
        DB::selectOne("SELECT set_config('app.docente_id',?,false)", [self::TEACHER]);
        $this->admin->exec('DROP FUNCTION public.fn_eliminar_grupo_docente(bigint)');
        try {
            $this->deleteJson('/api/v1/teacher/groups/1', ['confirmacion' => 'ELIMINAR'])->assertStatus(503);
            $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.grupo')->fetchColumn());
        } finally {
            $this->admin->exec(file_get_contents(base_path('supabase/migrations/20261124020000_gestion_grupos_alumnos.sql')));
        }
    }

    private function seedDeletionGraph(): void
    {
        $this->fixture();
        $other = '22222222-2222-4222-8222-222222222222';
        $this->admin->exec("INSERT INTO auth.users VALUES('$other'); INSERT INTO public.docente(id,nombre,correo) VALUES('$other','Otro docente','otro@example.test');
UPDATE public.grupo SET docente_id='$other' WHERE id=2;
INSERT INTO public.alumno_grupo(alumno_id,grupo_id) VALUES(14,2);
INSERT INTO public.apartado(id,examen_id,tipo,cantidad_preguntas) VALUES(2,2,'abierta',1);
INSERT INTO public.pregunta(id,docente_id,tipo,enunciado,respuesta_modelo) VALUES(2,'$other','abierta','Otra pregunta','Otra respuesta');
INSERT INTO public.examen_pregunta(id,apartado_id,pregunta_id,tiempo_segundos,ponderacion,respuesta_modelo_snapshot) VALUES(2,2,2,60,100,'Otra respuesta');
INSERT INTO public.intento_examen(id,examen_id,alumno_id,estado,fecha_entrega) VALUES(1,1,14,'finalizado',now()),(2,2,14,'finalizado',now()),(3,1,15,'finalizado',now());
INSERT INTO public.respuesta_alumno(id,intento_id,examen_pregunta_id,respuesta_texto,calificacion_final) VALUES(1,1,1,'Respuesta uno',80),(2,2,2,'Respuesta otro grupo',90),(3,3,1,'Respuesta compañero',70);
INSERT INTO public.historial_calificacion(respuesta_alumno_id,calificacion_nueva,modificado_por,motivo) VALUES(1,80,'".self::TEACHER."','Revisión'),(2,90,'$other','Otra revisión'),(3,70,'".self::TEACHER."','Revisión compañero');
INSERT INTO public.cierre_intento(intento_id,motivo,fecha_limite) VALUES(1,'entrega_alumno',now()),(2,'entrega_alumno',now()),(3,'entrega_alumno',now());
INSERT INTO public.tiempo_pregunta_intento(intento_id,examen_pregunta_id,primer_acceso,fecha_limite) VALUES(1,1,now(),now()+interval '1 minute'),(2,2,now(),now()+interval '1 minute'),(3,1,now(),now()+interval '1 minute');
INSERT INTO public.incidencia_proctoring(intento_id,tipo_alerta) VALUES(1,'cambio_pestana'),(2,'cambio_pestana'),(3,'cambio_pestana');
INSERT INTO public.evaluacion(id,grupo_id,nombre,numero) VALUES(1,1,'Parcial',1),(2,2,'Otro parcial',1);
INSERT INTO public.rubro_evaluacion(id,evaluacion_id,tipo,porcentaje) VALUES(1,1,'examen',100),(2,2,'examen',100);
INSERT INTO public.calificacion_rubro(rubro_id,alumno_id,valor) VALUES(1,14,80),(1,15,70),(2,14,90);
INSERT INTO public.trabajo_calificacion(intento_id,respuesta_id,tipo,clave) VALUES(1,1,'ia','respuesta:1'),(2,2,'ia','respuesta:2'),(3,3,'ia','respuesta:3');
INSERT INTO public.solicitud_ia(id,docente_id,tipo,huella,modelo,respuesta_id,reserva_tokens,presupuesto_consumido,tokens_consumidos,estado) VALUES('33333333-3333-4333-8333-333333333333','".self::TEACHER."','calificacion','huella','modelo',1,100,250,250,'completada');");
    }

    public function test_teacher_analytics_and_exports_are_scoped_to_the_authenticated_owner_and_missing_answers_count_zero(): void
    {
        $this->fixture();
        $this->admin->exec("INSERT INTO public.intento_examen(examen_id,alumno_id,estado,fecha_entrega) VALUES(1,14,'finalizado',clock_timestamp())");
        config(['services.supabase.url' => 'https://auth.example.test', 'services.supabase.key' => 'test-public-key']);
        Http::preventStrayRequests();
        Http::fake(['auth.example.test/*' => Http::response(['id' => self::TEACHER])]);
        $this->withToken('test-token');
        $this->getJson('/api/v1/teacher/exams/1/results')->assertOk()->assertJsonPath('data.resultados.0.calificacion', 0)->assertJsonPath('data.resultados.0.completo', true);
        $this->getJson('/api/v1/teacher/groups/1/analytics')->assertOk()->assertJsonPath('data.resumen_porcentaje.promedio', 0);
        $this->get('/api/v1/teacher/exams/1/results/export/xlsx')->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $other = '22222222-2222-4222-8222-222222222222';
        $this->admin->exec("INSERT INTO auth.users VALUES('$other'); INSERT INTO public.docente(id,nombre,correo) VALUES('$other','Otro docente','otro@example.test')");
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['auth.example.test/*' => Http::response(['id' => $other])]);
        $this->getJson('/api/v1/teacher/groups/1/analytics')->assertNotFound();
        $this->getJson('/api/v1/teacher/exams/1/results/export/pdf')->assertNotFound()->assertDontSee('Alumno');
    }

    public function test_the_server_deadline_accepts_minus_one_second_and_rejects_exactly_zero_and_plus_one(): void
    {
        foreach ([-1 => true, 0 => false, 1 => false] as $seconds => $expected) {
            $query = $this->admin->prepare("SELECT public.fn_antes_del_limite('2026-11-22T12:00:00Z'::timestamptz + ?::int * interval '1 second','2026-11-22T12:00:00Z'::timestamptz)");
            $query->execute([$seconds]);
            $this->assertSame($expected, $query->fetchColumn());
        }
    }

    public function test_admin_permissions_cannot_be_acquired_from_a_url_and_suspension_cannot_be_bypassed_by_billing(): void
    {
        $this->fixture();
        config(['services.supabase.url' => 'https://auth.example.test', 'services.supabase.key' => 'test-public-key']);
        Http::preventStrayRequests();
        Http::fake(['auth.example.test/*' => Http::response(['id' => self::TEACHER])]);
        $this->withToken('test-token')->getJson('/api/v1/admin/teachers?rol=super_admin')->assertForbidden();
        $other = '22222222-2222-4222-8222-222222222222';
        $this->admin->exec("INSERT INTO auth.users VALUES('$other'); INSERT INTO public.docente(id,nombre,correo) VALUES('$other','Administrador','admin@example.test'); INSERT INTO public.administrador_sistema VALUES('$other',true)");
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['auth.example.test/*' => Http::response(['id' => $other])]);
        $this->getJson('/api/v1/admin/teachers')->assertOk()->assertJsonCount(2, 'data');
        $this->patchJson('/api/v1/admin/teachers/'.self::TEACHER, ['suspender' => true, 'motivo' => 'Suspensión de prueba autorizada'])->assertOk();
        $this->assertSame('inactivo', $this->admin->query("SELECT estado_pago FROM public.docente WHERE id='".self::TEACHER."'")->fetchColumn());
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.evento_administracion')->fetchColumn());
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['auth.example.test/*' => Http::response(['id' => self::TEACHER])]);
        $this->getJson('/api/v1/teacher/groups')->assertForbidden()->assertJsonPath('code', 'ACCOUNT_SUSPENDED');
        $this->postJson('/api/v1/teacher/payments/simulate', [])->assertForbidden();
    }

    public function test_mfa_verification_upgrades_the_session_and_only_aal2_can_read_teacher_data(): void
    {
        $this->fixture();
        $factor = '22222222-2222-4222-8222-222222222222';
        $challenge = '33333333-3333-4333-8333-333333333333';
        $aal1 = 'e30.'.rtrim(strtr(base64_encode(json_encode(['aal' => 'aal1'])), '+/', '-_'), '=').'.signature';
        $aal2 = 'e30.'.rtrim(strtr(base64_encode(json_encode(['aal' => 'aal2'])), '+/', '-_'), '=').'.signature';
        config(['services.supabase.url' => 'https://auth.example.test', 'services.supabase.key' => 'test-public-key', 'services.supabase.mfa_phone_enabled' => true]);
        $user = ['id' => self::TEACHER, 'factors' => [['id' => $factor, 'factor_type' => 'phone', 'status' => 'verified', 'phone' => '+525512345678']]];
        Http::preventStrayRequests();
        Http::fake([
            'auth.example.test/auth/v1/user' => Http::response($user),
            'auth.example.test/auth/v1/factors/'.$factor.'/challenge' => Http::response(['id' => $challenge, 'type' => 'phone']),
            'auth.example.test/auth/v1/factors/'.$factor.'/verify' => Http::response(['access_token' => $aal2, 'refresh_token' => 'new-refresh', 'expires_in' => 3600, 'user' => $user]),
        ]);
        $this->withToken($aal1)->getJson('/api/v1/teacher/groups')->assertForbidden()->assertJsonPath('code', 'MFA_REQUIRED');
        $this->getJson('/api/v1/auth/mfa')->assertOk()->assertJsonPath('data.factores.0.telefono_final', '5678')->assertDontSee('+525512345678');
        $this->postJson('/api/v1/auth/mfa/'.$factor.'/challenge')->assertOk()->assertJsonPath('data.id', $challenge);
        $this->postJson('/api/v1/auth/mfa/'.$factor.'/verify', ['challenge_id' => $challenge, 'codigo' => '123456'])
            ->assertOk()->assertJsonPath('data.access_token', $aal2)->assertHeader('Cache-Control', 'no-store, private');
        $this->withToken($aal2)->getJson('/api/v1/teacher/groups')->assertOk();
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/verify') && $request['challenge_id'] === $challenge && $request['code'] === '123456');
    }

    public function test_web_reentry_resumes_the_original_attempt_and_saved_answers_with_the_same_question_clock(): void
    {
        $this->fixture();
        $this->postJson('/alumno/ingresar', $this->credentials())->assertOk()->assertSessionHas('bbb.student.credencial_version', 1);
        $id = $this->postJson('/alumno/examen/iniciar', ['examen_id' => 1])->assertCreated()->json('data.intento_id');
        $this->postJson('/alumno/api/preguntas')->assertOk()->assertJsonPath('data.version_contrato', 2)->assertJsonMissingPath('data.preguntas.0.enunciado');
        $first = $this->postJson('/alumno/api/abrir-pregunta', ['examen_pregunta_id' => 1])->assertOk()->assertJsonPath('data.pregunta.enunciado', 'Define variable.')->json('data.primer_acceso');
        $this->postJson('/alumno/api/respuesta', ['examen_pregunta_id' => 1, 'respuesta_texto' => 'Respuesta web guardada'])->assertOk();
        $this->post('/alumno/salir')->assertRedirect();
        $this->postJson('/alumno/ingresar', $this->credentials())->assertOk();
        $this->postJson('/alumno/examen/iniciar', ['examen_id' => 1])->assertOk()->assertJsonPath('data.reanudado', true)->assertJsonPath('data.intento_id', $id);
        $this->postJson('/alumno/api/preguntas')->assertOk()->assertJsonPath('data.respuestas.1', 'Respuesta web guardada');
        $this->postJson('/alumno/api/abrir-pregunta', ['examen_pregunta_id' => 1])->assertOk()->assertJsonPath('data.primer_acceso', $first);
    }

    public function test_legacy_pass_cannot_recover_access_after_the_pin_is_replaced(): void
    {
        $this->fixture();
        $pass = Crypt::encryptString(json_encode(['kind' => 'bbb-exam-grant-v1', 'exam' => 1, 'student' => 14, 'exp' => time() + 1800]));
        $this->admin->exec('UPDATE public.credencial_alumno SET version=2');
        $this->postJson('/api/v1/student/attempts/start', ['pase' => $pass, 'plataforma' => 'movil'])->assertForbidden()->assertJsonPath('code', 'GRANT_REVOKED')->assertJsonMissingPath('data.token_sesion');
        $this->assertSame(0, (int) $this->admin->query('SELECT count(*) FROM public.intento_examen')->fetchColumn());
    }

    public function test_the_combined_migration_is_repeatable_and_keeps_existing_answers(): void
    {
        $this->fixture();
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $this->postJson('/api/v2/student/attempts/open-question', ['token_sesion' => $token, 'examen_pregunta_id' => 1])->assertOk();
        $this->postJson('/api/v2/student/attempts/answers', ['token_sesion' => $token, 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Respuesta anterior a la migración'])->assertOk();
        $this->admin->exec(file_get_contents(base_path('scripts/completar-requisitos.sql')));
        $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertOk()->assertJsonPath('data.reanudado', true);
        $this->postJson('/api/v2/student/attempts/questions', ['token_sesion' => $token])->assertOk()->assertJsonPath('data.respuestas.1', 'Respuesta anterior a la migración');
        $this->assertSame(2, (int) $this->admin->query('SELECT count(*) FROM public.alumno')->fetchColumn());
    }

    public function test_pin_authentication_holds_the_credential_until_its_version_has_been_returned(): void
    {
        $this->fixture();
        $dsn = $this->admin->query('SELECT current_database()')->fetchColumn();
        $port = (int) getenv('ATTEMPT_TEST_PG_PORT');
        $first = new PDO("pgsql:host=127.0.0.1;port=$port;dbname=$dsn", 'postgres');
        $second = new PDO("pgsql:host=127.0.0.1;port=$port;dbname=$dsn", 'postgres');
        $first->beginTransaction();
        try {
            $query = $first->prepare("SELECT credencial_version FROM public.fn_ingresar_alumno_sesion_pin('FOLIO123',?)");
            $query->execute([app(CredencialAlumnoService::class)->hashCodigo('ABCD27')]);
            $this->assertSame(1, (int) $query->fetchColumn());
            $second->exec("SET lock_timeout='50ms'");
            try {
                $second->exec('UPDATE public.credencial_alumno SET version=2 WHERE alumno_id=14');
                $this->fail('La revocación no debe adelantarse a la validación y devolución de la versión.');
            } catch (PDOException $exception) {
                $this->assertSame('55P03', $exception->getCode());
            }
        } finally {
            $first->rollBack();
        }
    }

    #[DataProvider('proctoringEvents')]
    public function test_proctoring_records_supported_events_without_annulling_and_refuses_events_after_submission(string $type): void
    {
        $this->fixture();
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $body = ['token_sesion' => $token, 'tipo_alerta' => $type, 'nivel_severidad' => 'media', 'evidencia_url' => 'https://example.test/evidencia'];
        $this->postJson('/api/v2/student/attempts/incidents', $body)->assertCreated();
        $this->assertSame($type, $this->admin->query('SELECT tipo_alerta FROM public.incidencia_proctoring')->fetchColumn());
        $this->assertSame('en_progreso', $this->admin->query('SELECT estado FROM public.intento_examen')->fetchColumn());
        $this->postJson('/api/v2/student/attempts/incidents', array_replace($body, ['tipo_alerta' => 'desconocido']))->assertUnprocessable();
        $this->postJson('/api/v2/student/attempts/finish', ['token_sesion' => $token])->assertOk();
        $this->postJson('/api/v2/student/attempts/incidents', $body)->assertForbidden();
        $this->assertSame(1, (int) $this->admin->query('SELECT count(*) FROM public.incidencia_proctoring')->fetchColumn());

    }

    public static function proctoringEvents(): array
    {
        return [['cambio_pestana'], ['rostro_no_detectado'], ['multiples_rostros'], ['camara_desactivada'], ['movimiento']];
    }

    public function test_existing_mobile_v1_keeps_full_questions_and_can_save_without_using_the_new_navigation(): void
    {
        $this->fixture();
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $this->postJson('/api/v1/student/attempts/questions', ['token_sesion' => $token])->assertOk()
            ->assertJsonPath('data.preguntas.0.enunciado', 'Define variable.')->assertJsonMissingPath('data.preguntas.0.respuesta_modelo');
        $this->postJson('/api/v1/student/attempts/answers', ['token_sesion' => $token, 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Guardada desde Flutter v1'])->assertOk();
        $this->postJson('/api/v1/student/attempts/questions', ['token_sesion' => $token])->assertOk()->assertJsonPath('data.respuestas.1', 'Guardada desde Flutter v1');
        // Al activar explícitamente v2 no se puede usar el guardado v1 para eludir el tiempo de pregunta.
        $this->postJson('/api/v2/student/attempts/questions', ['token_sesion' => $token])->assertOk()->assertJsonMissingPath('data.preguntas.0.enunciado');
        $this->postJson('/api/v1/student/attempts/questions', ['token_sesion' => $token])->assertConflict()->assertJsonPath('code', 'UPGRADE_REQUIRED');
        $this->postJson('/api/v1/student/attempts/answers', ['token_sesion' => $token, 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Intento de eludir el control'])->assertConflict()->assertJsonPath('code', 'QUESTION_NOT_OPEN');
    }

    public static function examGradeScales(): array
    {
        return ['sobre diez' => ['0-10', 8.55], 'sobre cien' => ['0-100', 85.51]];
    }

    public function test_result_summary_and_breakdown_describe_the_same_manual_revision(): void
    {
        $this->fixture();
        $this->admin->exec("UPDATE public.examen SET resultado_visible='final' WHERE id=1;
            INSERT INTO public.intento_examen(id,examen_id,alumno_id,estado,fecha_entrega) VALUES(1,1,14,'finalizado',now());
            INSERT INTO public.respuesta_alumno(intento_id,examen_pregunta_id,calificacion_final,revisada_manual) VALUES(1,1,85.50,true)");
        $token = $this->admin->query('SELECT token_sesion FROM public.intento_examen WHERE id=1')->fetchColumn();
        // La segunda conexión guarda una corrección justo después de la primera lectura del resultado.
        $corrected = false;
        DB::listen(function ($query) use (&$corrected): void {
            if (! $corrected && (str_contains($query->sql, 'fn_resultado_alumno(') || str_contains($query->sql, 'fn_revision_portal_alumno('))) {
                $this->admin->exec('UPDATE public.respuesta_alumno SET calificacion_final=0 WHERE intento_id=1');
                $corrected = true;
            }
        });
        $url = '/api/v2/student/attempts/result';
        $this->postJson($url, ['token_sesion' => $token])->assertOk()
            ->assertJsonPath('data.calificacion', 8.55)->assertJsonPath('data.preguntas.0.puntaje', 85.5);
        $this->postJson($url, ['token_sesion' => $token])->assertOk()
            ->assertJsonPath('data.calificacion', 0)->assertJsonPath('data.preguntas.0.puntaje', 0);
    }

    #[DataProvider('examGradeScales')]
    public function test_weighted_manual_grades_match_across_results_and_publications(string $scale, float $expected): void
    {
        $this->fixture();
        $this->admin->prepare("UPDATE public.examen SET escala=?, resultado_visible='final' WHERE id=1")->execute([$scale]);
        $this->admin->exec("UPDATE public.apartado SET cantidad_preguntas=2 WHERE id=1;
            UPDATE public.examen_pregunta SET ponderacion=90 WHERE id=1;
            INSERT INTO public.pregunta(id,docente_id,tipo,enunciado,respuesta_modelo)
                SELECT 2,docente_id,tipo,'Segunda pregunta','Otra referencia' FROM public.pregunta WHERE id=1;
            INSERT INTO public.examen_pregunta(id,apartado_id,pregunta_id,tiempo_segundos,ponderacion,respuesta_modelo_snapshot)
                VALUES (2,1,2,60,10,'Otra referencia');");
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $session = ['token_sesion' => $token];
        foreach ([1, 2] as $id) {
            $this->postJson('/api/v1/student/attempts/answers', $session + ['examen_pregunta_id' => $id, 'respuesta_texto' => 'Mi respuesta'])->assertOk();
        }
        $this->postJson('/api/v1/student/attempts/finish', $session)->assertOk();

        config(['services.supabase.url' => 'https://auth.example.test', 'services.supabase.key' => 'test-key']);
        Http::fake(['auth.example.test/*' => Http::response(['id' => self::TEACHER])]);
        $this->withToken('docente-de-prueba');
        $resultsUrl = '/api/v1/teacher/exams/1/results';
        $dashboardUrl = '/api/v1/student/dashboard';
        $this->getJson($resultsUrl)->assertOk()->assertJsonPath('data.resultados.0.completo', false)
            ->assertJsonPath('data.resultados.0.calificacion', null);
        $this->getJson('/api/v1/teacher/attempts/1/answers')->assertOk()->assertJsonCount(2, 'data.respuestas')
            ->assertJsonPath('data.respuestas.0.estado_automatico', 'pendiente')
            ->assertJsonPath('data.respuestas.0.calificacion_final', null)->assertJsonPath('data.respuestas.0.puntaje_ia', null);
        $blankToken = $this->admin->query("INSERT INTO public.intento_examen(examen_id,alumno_id,estado,fecha_entrega)
            VALUES(1,15,'finalizado',now()) RETURNING token_sesion")->fetchColumn();
        $this->getJson($resultsUrl)->assertOk()->assertJsonPath('data.resultados.1.completo', true)->assertJsonPath('data.resultados.1.calificacion', 0);
        $this->postJson('/api/v2/student/attempts/result', ['token_sesion' => $blankToken])->assertOk()
            ->assertJsonPath('data.calificacion', 0)->assertJsonPath('data.preguntas.0.respondida', false);
        $this->postJson($dashboardUrl, $this->credentials())->assertOk()
            ->assertJsonPath('data.entregas.0.estado', 'en_revision')->assertJsonPath('data.entregas.0.calificacion', null);
        $this->postJson('/api/v2/student/attempts/result', $session)->assertForbidden();

        $this->patchJson('/api/v1/teacher/answers/1/grade', ['calificacion' => '95.01'])->assertOk()
            ->assertJsonPath('data.calificacion', 95.01);
        $this->getJson($resultsUrl)->assertOk()->assertJsonPath('data.resultados.0.calificacion', null);
        $this->patchJson('/api/v1/teacher/attempts/1/grades', ['respuestas' => [['id' => 2, 'calificacion' => '0']]])
            ->assertOk()->assertJsonPath('data.actualizadas', 1);
        $this->assertSame(['95.01', '0.00'], $this->admin->query(
            'SELECT calificacion_final FROM public.respuesta_alumno ORDER BY id'
        )->fetchAll(PDO::FETCH_COLUMN));
        $this->getJson('/api/v1/teacher/attempts/1/answers')->assertOk()
            ->assertJsonPath('data.respuestas.0.calificacion_final', 95.01)->assertJsonPath('data.respuestas.0.ponderacion', 90)
            ->assertJsonPath('data.respuestas.1.calificacion_final', 0)->assertJsonPath('data.respuestas.1.revisada_manual', true);
        $this->getJson($resultsUrl)->assertOk()->assertJsonPath('data.resultados.0.completo', true)
            ->assertJsonPath('data.resultados.0.escala', $scale)->assertJsonPath('data.resultados.0.calificacion', $expected);
        foreach (['v1', 'v2'] as $version) {
            $this->postJson("/api/$version/student/attempts/result", $session)->assertOk()
                ->assertJsonPath('data.escala', $scale)->assertJsonPath('data.calificacion', $expected)
                ->assertJsonPath('data.preguntas.0.puntaje', 95.01)->assertJsonPath('data.preguntas.1.puntaje', 0);
        }
        $this->postJson($dashboardUrl, $this->credentials())->assertOk()->assertJsonPath('data.entregas.0.estado', 'final')
            ->assertJsonPath('data.entregas.0.escala', $scale)->assertJsonPath('data.entregas.0.calificacion', $expected);
        $this->withSession(['bbb.student' => ['alumno_id' => 14, 'credencial_version' => 1, 'grupo_id' => 1, 'materia' => 'Curso', 'nombre' => 'Alumno']]);
        $this->postJson('/alumno/api/resultado?intento=1')->assertOk()->assertJsonPath('data.calificacion', $expected);
        $this->get('/alumno/calificaciones')->assertOk()->assertSee('<strong>'.$expected.'</strong>', false);

        $this->patchJson('/api/v1/teacher/answers/1/grade', ['calificacion' => 0])->assertUnprocessable();
        $this->patchJson('/api/v1/teacher/answers/1/grade', ['calificacion' => 0, 'motivo' => 'Corrección de la revisión'])->assertOk();
        $this->getJson($resultsUrl)->assertOk()->assertJsonPath('data.resultados.0.calificacion', 0);
        $this->postJson($dashboardUrl, $this->credentials())->assertOk()->assertJsonPath('data.entregas.0.calificacion', 0);
        $this->assertEquals(0, $this->admin->query('SELECT calificacion_final FROM public.respuesta_alumno WHERE id=1')->fetchColumn());
        $this->admin->exec("UPDATE public.examen SET resultado_visible='oculto' WHERE id=1");
        $this->getJson($resultsUrl)->assertOk()->assertJsonPath('data.resultados.0.calificacion', 0);
        $this->postJson('/api/v2/student/attempts/result', $session)->assertForbidden();
        $this->postJson($dashboardUrl, $this->credentials())->assertOk()
            ->assertJsonPath('data.entregas.0.estado', 'sin_publicar')->assertJsonPath('data.entregas.0.calificacion', null);
    }

    #[DataProvider('examGradeScales')]
    public function test_review_returns_the_published_grade_for_matching_questions_with_legacy_options(string $scale, float $expected): void
    {
        $this->fixture();
        $this->admin->prepare("UPDATE public.examen SET escala=?, resultado_visible='final' WHERE id=1")->execute([$scale]);
        $this->admin->exec("UPDATE public.apartado SET tipo='relacion_columnas' WHERE id=1;
            UPDATE public.pregunta SET tipo='relacion_columnas', opciones='{\"A\":\"B\"}' WHERE id=1;
            INSERT INTO public.intento_examen(id,examen_id,alumno_id,estado,fecha_entrega) VALUES(1,1,14,'finalizado',now());
            INSERT INTO public.respuesta_alumno(intento_id,examen_pregunta_id,respuesta_texto,calificacion_final,revisada_manual)
                VALUES(1,1,'Respuesta guardada',85.51,true)");
        $token = $this->admin->query('SELECT token_sesion FROM public.intento_examen WHERE id=1')->fetchColumn();
        $this->postJson('/api/v1/student/dashboard', $this->credentials())->assertOk()->assertJsonPath('data.entregas.0.calificacion', $expected);
        $this->postJson('/api/v2/student/attempts/result', ['token_sesion' => $token])->assertOk()
            ->assertJsonPath('data.calificacion', $expected)->assertJsonPath('data.preguntas.0.puntaje', 85.51)
            ->assertJsonPath('data.preguntas.0.conceptos', [])->assertJsonMissingPath('data.preguntas.0.respuesta_modelo');
        $this->withSession(['bbb.student' => ['alumno_id' => 14, 'credencial_version' => 1, 'grupo_id' => 1, 'materia' => 'Curso', 'nombre' => 'Alumno']]);
        $this->postJson('/alumno/api/resultado?intento=1')->assertOk()->assertJsonPath('data.calificacion', $expected)
            ->assertJsonPath('data.preguntas.0.respuesta_texto', 'Respuesta guardada');
    }

    public function test_published_results_include_own_answers_for_mobile_and_web_without_disclosing_other_students_or_keys(): void
    {
        $this->fixture();
        $token = $this->postJson('/api/v1/student/exams/1/start', $this->credentials())->assertCreated()->json('data.token_sesion');
        $this->postJson('/api/v1/student/attempts/answers', ['token_sesion' => $token, 'examen_pregunta_id' => 1, 'respuesta_texto' => 'Mi respuesta guardada'])->assertOk();
        $this->postJson('/api/v1/student/attempts/finish', ['token_sesion' => $token])->assertOk();
        $this->admin->exec("UPDATE public.respuesta_alumno SET calificacion_final=80, revisada_manual=true;
            UPDATE public.examen SET resultado_visible='final' WHERE id=1;
            INSERT INTO public.intento_examen(examen_id,alumno_id,estado,fecha_entrega) VALUES(1,15,'finalizado',now());");
        $otherAttempt = (int) $this->admin->query('SELECT id FROM public.intento_examen WHERE alumno_id=15')->fetchColumn();
        foreach (['v1', 'v2'] as $version) {
            $this->postJson('/api/'.$version.'/student/attempts/result', ['token_sesion' => $token, 'alumno_id' => 15])
                ->assertOk()->assertJsonPath('data.calificacion', 8)->assertJsonPath('data.detalle_disponible', true)
                ->assertJsonCount(1, 'data.preguntas')->assertJsonPath('data.preguntas.0.respuesta_texto', 'Mi respuesta guardada')
                ->assertJsonPath('data.preguntas.0.puntaje', 80)->assertJsonPath('data.preguntas.0.ponderacion', 100)
                ->assertJsonMissingPath('data.preguntas.0.respuesta_modelo')->assertDontSee('Un valor modificable.');
        }
        $this->withSession(['bbb.student' => ['alumno_id' => 14, 'credencial_version' => 1, 'grupo_id' => 1, 'materia' => 'Curso', 'nombre' => 'Alumno']]);
        $this->postJson('/alumno/api/resultado?intento=1')->assertOk()
            ->assertJsonPath('data.preguntas.0.respuesta_texto', 'Mi respuesta guardada');
        $this->postJson('/alumno/api/resultado?intento='.$otherAttempt)->assertNotFound();
        $this->admin->exec("UPDATE public.examen SET resultado_visible='oculto' WHERE id=1");
        $this->postJson('/alumno/api/resultado?intento=1')->assertOk()->assertJsonPath('data.detalle_disponible', false)
            ->assertJsonMissingPath('data.preguntas.0.respuesta_texto')->assertJsonMissingPath('data.preguntas.0.puntaje');
        $this->postJson('/api/v2/student/attempts/result', ['token_sesion' => $token])->assertForbidden();
    }
}
