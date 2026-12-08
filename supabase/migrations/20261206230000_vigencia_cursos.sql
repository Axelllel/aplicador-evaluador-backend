BEGIN;

-- El instante de corte es la medianoche posterior al último día del curso, en la
-- zona del docente. NULL conserva la vigencia indefinida de los grupos existentes.
ALTER TABLE public.grupo ADD COLUMN IF NOT EXISTS vence_en timestamptz;
CREATE OR REPLACE VIEW public.grupo_con_vigencia WITH (security_invoker = true) AS
    SELECT id, docente_id, materia, folio_codigo, vence_en,
           activo AND (vence_en IS NULL OR statement_timestamp() < vence_en) AS activo
      FROM public.grupo;
REVOKE ALL ON public.grupo_con_vigencia FROM PUBLIC, anon, authenticated;
GRANT SELECT, UPDATE (vence_en) ON public.grupo_con_vigencia TO laravel_app;

-- Estas RPC ya comprueban "activo". Cambiar solo su relación de lectura conserva
-- firmas, permisos y versiones del cálculo de notas. La vista sigue bloqueando las
-- filas de grupo cuando la función original usa FOR UPDATE o FOR KEY SHARE.
-- Las rutas de reingreso comprueban primero el PIN y el intento existente. Ambas
-- delegan las altas en fn_iniciar_intento; así se puede reanudar un intento abierto
-- hasta su plazo original sin abrir otro después del cierre del curso.
DO $vigencia$
DECLARE
    firma text;
    funcion regprocedure;
    definicion text;
    actualizada text;
BEGIN
    FOREACH firma IN ARRAY ARRAY[
        'fn_validar_folio_grupo(text)',
        'fn_crear_alumno_con_pin(text,text,text)',
        'fn_ingresar_alumno_con_pin(text,text)',
        'fn_unirse_otro_grupo(text,bigint)',
        'fn_autenticar_alumno_pin(text)',
        'fn_grupos_portal_alumno(bigint)',
        'fn_iniciar_intento(bigint,bigint,text)',
        'fn_comprobar_inscripcion_intento()',
        'fn_confirmar_pago_simulado(uuid,integer,integer,integer,text,jsonb)'
    ] LOOP
        funcion := to_regprocedure('public.' || firma);
        IF funcion IS NULL THEN
            CONTINUE; -- Algunos entornos solo instalan las RPC de su módulo.
        END IF;
        definicion := pg_get_functiondef(funcion);
        actualizada := regexp_replace(definicion, '\m(FROM|JOIN)(\s+)public\.grupo\M',
                                                  '\1\2public.grupo_con_vigencia', 'gi');
        IF actualizada <> definicion THEN
            EXECUTE actualizada;
        END IF;
    END LOOP;
END;
$vigencia$;

COMMIT;
