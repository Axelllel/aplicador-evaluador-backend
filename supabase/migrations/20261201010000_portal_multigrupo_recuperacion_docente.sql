BEGIN;

-- Identidad obtenida por el servidor de una sesión PIN validada. Sin cambios de tablas.
CREATE OR REPLACE FUNCTION public.fn_grupos_portal_alumno(p_alumno bigint)
RETURNS TABLE(grupo_id bigint, materia varchar, folio_codigo varchar, activo boolean, docente varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path='' AS $fn$
 SELECT g.id,g.materia,g.folio_codigo,g.activo,d.nombre
 FROM public.alumno_grupo ag JOIN public.grupo g ON g.id=ag.grupo_id
 JOIN public.docente d ON d.id=g.docente_id
 WHERE ag.alumno_id=p_alumno ORDER BY g.materia,g.id
$fn$;

CREATE OR REPLACE FUNCTION public.fn_actividades_portal_alumno(p_alumno bigint,p_grupo bigint DEFAULT NULL)
RETURNS TABLE(examen_id bigint,nombre varchar,disponible boolean,fecha_apertura timestamptz,
 fecha_cierre timestamptz,total_preguntas bigint,duracion_segundos bigint,grupo_id bigint,materia varchar)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path='' AS $fn$
 -- Consulta autónoma: no requiere la función opcional de detalles de noviembre.
 SELECT e.id,e.nombre,e.fecha_apertura<=now(),e.fecha_apertura,e.fecha_cierre,
 datos.total,datos.duracion,g.grupo_id,g.materia
 FROM public.fn_grupos_portal_alumno(p_alumno) g
 JOIN public.examen e ON e.grupo_id=g.grupo_id
 CROSS JOIN LATERAL (
   SELECT count(*) AS total,coalesce(sum(greatest(ep.tiempo_segundos,0)),0) AS duracion
   FROM public.apartado a JOIN public.examen_pregunta ep ON ep.apartado_id=a.id
   WHERE a.examen_id=e.id
 ) datos
 WHERE (p_grupo IS NULL OR g.grupo_id=p_grupo)
 AND g.activo AND e.publicado AND e.plataforma_permitida IN ('web','ambas')
 AND e.fecha_cierre>now()
 ORDER BY e.fecha_apertura,e.id
$fn$;

-- El docente verifica al alumno de SU grupo y solicita; no emite PIN ni se autoautoriza.
CREATE OR REPLACE FUNCTION public.fn_solicitar_recuperacion_pin_docente(p_grupo bigint,p_alumno bigint,p_folio text,p_motivo text)
RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path='' AS $fn$
DECLARE v_docente uuid:=public.app_docente_id(); v_id bigint;
BEGIN
 IF v_docente IS NULL OR NOT EXISTS(SELECT 1 FROM public.alumno_grupo ag JOIN public.grupo g ON g.id=ag.grupo_id
   WHERE ag.grupo_id=p_grupo AND ag.alumno_id=p_alumno AND g.docente_id=v_docente)
 THEN RAISE EXCEPTION 'Alumno no disponible' USING ERRCODE='42501'; END IF;
 IF length(btrim(coalesce(p_motivo,''))) NOT BETWEEN 10 AND 1000 OR p_folio IS NULL
 THEN RAISE EXCEPTION 'Datos inválidos' USING ERRCODE='P1003'; END IF;
 PERFORM pg_advisory_xact_lock(hashtextextended('pin-recuperacion:'||p_alumno::text,0));
 IF EXISTS(SELECT 1 FROM public.recuperacion_pin WHERE alumno_id=p_alumno AND autorizado_en IS NULL)
 THEN RAISE EXCEPTION 'Ya existe una solicitud pendiente' USING ERRCODE='P1003'; END IF;
 INSERT INTO public.recuperacion_pin(alumno_id,folio_caso,referencia_identidad,referencia_canal,motivo,solicitado_por)
 VALUES(p_alumno,p_folio,'Identidad verificada presencialmente por el docente; grupo '||p_grupo::text||'; registro '||p_alumno::text,
 'Entrega presencial al alumno por el responsable autorizado',btrim(p_motivo),v_docente) RETURNING id INTO v_id;
 RETURN v_id;
END; $fn$;

CREATE OR REPLACE FUNCTION public.fn_listar_recuperaciones_pin()
RETURNS jsonb LANGUAGE sql STABLE SECURITY DEFINER SET search_path='' AS $fn$
 SELECT coalesce(jsonb_agg(jsonb_build_object('id',r.id,'folio_caso',r.folio_caso,'alumno_id',r.alumno_id,
 'nombre',a.nombre,'motivo',r.motivo,'referencia_identidad',r.referencia_identidad,'referencia_canal',r.referencia_canal,
 'solicitado_en',r.solicitado_en,'autorizado_en',r.autorizado_en,
 'puede_autorizar',r.autorizado_en IS NULL AND r.solicitado_por<>public.app_docente_id()
 AND EXISTS(SELECT 1 FROM public.operador_soporte o WHERE o.usuario_id=public.app_docente_id() AND o.activo AND o.funcion='autorizador'))
 ORDER BY r.solicitado_en DESC,r.id DESC),'[]'::jsonb)
 FROM public.recuperacion_pin r JOIN public.alumno a ON a.id=r.alumno_id
 WHERE r.solicitado_por=public.app_docente_id() OR EXISTS(SELECT 1 FROM public.operador_soporte o
 WHERE o.usuario_id=public.app_docente_id() AND o.activo AND o.funcion='autorizador')
$fn$;

REVOKE ALL ON FUNCTION public.fn_grupos_portal_alumno(bigint),public.fn_actividades_portal_alumno(bigint,bigint),
 public.fn_solicitar_recuperacion_pin_docente(bigint,bigint,text,text),public.fn_listar_recuperaciones_pin() FROM PUBLIC,anon,authenticated;
GRANT EXECUTE ON FUNCTION public.fn_grupos_portal_alumno(bigint),public.fn_actividades_portal_alumno(bigint,bigint),
 public.fn_solicitar_recuperacion_pin_docente(bigint,bigint,text,text),public.fn_listar_recuperaciones_pin() TO laravel_app;


-- Panel móvil: mismo perfil, todas sus inscripciones y actividades.
CREATE OR REPLACE FUNCTION public.fn_panel_alumno_movil(p_folio text, p_codigo_hash text)
RETURNS jsonb
LANGUAGE plpgsql SECURITY DEFINER SET search_path = ''
AS $fn$
DECLARE
    v_alumno bigint;
    v_grupo bigint;
    v_nombre varchar;
    v_materia varchar;
    v_activo boolean;
    v_grupos jsonb;
    v_examenes jsonb;
    v_entregas jsonb := '[]'::jsonb;
    v_resultado jsonb;
    v_intento record;
BEGIN
    SELECT c.alumno_id INTO v_alumno
    FROM public.credencial_alumno c
    WHERE c.codigo_hash = p_codigo_hash AND c.revocado_en IS NULL;

    IF v_alumno IS NULL THEN
        RAISE EXCEPTION 'CREDENCIAL_NO_VALIDA' USING ERRCODE = 'P1004';
    END IF;

    SELECT g.id, g.materia, a.nombre, g.activo INTO v_grupo, v_materia, v_nombre, v_activo
    FROM public.alumno_grupo ag
    JOIN public.grupo g ON g.id = ag.grupo_id
    JOIN public.alumno a ON a.id = ag.alumno_id
    WHERE ag.alumno_id = v_alumno
      AND g.folio_codigo = pg_catalog.upper(pg_catalog.btrim(p_folio));

    IF v_grupo IS NULL THEN
        RAISE EXCEPTION 'GRUPO_NO_DISPONIBLE' USING ERRCODE = 'P1002';
    END IF;

    SELECT coalesce(jsonb_agg(jsonb_build_object(
        'id', g.id, 'materia', g.materia, 'folio_codigo', g.folio_codigo,
        'activo', g.activo, 'docente', d.nombre
    ) ORDER BY g.id), '[]'::jsonb) INTO v_grupos
    FROM public.alumno_grupo ag
    JOIN public.grupo g ON g.id = ag.grupo_id
    JOIN public.docente d ON d.id = g.docente_id
    WHERE ag.alumno_id = v_alumno;

    SELECT coalesce(jsonb_agg(jsonb_build_object(
        'id', e.id, 'nombre', e.nombre, 'materia', g.materia, 'grupo_id',g.id,'folio_codigo',g.folio_codigo,
        'fecha_apertura', e.fecha_apertura, 'fecha_cierre', e.fecha_cierre,
        'total_preguntas', datos.total, 'duracion_segundos', datos.duracion,
        'estado', CASE
            WHEN EXISTS (SELECT 1 FROM public.intento_examen i
                         WHERE i.examen_id = e.id AND i.alumno_id = v_alumno AND i.estado = 'finalizado')
                THEN 'completado'
            WHEN NOT g.activo OR e.fecha_cierre <= now() THEN 'cerrado'
            WHEN e.fecha_apertura > now() THEN 'proximamente'
            ELSE 'disponible' END
    ) ORDER BY e.fecha_apertura, e.id), '[]'::jsonb) INTO v_examenes
    FROM public.examen e
    JOIN public.grupo g ON g.id=e.grupo_id
    JOIN public.alumno_grupo ag ON ag.grupo_id=g.id AND ag.alumno_id=v_alumno
    CROSS JOIN LATERAL (
        SELECT count(*) AS total, coalesce(sum(ep.tiempo_segundos), 0) AS duracion
        FROM public.apartado a
        JOIN public.examen_pregunta ep ON ep.apartado_id = a.id
        WHERE a.examen_id = e.id
    ) datos
    WHERE e.publicado
      AND e.plataforma_permitida IN ('movil', 'ambas');

    FOR v_intento IN
        SELECT i.id, i.token_sesion, i.fecha_entrega, e.nombre, e.escala, e.resultado_visible,g.id AS grupo_id,g.materia
        FROM public.intento_examen i
        JOIN public.examen e ON e.id = i.examen_id
        JOIN public.grupo g ON g.id=e.grupo_id
        JOIN public.alumno_grupo ag ON ag.grupo_id=g.id AND ag.alumno_id=i.alumno_id
        WHERE i.alumno_id = v_alumno AND i.estado = 'finalizado'
        ORDER BY i.fecha_entrega DESC NULLS LAST, i.id DESC
    LOOP
        v_resultado := NULL;
        IF v_intento.resultado_visible <> 'oculto' THEN
            BEGIN
                v_resultado := public.fn_resultado_alumno(v_intento.token_sesion);
            EXCEPTION WHEN SQLSTATE 'P0001' THEN
                v_resultado := NULL;
            END;
        END IF;
        v_entregas := v_entregas || jsonb_build_array(jsonb_build_object(
            'id', v_intento.id, 'nombre', v_intento.nombre, 'materia', v_intento.materia, 'grupo_id',v_intento.grupo_id,'token_sesion',v_intento.token_sesion,
            'fecha_entrega', v_intento.fecha_entrega, 'escala', v_intento.escala,
            'estado', CASE WHEN v_intento.resultado_visible = 'oculto' THEN 'sin_publicar'
                           WHEN v_resultado IS NULL THEN 'en_revision'
                           ELSE v_resultado->>'estado' END,
            'calificacion', v_resultado->'calificacion'
        ));
    END LOOP;

    RETURN jsonb_build_object(
        'alumno', jsonb_build_object('id', v_alumno, 'nombre', v_nombre, 'grupo_id', v_grupo),
        'grupos', v_grupos, 'examenes', v_examenes, 'entregas', v_entregas
    );
END;
$fn$;

REVOKE ALL ON FUNCTION public.fn_panel_alumno_movil(text, text) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.fn_panel_alumno_movil(text, text) TO laravel_app;

COMMIT;
SELECT to_regprocedure('public.fn_grupos_portal_alumno(bigint)') IS NOT NULL AS grupos_persistentes,
 to_regprocedure('public.fn_solicitar_recuperacion_pin_docente(bigint,bigint,text,text)') IS NOT NULL AS recuperacion_docente;
