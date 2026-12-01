BEGIN;

-- El resumen y el desglose respetan la misma publicación de resultados.
-- No expone respuestas modelo ni notas privadas de la revisión del docente.
CREATE OR REPLACE FUNCTION public.fn_revision_portal_alumno(p_token uuid)
RETURNS jsonb LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = ''
AS $fn$
DECLARE
    v_intento bigint;
    v_examen bigint;
    v_nombre text;
    v_entrega timestamptz;
    v_nota jsonb;
    v_preguntas jsonb;
    v_total integer;
    v_revisadas integer;
BEGIN
    SELECT i.id, e.id, e.nombre, i.fecha_entrega
    INTO v_intento, v_examen, v_nombre, v_entrega
    FROM public.intento_examen i
    JOIN public.examen e ON e.id = i.examen_id
    WHERE i.token_sesion = p_token AND i.estado = 'finalizado';

    IF v_intento IS NULL THEN
        RAISE EXCEPTION 'Intento no disponible' USING ERRCODE = 'P0001';
    END IF;

    BEGIN
        v_nota := public.fn_resultado_alumno(p_token);
    EXCEPTION WHEN SQLSTATE 'P0001' THEN
        v_nota := NULL;
    END;

    SELECT count(*),
           count(*) FILTER (WHERE r.id IS NULL OR r.calificacion_final IS NOT NULL),
           coalesce(jsonb_agg(
               jsonb_build_object('examen_pregunta_id', ep.id, 'tipo', p.tipo, 'enunciado', p.enunciado)
               || CASE WHEN v_nota IS NOT NULL THEN
                   jsonb_build_object(
                       'respondida', r.id IS NOT NULL,
                       'respuesta_texto', r.respuesta_texto,
                       'ponderacion', ep.ponderacion,
                       'conceptos', CASE WHEN p.tipo = 'relacion_columnas' THEN (
                           SELECT coalesce(jsonb_agg(par->>'izquierda' ORDER BY posicion), '[]'::jsonb)
                           FROM jsonb_array_elements(p.opciones) WITH ORDINALITY AS pares(par, posicion)
                       ) ELSE '[]'::jsonb END,
                       'puntaje', CASE
                           WHEN r.id IS NULL THEN 0
                           WHEN r.calificacion_final IS NOT NULL THEN r.calificacion_final
                           WHEN v_nota->>'estado' = 'aproximado' AND r.retroalimentacion_ia->>'huella_contenido' =
                               md5(jsonb_build_array(p.tipo,p.enunciado,ep.respuesta_modelo_snapshot,r.respuesta_texto)::text)
                           THEN r.puntaje_ia
                           ELSE NULL END,
                       'estado_calificacion', CASE WHEN r.id IS NULL OR r.calificacion_final IS NOT NULL THEN 'final' ELSE 'provisional' END
                   )
                   ELSE '{}'::jsonb END
               ORDER BY CASE WHEN e.orden = 'aleatorio' THEN md5(ep.id::text || p_token::text)
                             ELSE lpad(ep.id::text, 20, '0') END
           ), '[]'::jsonb)
    INTO v_total, v_revisadas, v_preguntas
    FROM public.apartado a
    JOIN public.examen e ON e.id = a.examen_id
    JOIN public.examen_pregunta ep ON ep.apartado_id = a.id
    JOIN public.pregunta p ON p.id = ep.pregunta_id
    LEFT JOIN public.respuesta_alumno r ON r.intento_id = v_intento AND r.examen_pregunta_id = ep.id
    WHERE a.examen_id = v_examen;

    RETURN coalesce(v_nota, jsonb_build_object('estado', 'pendiente'))
        || jsonb_build_object('intento_id', v_intento, 'nombre', v_nombre, 'fecha_entrega', v_entrega,
             'preguntas', v_preguntas, 'total_preguntas', v_total, 'calificadas', v_revisadas,
             'detalle_disponible', v_nota IS NOT NULL);
END;
$fn$;

REVOKE ALL ON FUNCTION public.fn_revision_portal_alumno(uuid) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.fn_revision_portal_alumno(uuid) TO laravel_app;

COMMIT;

SELECT position('respuesta_texto' in pg_get_functiondef('public.fn_revision_portal_alumno(uuid)'::regprocedure)) > 0 AS detalle_resultados_alumno;
