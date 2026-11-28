# Subir CSV

Aplicación web en Laravel para que usuarios registrados suban archivos CSV. El archivo se valida, se
guarda con un nombre único y se lee fila por fila, listo para conectar la lógica de negocio que
procese los datos.

![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-11-FF2D20?logo=laravel&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-3-06B6D4?logo=tailwindcss&logoColor=white)

## Funcionalidades

- **Cuentas de usuario** con Laravel Breeze: registro, inicio de sesión, verificación de correo,
  recuperación de contraseña y edición de perfil.
- **Carga de CSV** en `/upload`, solo para usuarios autenticados. Los visitantes se redirigen al
  inicio de sesión.
- **Validación** del archivo: obligatorio, extensión `csv` o `txt` y máximo 2 MB.
- **Almacenamiento** en `storage/app/public/uploads`, con la marca de tiempo antepuesta al nombre
  original para no sobrescribir archivos.
- **Lectura** del archivo con `fgetcsv` desde el mismo disco donde se guardó.

## Stack

| Capa | Tecnología |
|------|------------|
| Backend | PHP 8.2+, Laravel 11 |
| Autenticación | Laravel Breeze (Blade) |
| Frontend | Tailwind CSS 3, Alpine.js, Vite 5 |
| Base de datos | SQLite por defecto (cualquier motor que soporte Laravel) |
| Pruebas | PHPUnit 11, Laravel Pint |

## Puesta en marcha

Requisitos: PHP 8.2 o superior, Composer y Node.js.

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
`/upload` para subir un CSV.

## Pruebas y estilo

```bash
php artisan test        # autenticación, perfil y carga de CSV
vendor/bin/pint --test  # estilo de código (vendor/bin/pint para corregir)
```

`tests/Feature/FileUploadTest.php` cubre la redirección de visitantes, el acceso al formulario y la
carga de un CSV sobre un disco falso (`Storage::fake`).

## Estructura

```text
app/Http/Controllers/FileUploadController.php   # validación, almacenamiento y lectura del CSV
routes/web.php                                  # rutas /upload (protegidas con auth)
resources/views/upload.blade.php                # formulario de carga
tests/Feature/FileUploadTest.php                # pruebas de la carga
```

## Estado y próximos pasos

- Las filas leídas todavía no se guardan ni se transforman: ese es el punto donde se conecta la
  lógica de negocio (`FileUploadController::upload`).
- Los archivos se guardan en el disco `public`. Si se ejecuta `php artisan storage:link`, quedan
  accesibles por URL; para datos sensibles conviene usar el disco `local` (privado).
- El formulario de `/upload` aún no usa el layout de Breeze.
