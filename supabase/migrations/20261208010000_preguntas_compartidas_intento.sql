-- Las preguntas del banco compartido se autorizan por su asignación al examen
-- del intento, no por la identidad de su autor.
BEGIN;

DO $migracion$
DECLARE
    firma regprocedure;
    definicion text;
    actualizada text;
BEGIN
    FOREACH firma IN ARRAY ARRAY[
        'public.fn_tiempo_intento(uuid,bigint)'::regprocedure,
        'public.fn_registrar_respuesta(uuid,bigint,text)'::regprocedure
    ] LOOP
        definicion := pg_get_functiondef(firma);
        actualizada := regexp_replace(
            definicion,
            '\s+AND\s+p\.docente_id\s*=\s*g\.docente_id\M',
            '',
            'gi'
        );

        IF actualizada <> definicion THEN
            EXECUTE actualizada;
        END IF;
    END LOOP;
END;
$migracion$;

COMMIT;
