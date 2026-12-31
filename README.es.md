# Gestor Financiero Web

[Português](README.md) · [English](README.en.md)

Control de las finanzas del hogar o de un pequeño negocio, para dos o más personas al mismo tiempo. Hecho en PHP y MariaDB para hosting cPanel, con instalación desde el navegador, sin SSH.

## Qué hace

- Cuentas bancarias, transferencias y movimientos fijos, con el saldo previsto para fin de mes.
- Billeteras de efectivo y de criptomonedas, y cuentas en cualquier moneda oficial, sin mezclar los totales.
- Tarjetas con estado de cuenta, cuotas y límite, y vale de alimentación con depósito mensual.
- Préstamos otorgados y recibidos, e inversiones.
- Vehículos: cargas de combustible, mantenimientos, otros gastos, promedio de consumo, costo por km y recordatorios, vinculados a las cuentas.
- Informes con filtros, exportación en CSV y PDF y resumen para el impuesto de Brasil (IRPF).
- Importación de una planilla mensual de Excel, con vista previa y opción de deshacer.
- Copia automática por espacio (diaria, semanal o mensual), copia manual con contraseña y restauración.
- Panel de administración con la duración de la sesión de los usuarios, hasta 42 días.
- Organizaciones, cada una con sus espacios, personas y auditoría.
- Espacios separados, con roles de administrador, editor y lector.
- Funciona en el celular y se puede instalar en la pantalla de inicio (Android y iPhone).
- Portugués, inglés y español, y ocho temas de color en claro u oscuro, elegidos por cada persona.

## Seguridad

Entrada en dos pasos obligatoria, sesiones guardadas en el servidor, límite de intentos, política de contenido estricta (CSP) y auditoría encadenada, que muestra si algún registro fue modificado o borrado. Ningún dato financiero queda guardado en el dispositivo.

## Instalar

Requisitos: PHP 8.4+, MariaDB 12.3.2+ y HTTPS. El repositorio ya trae las bibliotecas. Instala con el Git de cPanel o con un ZIP (generado con `tools/build.sh`), siguiendo el [manual](MANUAL.es.md#5-instalar).

## Desarrollar

| Carpeta | Contenido |
| --- | --- |
| `app/src` | Reglas y controladores |
| `app/views` | Pantallas |
| `app/textos.php` | Traducciones (portugués, inglés, español) |
| `app/migrations` | Cambios de la base, aplicados en el primer acceso |
| `assets`, `sw.js` | Estilos, scripts, íconos y página sin conexión |
| `tests` | Pruebas de punta a punta |

Para probar, con Docker, Composer y Python 3:

```sh
tools/build.sh && tests/run.sh
```

Las pruebas instalan el ZIP en tres entornos (PHP 8.4 y 8.6 con MariaDB 12.3.2 y PHP 8.5 con MariaDB 10.11) y usan solo datos ficticios.

Las bibliotecas están en `app/vendor`, dentro del repositorio. Para actualizarlas, cambia `composer.lock` con Composer, ejecuta `tools/bibliotecas.sh` e incluye `app/vendor` en el commit.

Para traducir un texto nuevo, escríbelo en portugués dentro de `t()` o `h()` y agrega la línea en `app/textos.php`. `tests/idiomas.php` muestra lo que falta.

Nunca subas al repositorio `app/config/config.php`, planillas ni copias de la base. El `.gitignore` ya los excluye.

Bibliotecas de terceros y sus licencias: [LICENCAS.txt](LICENCAS.txt).

Licencia: [GPL-3.0](LICENSE).

Desarrollado por [Lucas José Bernardi](https://carreira.bernardi.inf.br/).
