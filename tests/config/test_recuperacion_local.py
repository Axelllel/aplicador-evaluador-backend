"""Comprueba el contrato local de Sail, Laravel y Supabase con la biblioteca estándar."""

import tomllib
import unittest
from pathlib import Path
from urllib.parse import urlsplit


RAIZ = Path(__file__).resolve().parents[2]
ORIGEN = "http://localhost:8000"
RUTA = "/restablecer-contrasena"


class RecuperacionLocalTest(unittest.TestCase):
    def test_sail_publica_el_puerto_del_origen_de_laravel(self):
        variables = dict(
            linea.split("=", 1)
            for linea in (RAIZ / ".env.example").read_text().splitlines()
            if linea.strip() and not linea.lstrip().startswith("#") and "=" in linea
        )
        self.assertEqual(variables.get("APP_URL"), ORIGEN)
        self.assertEqual(variables.get("APP_PORT"), str(urlsplit(ORIGEN).port))
        retorno = variables.get("SUPABASE_PASSWORD_RESET_URL", ORIGEN + RUTA)
        self.assertEqual(retorno, ORIGEN + RUTA)

    def test_supabase_admite_las_dos_rutas_locales_de_recuperacion(self):
        with (RAIZ / "supabase/config.toml").open("rb") as archivo:
            auth = tomllib.load(archivo)["auth"]
        self.assertEqual(auth["site_url"], ORIGEN)
        self.assertCountEqual(
            auth["additional_redirect_urls"],
            [ORIGEN + RUTA, "http://127.0.0.1:8000" + RUTA],
        )


if __name__ == "__main__":
    unittest.main()
