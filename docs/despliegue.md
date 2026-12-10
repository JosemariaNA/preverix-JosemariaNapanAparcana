# Guía de Despliegue y Operación — PREVERIX PMV

## 1. Opción elegida
**Hosting gratuito PHP / MySQL en InfinityFree** (`https://<tu-subdominio>.infinityfreeapp.com` o dominio gratuito asignado en el panel).

### Compatibilidad verificada con InfinityFree
- **PHP + PDO MySQL + cURL**: Compatible. La aplicación usa PHP puro (`>= 8.2`), `PDO` con sentencias preparadas y `cURL` en `app/gemini_client.php` para consultar la API de Gemini por HTTPS.
- **Base de datos MySQL**: Compatible mediante **phpMyAdmin** y **MySQL Databases** en el panel de InfinityFree.
- **Limitaciones cubiertas**:
  - InfinityFree no ejecuta Python ni Node.js ni permite conexiones remotas a MySQL desde fuera del servidor web; por ello, el **servidor MCP** y **n8n** permanecen locales.
  - En hosting compartido no se permite `CREATE USER` por SQL; el usuario exclusivo de aplicación (`if0_XXXXXXXX`) se crea automáticamente desde el panel de InfinityFree (nunca `root`).

## 2. Dirección pública accesible
- **URL pública**: https://preveryx-josemarianapan.gamer.gd/
- **Verificación en ventana de incógnito**: abrir la URL pública en una ventana de incógnito (sin sesiones ni caché previa) y comprobar la carga de P1 (`expediente.php`), P2 (`directorio.php`) y P5 (`app/extraer.php`).

## 3. Pasos seguidos para el despliegue en InfinityFree

### 3.1. Base de datos DEMO y usuario MySQL propio (sin `root`)
1. En el panel de **InfinityFree (VistaPanel)**, abrir **MySQL Databases** y crear la base de datos (ejemplo: `if0_XXXXXXXX_preverix`).
2. InfinityFree asigna automáticamente un usuario exclusivo de aplicación (formato `if0_XXXXXXXX`, distinto de `root`) con permisos acotados únicamente a las bases de datos de la cuenta.
3. Abrir **phpMyAdmin** desde el panel sobre la base creada e importar en orden:
   - `database/schema_infinityfree.sql` (esquema adaptado sin `CREATE DATABASE`, `USE preverix` ni `TRIGGER`, ya que InfinityFree no otorga privilegio `TRIGGER` `#1142`).
   - `database/seed_infinityfree.sql` (datos DEMO con prefijo `DEMO-`, sin `USE preverix`).
   *(Nota: `database/schema.sql`, `database/seed.sql` y `database/app_user.sql` aplican para MySQL local/VPS).*

### 3.2. Carga de archivos y configuración fuera del repositorio
1. Subir el código del proyecto a la carpeta `htdocs/` mediante el **File Manager** de InfinityFree o **FTP** (FileZilla).
   - **No subir**: `.git/`, `tests/`, `phpunit.phar`, `ngrok.exe` ni `mcp/`.
2. Crear el archivo `.env` en `htdocs/` (fuera del repositorio Git, codificación **UTF-8 sin BOM**) con los datos del panel de InfinityFree:
   ```env
   GEMINI_API_KEY=TU_CLAVE_GEMINI
   DB_HOST=sqlXXX.infinityfree.com
   DB_PORT=3306
   DB_NAME=if0_XXXXXXXX_preverix
   DB_USER=if0_XXXXXXXX
   DB_PASS=TU_PASSWORD_MYSQL_PANEL
   ```
3. Verificar que `.htaccess` en la raíz incluya la regla `<FilesMatch "^\.(env|git)"> Require all denied </FilesMatch>` para bloquear cualquier acceso HTTP directo a `.env`.
4. Verificar que `app/config.php` permanezca excluido de Git (`.gitignore`) y cargue las variables desde `.env` mediante `cargarVariablesEntorno()`.

## 4. Alcance local de MCP y n8n
- **Declaración explícita**: Tanto el **servidor MCP Python de solo lectura** (`mcp/servidor.py`) como el **flujo de n8n** (`N8N_WEBHOOK_URL=http://localhost:5678/webhook/estratega-r01`) **permanecen ejecutándose de forma estrictamente local** en la máquina anfitriona (conectados a la base local XAMPP con `preverix_mcp`), ya que InfinityFree es un hosting compartido PHP/MySQL sin soporte para procesos Python/Node persistentes ni acceso MySQL remoto.

## 5. Problemas encontrados y solución aplicada
1. **Protección de `.env` dentro de `htdocs/` en hosting compartido**:
   - *Problema*: En InfinityFree el directorio público es `htdocs/` y no siempre se permite leer archivos fuera de él por `open_basedir`, por lo que `.env` debe residir en `htdocs/`.
   - *Solución*: Se agregó `<FilesMatch "^\.(env|git)"> Require all denied </FilesMatch>` en `.htaccess` para impedir que `.env` pueda descargarse vía web.
2. **BOM UTF-8 en `.env` bloqueaba `GEMINI_API_KEY`**:
   - *Problema*: Al editar `.env` en Windows con PowerShell (`-Encoding UTF8`), se insertó un BOM UTF-8 (`\xEF\xBB\xBF`) que impedía reconocer `GEMINI_API_KEY`.
   - *Solución*: Se reescribió `.env` en **UTF-8 sin BOM**.
3. **Uso de `root` en entorno local y exposición de errores PDO**:
   - *Problema*: En local `.env` usaba `DB_USER=root` y algunas vistas mostraban `$e->getMessage()` si fallaba MySQL.
   - *Solución*: Se creó `preverix_app` (`database/app_user.sql`) en local, en InfinityFree se usa el usuario `if0_XXXXXXXX` del panel, y en `app/config.php` se desactivó `display_errors` en web y se añadió `mensajeErrorBdAmigable()`.
4. **Restricción de `CREATE USER` / `GRANT` y `CREATE TRIGGER` (`#1142`) en InfinityFree**:
   - *Problema*: Los hostings gratuitos bloquean `CREATE USER`/`GRANT` y en phpMyAdmin de InfinityFree el usuario `if0_...` no tiene privilegio `TRIGGER` (`#1142 - TRIGGER comando denegado`), además de fallar el analizador con `DELIMITER $$`.
   - *Solución*: Se utiliza el usuario MySQL dedicado generado por el panel (`if0_XXXXXXXX`) y se creó `database/schema_infinityfree.sql` sin `DROP TRIGGER`/`CREATE TRIGGER` (manteniendo la inmutabilidad INV-6 desde la capa PHP en `AfirmacionModelo`).
5. **Host MySQL truncado en VistaPanel y `putenv()` deshabilitado en PHP**:
   - *Problema*: VistaPanel mostraba `.infinityfree.com` con punto inicial (error visual de panel) y en hosting compartido `putenv()` no propagaba variables hacia `getenv()`, causando HTTP 500 en `api/expediente.php`.
   - *Solución*: Se obtuvo el host completo `sqlXXX.infinityfree.com` desde el Client Area → *MySQL Details*, se corrigió `DB_NAME=if0_43658992_preverix` en `.env` y se actualizó `app/config.php` (`obtenerVariableEntorno()`) para leer directamente desde `$_ENV`.
