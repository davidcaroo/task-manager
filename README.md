# Sistema de Gestion de Tareas Empresarial

Aplicacion web en PHP 8 + MySQL para gestionar tareas recurrentes de dos filiales (Comercial y Logistica), con roles de Admin y Empleado.

## 1) Requisitos

- Hosting con PHP 8.x
- MySQL / MariaDB
- Acceso a phpMyAdmin (Hostinger)
- Permisos de escritura en carpeta `uploads/`

## 2) Estructura principal

- `assets/` recursos de SB Admin 2 (locales)
- `uploads/` archivos adjuntos de tareas
- `includes/` conexion y utilidades
- `ajax/` endpoints para acciones asincronas
- `database.sql` script completo de BD

## 3) Instalacion en Hostinger

1. Subir el proyecto completo al directorio publico (`public_html` o subcarpeta).
2. Crear una base de datos desde hPanel.
3. Abrir phpMyAdmin e importar `database.sql`.
4. Configurar credenciales por variables de entorno:
   - Opcion A (dev): copiar `.env.example` a `.env` y completar valores DB.
   - Opcion B (produccion recomendada): crear un archivo fuera de `public_html` y apuntarlo con `APP_ENV_PATH`.
5. Verificar permisos de carpeta `uploads/` (recomendado 755).
6. Confirmar que `uploads/.htaccess` exista para bloquear ejecucion de scripts.
6. Acceder a `login.php`.

## 4) Credenciales demo

Todos los usuarios de demo usan password:

- `password`

Ejemplos:

- Admin: `admin.comercial@empresa.com`
- Admin: `admin.logistica@empresa.com`
- Empleado: `ana.ventas@empresa.com`

## 5) Librerias integradas

- SB Admin 2 local en `assets/` (sin CDN)
- Chart.js por CDN (dashboard)
- DataTables por CDN (tablas)
- SortableJS por CDN (kanban drag & drop)

## 6) Seguridad aplicada

- PDO + prepared statements en todas las consultas
- `password_hash()` y `password_verify()` para autenticacion
- Control de sesion por rol
- Timeout de sesion por inactividad
- Configuracion de DB por entorno (`.env`/`APP_ENV_PATH`)
- Validacion de upload: extension y max 5MB
- Nombre unico de archivos con `uniqid()`
- `uploads/.htaccess` para bloquear ejecucion de scripts

## 7) Rutas principales

- `login.php`
- `index.php` (dashboard)
- `tareas.php`
- `kanban.php`
- `usuarios.php` (solo admin)

## 8) Notas

- Si se cambia la ruta base del proyecto, validar que las referencias de `assets/` y `uploads/` sigan correctas.
- Para produccion, se recomienda forzar HTTPS y restringir listado de directorios.
