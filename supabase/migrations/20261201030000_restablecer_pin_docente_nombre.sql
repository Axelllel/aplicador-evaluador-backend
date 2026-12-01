BEGIN;

-- El docente autenticado confirma el nombre de un alumno inscrito en SU grupo.
-- El nombre confirma el registro seleccionado; nunca sustituye la sesión del docente.
CREATE OR REPLACE FUNCTION public.fn_restablecer_pin_docente(p_grupo bigint,p_alumno bigint,p_nombre text,p_hash text)
RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path='' AS $fn$
DECLARE v_actor uuid:=nullif(current_setting('app.docente_id',true),'')::uuid;
 v_nombre text; v_version bigint;
BEGIN
 SELECT a.nombre INTO v_nombre FROM public.alumno a
 JOIN public.alumno_grupo ag ON ag.alumno_id=a.id JOIN public.grupo g ON g.id=ag.grupo_id
 WHERE a.id=p_alumno AND g.id=p_grupo AND g.docente_id=v_actor
 FOR SHARE OF a,ag,g;
 IF v_nombre IS NULL THEN RAISE EXCEPTION 'Alumno no disponible' USING ERRCODE='42501'; END IF;
 IF lower(regexp_replace(btrim(coalesce(p_nombre,'')),'[[:space:]]+',' ','g'))
    <>lower(regexp_replace(btrim(v_nombre),'[[:space:]]+',' ','g'))
 THEN RAISE EXCEPTION 'El nombre no coincide' USING ERRCODE='P1003'; END IF;
 IF p_hash IS NULL OR p_hash !~ '^[0-9a-f]{64}$'
 THEN RAISE EXCEPTION 'Código inválido' USING ERRCODE='22023'; END IF;
 -- Mismo orden que el guardado de respuestas y la recuperación existente.
 PERFORM 1 FROM public.intento_examen WHERE alumno_id=p_alumno ORDER BY id FOR UPDATE;
 SELECT version INTO v_version FROM public.credencial_alumno WHERE alumno_id=p_alumno FOR UPDATE;
 IF FOUND THEN
   INSERT INTO public.evento_credencial_alumno(alumno_id,tipo,operador_id) VALUES(p_alumno,'revocacion',v_actor);
   UPDATE public.credencial_alumno SET codigo_hash=p_hash,version=version+1,
     actualizado_en=clock_timestamp(),revocado_en=NULL WHERE alumno_id=p_alumno;
 ELSE
   INSERT INTO public.credencial_alumno(alumno_id,codigo_hash,version) VALUES(p_alumno,p_hash,2);
 END IF;
 UPDATE public.intento_examen SET token_sesion=gen_random_uuid() WHERE alumno_id=p_alumno;
 INSERT INTO public.evento_credencial_alumno(alumno_id,tipo,operador_id) VALUES(p_alumno,'emision',v_actor);
 RETURN p_alumno;
END;
$fn$;
REVOKE ALL ON FUNCTION public.fn_restablecer_pin_docente(bigint,bigint,text,text) FROM PUBLIC,anon,authenticated;
GRANT EXECUTE ON FUNCTION public.fn_restablecer_pin_docente(bigint,bigint,text,text) TO laravel_app;

-- Una solicitud antigua de soporte no puede invalidar un PIN recién restablecido por su docente.
-- Los registros anteriores se conservan y el rechazo revierte toda la autorización antigua.
CREATE OR REPLACE FUNCTION public.fn_proteger_recuperacion_pin_anterior()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path='' AS $fn$
BEGIN
 IF OLD.autorizado_en IS NULL AND NEW.autorizado_en IS NOT NULL AND EXISTS(
   SELECT 1 FROM public.evento_credencial_alumno e WHERE e.alumno_id=NEW.alumno_id
   AND e.caso_id IS NULL AND e.tipo='emision' AND e.registrado_en>=NEW.solicitado_en
 ) THEN RAISE EXCEPTION 'Solicitud anterior al último PIN' USING ERRCODE='P1003'; END IF;
 RETURN NEW;
END;
$fn$;
DROP TRIGGER IF EXISTS proteger_recuperacion_pin_anterior ON public.recuperacion_pin;
CREATE TRIGGER proteger_recuperacion_pin_anterior BEFORE UPDATE OF autorizado_en ON public.recuperacion_pin
FOR EACH ROW EXECUTE FUNCTION public.fn_proteger_recuperacion_pin_anterior();
REVOKE ALL ON FUNCTION public.fn_proteger_recuperacion_pin_anterior() FROM PUBLIC,anon,authenticated,laravel_app;

COMMIT;
SELECT to_regprocedure('public.fn_restablecer_pin_docente(bigint,bigint,text,text)') IS NOT NULL AS recuperacion_pin_por_nombre;
