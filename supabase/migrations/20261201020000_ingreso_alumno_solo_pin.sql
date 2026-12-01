BEGIN;

-- El PIN identifica el perfil; el folio se utiliza únicamente para inscribirse.
-- No modifica tablas ni permite autenticar por nombre o identificadores del cliente.
CREATE OR REPLACE FUNCTION public.fn_autenticar_alumno_pin(p_hash text)
RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path='' AS $fn$
DECLARE v_alumno bigint; v_nombre varchar; v_version bigint; v_grupos jsonb; v_grupo jsonb;
BEGIN
 SELECT c.alumno_id,a.nombre,c.version INTO v_alumno,v_nombre,v_version
 FROM public.credencial_alumno c JOIN public.alumno a ON a.id=c.alumno_id
 WHERE c.codigo_hash=p_hash AND c.revocado_en IS NULL FOR SHARE OF c;
 IF v_alumno IS NULL THEN
   RAISE EXCEPTION 'CREDENCIAL_NO_VALIDA' USING ERRCODE='P1004';
 END IF;
 SELECT coalesce(jsonb_agg(jsonb_build_object('grupo_id',g.id,'materia',g.materia,
   'folio_codigo',g.folio_codigo,'activo',g.activo,'docente',d.nombre)
   ORDER BY g.activo DESC,g.id),'[]'::jsonb) INTO v_grupos
 FROM public.alumno_grupo ag JOIN public.grupo g ON g.id=ag.grupo_id
 JOIN public.docente d ON d.id=g.docente_id WHERE ag.alumno_id=v_alumno;
 v_grupo:=v_grupos->0;
 RETURN jsonb_build_object('alumno_id',v_alumno,'nombre',v_nombre,'credencial_version',v_version,
   'grupo_id',v_grupo->'grupo_id','materia',v_grupo->>'materia','folio_codigo',v_grupo->>'folio_codigo',
   'grupos',v_grupos,'requiere_grupo',jsonb_array_length(v_grupos)=0);
END;
$fn$;
REVOKE ALL ON FUNCTION public.fn_autenticar_alumno_pin(text) FROM PUBLIC,anon,authenticated;
GRANT EXECUTE ON FUNCTION public.fn_autenticar_alumno_pin(text) TO laravel_app;

COMMIT;
SELECT to_regprocedure('public.fn_autenticar_alumno_pin(text)') IS NOT NULL AS ingreso_solo_pin;
