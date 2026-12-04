BEGIN;

-- Si el cliente omite el folio, el examen determina el grupo.
CREATE OR REPLACE FUNCTION public.fn_iniciar_intento_movil(
    p_folio text, p_codigo_hash text, p_examen_id bigint
)
RETURNS TABLE (intento_id bigint, token_sesion uuid, fecha_inicio timestamptz, reanudado boolean)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = ''
AS $fn$
DECLARE
    v_alumno bigint;
    v_intento public.intento_examen%ROWTYPE;
    v_existente boolean;
BEGIN
    SELECT c.alumno_id INTO v_alumno
    FROM public.credencial_alumno c
    WHERE c.codigo_hash = p_codigo_hash AND c.revocado_en IS NULL;

    IF v_alumno IS NULL THEN
        RAISE EXCEPTION 'CREDENCIAL_NO_VALIDA' USING ERRCODE = 'P1004';
    END IF;

    -- Se comparte el bloqueo con fn_iniciar_intento: reintentos de red y otras
    -- plataformas no crean intentos duplicados ni reinician la fecha original.
    PERFORM pg_catalog.pg_advisory_xact_lock(
        pg_catalog.hashtextextended(p_examen_id::text || ':' || v_alumno::text, 0)
    );

    IF NOT EXISTS (
        SELECT 1 FROM public.examen e
        JOIN public.grupo g ON g.id = e.grupo_id
        JOIN public.alumno_grupo ag ON ag.grupo_id = g.id AND ag.alumno_id = v_alumno
        JOIN public.docente d ON d.id = g.docente_id
        WHERE e.id = p_examen_id
          AND (p_folio IS NULL OR g.folio_codigo = pg_catalog.upper(pg_catalog.btrim(p_folio)))
          AND e.publicado AND g.activo
          AND e.plataforma_permitida IN ('movil', 'ambas')
          AND CURRENT_TIMESTAMP BETWEEN e.fecha_apertura AND e.fecha_cierre
          AND d.estado_pago = 'activo'
          AND EXISTS (
              SELECT 1 FROM public.pago pa
              WHERE pa.docente_id = d.id AND pa.paquete_id = d.paquete_id
                AND pa.estado = 'confirmado'
                AND CURRENT_TIMESTAMP >= pa.fecha_inicio_vigencia
                AND CURRENT_TIMESTAMP < pa.fecha_fin_vigencia
          )
    ) THEN
        RAISE EXCEPTION 'EXAMEN_NO_DISPONIBLE' USING ERRCODE = 'P1002';
    END IF;

    SELECT i.* INTO v_intento
    FROM public.intento_examen i
    WHERE i.examen_id = p_examen_id AND i.alumno_id = v_alumno
    FOR UPDATE;

    v_existente := FOUND;
    -- Revalidar el PIN después de bloquear el intento, con orden compatible con recuperación.
    PERFORM 1 FROM public.credencial_alumno c WHERE c.alumno_id=v_alumno AND c.codigo_hash=p_codigo_hash AND c.revocado_en IS NULL FOR SHARE;
    IF NOT FOUND THEN RAISE EXCEPTION 'CREDENCIAL_NO_VALIDA' USING ERRCODE='P1004'; END IF;
    IF v_existente THEN
        IF v_intento.estado <> 'en_progreso' THEN
            RAISE EXCEPTION 'INTENTO_CERRADO' USING ERRCODE = 'P1006';
        END IF;
        RETURN QUERY SELECT v_intento.id, v_intento.token_sesion, v_intento.fecha_inicio, true;
    ELSE
        RETURN QUERY
        SELECT i.intento_id, i.token_sesion, i.fecha_inicio, false
        FROM public.fn_iniciar_intento(p_examen_id, v_alumno, 'movil') i;
    END IF;
END;
$fn$;

-- El panel completo funciona con el PIN incluso antes de unirse a un grupo.
CREATE OR REPLACE FUNCTION public.fn_panel_alumno_movil(p_folio text, p_codigo_hash text)
RETURNS jsonb
LANGUAGE plpgsql SECURITY DEFINER SET search_path = ''
AS $fn$
DECLARE
    v_alumno bigint;
    v_grupo bigint;
    v_nombre varchar;
    v_grupos jsonb;
    v_examenes jsonb;
    v_entregas jsonb := '[]'::jsonb;
    v_resultado jsonb;
    v_intento record;
BEGIN
    SELECT c.alumno_id INTO v_alumno
    FROM public.credencial_alumno c
    WHERE c.codigo_hash = p_codigo_hash AND c.revocado_en IS NULL
    FOR SHARE OF c;

    IF v_alumno IS NULL THEN
        RAISE EXCEPTION 'CREDENCIAL_NO_VALIDA' USING ERRCODE = 'P1004';
    END IF;

    SELECT g.id INTO v_grupo
    FROM public.alumno_grupo ag
    JOIN public.grupo g ON g.id = ag.grupo_id
    WHERE ag.alumno_id = v_alumno
      AND (p_folio IS NULL OR g.folio_codigo = pg_catalog.upper(pg_catalog.btrim(p_folio)))
    ORDER BY g.activo DESC, g.id
    LIMIT 1;

    IF p_folio IS NOT NULL AND v_grupo IS NULL THEN
        RAISE EXCEPTION 'GRUPO_NO_DISPONIBLE' USING ERRCODE = 'P1002';
    END IF;

    SELECT a.nombre INTO v_nombre FROM public.alumno a WHERE a.id = v_alumno;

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

REVOKE ALL ON FUNCTION public.fn_iniciar_intento_movil(text, text, bigint),
    public.fn_panel_alumno_movil(text, text) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.fn_iniciar_intento_movil(text, text, bigint),
    public.fn_panel_alumno_movil(text, text) TO laravel_app;

COMMIT;

SELECT
    position('p_folio IS NULL' IN pg_get_functiondef('public.fn_iniciar_intento_movil(text,text,bigint)'::regprocedure)) > 0 AS intento_sin_folio,
    position('p_folio IS NULL' IN pg_get_functiondef('public.fn_panel_alumno_movil(text,text)'::regprocedure)) > 0 AS panel_sin_folio;
