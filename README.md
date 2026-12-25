# Subir CSV

Aplicación web en Laravel para que usuarios registrados suban archivos CSV. El archivo se valida, se
guarda con un nombre único y se lee fila por fila, listo para conectar la lógica de negocio que
procese los datos.

[![CI](https://github.com/zemogc/Subir-CSV-/actions/workflows/ci.yml/badge.svg)](https://github.com/zemogc/Subir-CSV-/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-3-06B6D4?logo=tailwindcss&logoColor=white)
![Pruebas](https://img.shields.io/badge/pruebas-58_pasando-2ea44f)

## Funcionalidades

- **Cuentas de usuario** con Laravel Breeze: registro, inicio de sesión, verificación de correo,
  recuperación de contraseña y edición de perfil.
- **Carga de CSV** en `/upload`, solo para usuarios autenticados. Los visitantes se redirigen al
  inicio de sesión.
- **Validación** del archivo: obligatorio, extensión `csv` o `txt` y máximo 2 MB. Los archivos vacíos
  se rechazan.
- **Detección automática** del separador (coma, punto y coma o tabulación) y de los formatos que
  exporta Excel: UTF-8 con BOM, UTF-16 («Texto Unicode»), Windows-1252 (tildes de «CSV delimitado
  por comas») y finales de línea CR de «CSV (Macintosh)». Una primera línea `sep=;` (o `sep=,`,
  `sep=|`…) fija el separador y no se cuenta como cabecera. Las filas vacías se ignoran.
- **Almacenamiento privado** en `storage/app/private/uploads` con un nombre generado por el servidor
  (nunca el del cliente): ningún CSV queda accesible por URL.
- **Mis archivos:** lista paginada con filas y columnas, vista previa de las primeras 50 filas,
  descarga y eliminación. Cada usuario solo ve los suyos (los demás reciben 404).
- **Lectura en streaming** con `fgetcsv`: no carga el archivo completo en memoria.

## Capturas

| Mis archivos | Vista previa |
| --- | --- |
| ![Lista de archivos subidos, con filas, columnas y acciones](docs/archivos.png) | ![Vista previa de las filas de un CSV](docs/vista-previa.png) |

<p align="center"><img src="docs/registro.png" alt="Pantalla de registro" width="480"></p>

_Capturas de la app corriendo en local con un CSV de ejemplo inventado ([`docs/ejemplo.csv`](docs/ejemplo.csv), separador `;`). La interfaz de Breeze viene en inglés por `APP_LOCALE=en` en `.env.example`; los mensajes del módulo de carga están en español._

## Stack

| Capa | Tecnología |
|------|------------|
| Backend | PHP 8.3+, Laravel 13 |
| Autenticación | Laravel Breeze (Blade) |
| Frontend | Tailwind CSS 3, Alpine.js, Vite 5 |
| Base de datos | SQLite por defecto (cualquier motor que soporte Laravel) |
| Pruebas | PHPUnit 12, Laravel Pint |

## Puesta en marcha

Requisitos: PHP 8.3 o superior, Composer y Node.js.

```bash
git clone https://github.com/zemogc/Subir-CSV-.git
cd Subir-CSV-

composer install
cp .env.example .env
php artisan key:generate

touch database/database.sqlite   # en Windows: type nul > database\database.sqlite
php artisan migrate
php artisan storage:link

npm install
npm run build                    # o npm run dev mientras desarrollas

php artisan serve
```

La aplicación queda en `http://localhost:8000`. Crea una cuenta en **Registrarse** y entra a
`/upload` para subir un CSV (puedes probar con [`docs/ejemplo.csv`](docs/ejemplo.csv)).

## Pruebas y estilo

```bash
php artisan test        # autenticación, perfil y carga de CSV
vendor/bin/pint --test  # estilo de código (vendor/bin/pint para corregir)
```

Las pruebas de carga usan un disco falso (`Storage::fake`) y SQLite en memoria:

| Archivo | Qué cubre |
| --- | --- |
| `tests/Feature/FileUploadTest.php` | acceso de visitantes, carga, vista previa, descarga, eliminación, aislamiento entre usuarios y borrado de los CSV al eliminar la cuenta |
| `tests/Feature/CsvReaderFormatosTest.php` | separadores dentro de encabezados entre comillas, Windows-1252, filas de celdas vacías y archivos con solo BOM |
| `tests/Feature/CsvBomUtf16YCamposEnArregloTest.php` | BOM de UTF-8 seguido de comillas, UTF-16 de Excel y contraseñas enviadas como arreglo |
| `tests/Feature/CsvFinesDeLineaYLimitesTest.php` | finales de línea CR, LF y CRLF (también partidos entre bloques), mensajes en español y vista previa con filas irregulares |
| `tests/Feature/CsvConLineaSepTest.php` | primera línea `sep=` de Excel: separador declarado, cabecera real y archivo con solo esa línea |
| `tests/Feature/CargaGrandeYDescargasTest.php` | peticiones que superan `post_max_size`, límite en el formulario, nombres de descarga sin ASCII y orden de la lista |
| `tests/Feature/Auth/*`, `ProfileTest.php` | autenticación y perfil de Breeze |

## Estructura

```text
app/Http/Controllers/FileUploadController.php   # listar, subir, previsualizar, descargar, eliminar
app/Support/CsvReader.php                       # detección de separador, resumen y vista previa en streaming
app/Support/LoneCarriageReturnFilter.php        # filtro de flujo que convierte los CR sueltos en LF
app/Models/Upload.php                           # metadatos de cada archivo (dueño, nombre, filas, columnas)
routes/web.php                                  # rutas /upload (protegidas con auth)
resources/views/upload*.blade.php               # formulario, lista y vista previa
tests/Feature/                                  # pruebas de la carga, los formatos y el control de acceso
```

## Integración continua

Cada push y PR ejecuta Pint, el build de Vite y PHPUnit, además de un escaneo de secretos con
gitleaks. Dependabot agrupa las actualizaciones de Composer y npm en un solo PR semanal.

## Próximos pasos

- Conectar la lógica de negocio que consuma las filas (`CsvReader::rows`).
- Procesar archivos grandes en una cola (`jobs` ya está migrada).

## Licencia

[MIT](LICENSE) © ZemZysteM SAS
