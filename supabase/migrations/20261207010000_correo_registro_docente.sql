-- Serializa las altas web/API de la misma dirección antes de contactar a Auth.
-- El rol de Laravel recibe únicamente una respuesta booleana.
CREATE OR REPLACE FUNCTION public.fn_correo_registrado_para_alta(p_correo text)
RETURNS boolean
LANGUAGE plpgsql VOLATILE STRICT SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    v_correo text := lower(btrim(p_correo));
BEGIN
    PERFORM pg_advisory_xact_lock(hashtextextended('bbb-registro:' || v_correo, 0));
    RETURN EXISTS (
        SELECT 1 FROM auth.users
        WHERE lower(email) = v_correo AND deleted_at IS NULL
    );
END;
$$;

REVOKE ALL ON FUNCTION public.fn_correo_registrado_para_alta(text) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.fn_correo_registrado_para_alta(text) TO laravel_app;
