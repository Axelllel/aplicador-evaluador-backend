-- BigBitByte: banco común de consulta y generación reanudable de exámenes.
-- Requiere las migraciones vigentes de estructura, RLS y asistencia_ia_groq.
-- No comparte alumnos, grupos, resultados ni identidades de otros docentes.
BEGIN;

DROP POLICY IF EXISTS bbb_pregunta_docente ON public.pregunta;
DROP POLICY IF EXISTS bbb_pregunta_consulta_comun ON public.pregunta;
CREATE POLICY bbb_pregunta_consulta_comun ON public.pregunta FOR SELECT TO laravel_app
USING (EXISTS (SELECT 1 FROM public.docente d WHERE d.id = (SELECT public.app_docente_id())));
DROP POLICY IF EXISTS bbb_pregunta_insert_propia ON public.pregunta;
CREATE POLICY bbb_pregunta_insert_propia ON public.pregunta FOR INSERT TO laravel_app
WITH CHECK (docente_id = (SELECT public.app_docente_id()));
DROP POLICY IF EXISTS bbb_pregunta_update_propia ON public.pregunta;
CREATE POLICY bbb_pregunta_update_propia ON public.pregunta FOR UPDATE TO laravel_app
USING (docente_id = (SELECT public.app_docente_id())) WITH CHECK (docente_id = (SELECT public.app_docente_id()));
DROP POLICY IF EXISTS bbb_pregunta_delete_propia ON public.pregunta;
CREATE POLICY bbb_pregunta_delete_propia ON public.pregunta FOR DELETE TO laravel_app
USING (docente_id = (SELECT public.app_docente_id()));

-- La asignación pertenece al dueño del examen; la pregunta puede ser de cualquier autor.
DROP POLICY IF EXISTS bbb_examen_pregunta_docente ON public.examen_pregunta;
CREATE POLICY bbb_examen_pregunta_docente ON public.examen_pregunta FOR ALL TO laravel_app
USING (EXISTS (
    SELECT 1 FROM public.apartado a JOIN public.examen e ON e.id=a.examen_id
    JOIN public.grupo g ON g.id=e.grupo_id
    WHERE a.id=examen_pregunta.apartado_id AND g.docente_id=(SELECT public.app_docente_id())
))
WITH CHECK (EXISTS (
    SELECT 1 FROM public.apartado a JOIN public.examen e ON e.id=a.examen_id
    JOIN public.grupo g ON g.id=e.grupo_id JOIN public.pregunta p ON p.id=examen_pregunta.pregunta_id
    WHERE a.id=examen_pregunta.apartado_id AND g.docente_id=(SELECT public.app_docente_id())
));

CREATE INDEX IF NOT EXISTS examen_pregunta_banco_idx ON public.examen_pregunta(pregunta_id);

-- Solo revela si se utiliza; no revela quién la utiliza ni sus exámenes.
CREATE OR REPLACE FUNCTION public.fn_pregunta_banco_en_uso(p_id bigint)
RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER SET search_path = '' AS $fn$
    SELECT public.app_docente_id() IS NOT NULL
       AND EXISTS (SELECT 1 FROM public.examen_pregunta ep WHERE ep.pregunta_id = p_id);
$fn$;
REVOKE ALL ON FUNCTION public.fn_pregunta_banco_en_uso(bigint) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.fn_pregunta_banco_en_uso(bigint) TO laravel_app;

-- Protege preguntas utilizadas en cualquier examen, incluso de otro docente.
CREATE OR REPLACE FUNCTION public.fn_proteger_pregunta_compartida()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = '' AS $fn$
BEGIN
    IF public.app_docente_id() IS NOT NULL AND EXISTS (
        SELECT 1 FROM public.examen_pregunta ep WHERE ep.pregunta_id = OLD.id
    ) THEN
        RAISE EXCEPTION 'PREGUNTA_EN_USO' USING ERRCODE = 'P2101';
    END IF;
    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END;
$fn$;
REVOKE ALL ON FUNCTION public.fn_proteger_pregunta_compartida() FROM PUBLIC, anon, authenticated, laravel_app;
DROP TRIGGER IF EXISTS proteger_pregunta_compartida ON public.pregunta;
CREATE TRIGGER proteger_pregunta_compartida BEFORE UPDATE OR DELETE ON public.pregunta
FOR EACH ROW EXECUTE FUNCTION public.fn_proteger_pregunta_compartida();

-- Serializa la asignación con la edición del autor y toma la referencia vigente.
CREATE OR REPLACE FUNCTION public.fn_snapshot_pregunta_compartida()
RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = '' AS $fn$
DECLARE v_tipo text;
BEGIN
    IF public.app_docente_id() IS NOT NULL THEN
        SELECT p.respuesta_modelo, p.tipo::text INTO NEW.respuesta_modelo_snapshot, v_tipo
        FROM public.pregunta p WHERE p.id = NEW.pregunta_id FOR SHARE;
        IF NOT FOUND OR NOT EXISTS (SELECT 1 FROM public.apartado a WHERE a.id=NEW.apartado_id AND a.tipo::text=v_tipo) THEN
            RAISE EXCEPTION 'PREGUNTA_CAMBIO_DE_TIPO' USING ERRCODE='P2102';
        END IF;
    END IF;
    RETURN NEW;
END;
$fn$;
REVOKE ALL ON FUNCTION public.fn_snapshot_pregunta_compartida() FROM PUBLIC, anon, authenticated, laravel_app;
DROP TRIGGER IF EXISTS snapshot_pregunta_compartida ON public.examen_pregunta;
CREATE TRIGGER snapshot_pregunta_compartida BEFORE INSERT ON public.examen_pregunta
FOR EACH ROW EXECUTE FUNCTION public.fn_snapshot_pregunta_compartida();

CREATE TABLE IF NOT EXISTS public.generacion_examen_ia (
    examen_id bigint PRIMARY KEY REFERENCES public.examen(id) ON DELETE CASCADE,
    docente_id uuid NOT NULL REFERENCES public.docente(id),
    especificacion jsonb NOT NULL,
    lotes jsonb NOT NULL,
    paso integer NOT NULL DEFAULT 0 CHECK (paso >= 0),
    creadas integer NOT NULL DEFAULT 0 CHECK (creadas BETWEEN 0 AND 200),
    estado text NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente','procesando','completo','fallido','cancelado')),
    reserva uuid,
    reservado_en timestamptz,
    actualizado_en timestamptz NOT NULL DEFAULT now()
);
ALTER TABLE public.generacion_examen_ia ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.generacion_examen_ia FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT, UPDATE, DELETE ON public.generacion_examen_ia TO laravel_app;
DROP POLICY IF EXISTS bbb_generacion_examen_propia ON public.generacion_examen_ia;
CREATE POLICY bbb_generacion_examen_propia ON public.generacion_examen_ia FOR ALL TO laravel_app
USING (docente_id = (SELECT public.app_docente_id()))
WITH CHECK (docente_id = (SELECT public.app_docente_id()) AND EXISTS (
    SELECT 1 FROM public.examen e JOIN public.grupo g ON g.id = e.grupo_id
    WHERE e.id = examen_id AND g.docente_id = (SELECT public.app_docente_id())
));
COMMIT;

SELECT to_regclass('public.generacion_examen_ia') IS NOT NULL AS generacion_examen_ia,
       to_regprocedure('public.fn_pregunta_banco_en_uso(bigint)') IS NOT NULL AS banco_compartido,
       EXISTS (SELECT 1 FROM pg_policies WHERE schemaname='public' AND tablename='pregunta'
               AND policyname='bbb_pregunta_update_propia') AS edicion_solo_autor;
