# Implementation Plan: PREVERIX PMV — Motor de Inteligencia Comercial B2B

## Overview

Este plan convierte el diseño de PREVERIX (`requirements.md` y `design.md`) en una secuencia incremental de tareas atómicas de codificación.
Cada tarea produce código funcional que se integra con el paso anterior; no existe código huérfano.
El stack es PHP 8.x + MySQL 8.x (XAMPP), HTML/CSS/JS vanilla, API Gemini con JSON Schema, servidor MCP Python de solo lectura y flujo n8n para el Agente Estratega R01.
Las pruebas de propiedad usan **eris** (PHP) e **Hypothesis** (Python).

---

## Tasks

---

- [ ] 1. Infraestructura y base de datos MySQL
  - [ ] 1.1 Crear estructura de carpetas, configuración base y dependencias de testing
    - Crear los directorios: `src/config/`, `src/modelos/`, `src/vistas/`, `src/controladores/`, `src/api/`, `src/domain/`, `src/jobs/`, `src/publico/css/`, `src/publico/js/`, `mcp/herramientas/`, `n8n/`, `bd/`, `tests/php/`, `tests/python/`, `docs/adr/`
    - Crear `.env.example` con las claves: `GEMINI_API_KEY`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `MCP_DB_USER`, `MCP_DB_PASS`, `N8N_WEBHOOK_URL`
    - Crear `.gitignore` que excluya `.env`, `vendor/`, `__pycache__/`, `*.log`
    - Crear `composer.json` con dependencias de desarrollo `phpunit/phpunit` y `giorgiosironi/eris` para pruebas unitarias y de propiedad en PHP
    - Crear `.htaccess` en la raíz del proyecto (Apache XAMPP) para enrutar URLs limpias (`/expediente`, `/directorio`, `/extractor`, `/auditor`, `/estratega`, `/fuentes`, `/afirmaciones` y `/api/...`) sin exponer directorios internos (`bd/`, `mcp/`, `.env`)
    - Inicializar repositorio Git (si no existe) y hacer commit con el mensaje `chore: estructura inicial del repositorio`
    - _Requisitos: ninguno (infraestructura base)_

  - [ ] 1.2 Escribir el DDL completo de la base de datos
    - Crear `bd/esquema.sql` con motor InnoDB y `utf8mb4` para las siguientes tablas: `organizacion`, `sede`, `cargo`, `persona`, `vinculo`, `fuente`, `afirmacion`, `afirmacion_fuente`, `expediente`, `celda_matriz`, `accion`, `log_rechazo`, `log_vigencia`
    - `cargo.titulo_literal` debe tener `VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL`
    - `persona` debe incluir `es_simulado TINYINT(1) NOT NULL DEFAULT 0` y `estado ENUM('Sugerido','Reportado_por_tercero','Confirmado','Corroborado','Vigencia_pendiente','En_conflicto') NOT NULL DEFAULT 'Sugerido'`
    - `afirmacion.fuente_id` declarado `NOT NULL` con `FOREIGN KEY` a `fuente.id`; incluir `etiqueta VARCHAR(100) NULL` (para `'Sugerido por PREVERIX'`)
    - `fuente.fecha_consulta`, `fuente.fecha_dato`, `afirmacion.fecha_dato` y `afirmacion.fecha_consulta` con restricción `NOT NULL`
    - `afirmacion.estado_evidencia` como `ENUM('Sugerido','Reportado_por_tercero','Confirmado','Corroborado','Vigencia_pendiente','En_conflicto') NOT NULL`
    - `expediente.cliente_id` con restricción `UNIQUE` para garantizar unicidad por cliente; `sector`, `profundidad`, `idiomas` y `estado_hito` tipados como `ENUM`/`VARCHAR` estructurados
    - Tabla `afirmacion_fuente` para relación M:N entre afirmaciones y fuentes adicionales (con `afirmacion_id`, `fuente_id`, `dominio_raiz`)
    - Tablas de auditoría: `log_rechazo` (`id`, `motivo`, `detalle`, `payload_json`, `fecha_registro`) y `log_vigencia` (`id`, `afirmacion_id`, `fecha_dato_anterior`, `fecha_ejecucion`)
    - _Requisitos: R-01, R-02, R-04, R-05, R-06, R-07, R-09 — INV-1, INV-2, INV-3, INV-5, INV-6, INV-7_

  - [ ] 1.3 Crear usuarios MySQL con permisos diferenciados
    - Crear `bd/usuarios.sql` con los comandos `CREATE USER` y `GRANT` para:
      - `preverix_app`: permisos `SELECT, INSERT, UPDATE, DELETE` sobre la base `preverix` (y `preverix_test`)
      - `preverix_mcp_ro`: permisos únicamente `SELECT` sobre la base `preverix`
    - Documentar en comentarios SQL el propósito de cada usuario
    - _Requisitos: R-12.1 (prerequisito del MCP)_

  - [ ] 1.4 Crear datos de demostración con prefijo DEMO-
    - Crear `bd/datos_demo.sql` con:
      - 1 `Organizacion` (Minera Las Bambas, dominio `lasbambas.com`)
      - 2 `Sede` (Lima corporativo, Apurímac operaciones)
      - 3 `Cargo` con `titulo_literal` exacto en su idioma original (p. ej. «Gerencia de Abastecimiento y Contratos», «Head of Plant Engineering», «Jefe de Almacenes»)
      - 2 `Persona` con nombres `DEMO-Ana Torres` y `DEMO-Luis Quispe`, ambas con `es_simulado = 1` y `estado = 'Sugerido'`
      - 1 `Expediente` para Minera Las Bambas con oferta PRFV
      - 2 `Fuente` con `fecha_dato` y `fecha_consulta` completas y dominios distintos
      - 3 `Afirmacion` con `fuente_id` válido, `fecha_dato` y `fecha_consulta` no nulas
      - 9 filas en `celda_matriz` (3 familias × 3 niveles) asociadas al expediente
    - _Requisitos: R-07 — INV-7_

  - [ ] 1.5 Crear cargador de entorno y clase de conexión PDO
    - Crear `src/config/env.php` para cargar variables desde `.env` hacia `$_ENV`/`getenv()` en XAMPP sin librerías externas
    - Crear `src/config/db.php` con una clase `Database` que exponga un método estático `getConnection(): PDO`
    - Configurar: `charset=utf8mb4`, `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_EMULATE_PREPARES => false`, `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`
    - Leer credenciales desde `getenv('DB_HOST')`, `getenv('DB_NAME')`, `getenv('DB_USER')`, `getenv('DB_PASS')`
    - _Requisitos: (prerequisito de todos los modelos)_

  - [ ] 1.6 Crear el archivo de constantes del motor
    - Crear `src/config/constantes.php` con:
      - Array `ESTADOS_VALIDOS` con los 6 valores del ENUM de evidencia
      - Array `DOMINIOS_PROHIBIDOS`: `['linkedin.com','gmail.com','hotmail.com','facebook.com','twitter.com','instagram.com']`
      - Constante `UMBRAL_VIGENCIA_DIAS = 365`
      - Constante `PREFIJO_DEMO = 'DEMO-'`
      - Constante `ETIQUETA_SUGERIDO = 'Sugerido por PREVERIX'`
      - Constantes de códigos de error: `SIN_FUENTE`, `DOMINIO_DUPLICADO`, `FUENTE_NO_OFICIAL`, `FECHA_FALTANTE`, `EXPEDIENTE_YA_EXISTE`, `RESPUESTA_INVALIDA_SCHEMA`, `FUENTE_ID_REQUERIDO`, `SERVICIO_IA_NO_DISPONIBLE`, `ERROR_FLUJO_N8N`, `ERROR_INTERNO`
    - _Requisitos: R-01, R-04, R-05, R-06, R-07, R-09_

  - [ ] 1.7 Checkpoint — Verificar infraestructura base
    - Ejecutar `bd/esquema.sql` y `bd/usuarios.sql` en MySQL XAMPP y verificar que las 13 tablas se crean sin error
    - Ejecutar `bd/datos_demo.sql` y verificar que se insertan los datos correctamente
    - Comprobar que `src/config/db.php` establece conexión PDO exitosa y que el enrutamiento `.htaccess` responde en Apache XAMPP
    - Asegurarse de que todos los tests pasan; preguntar al usuario si surgen dudas.

---

- [ ] 2. Ficha de expediente (Componente 1)
  - [ ] 2.1 Implementar el modelo Expediente
    - Crear `src/modelos/expediente.php` con la clase `Expediente`
    - Método `crear(array $datos): array` — verifica unicidad por `cliente_id` antes de insertar; si ya existe, devuelve `['error' => EXPEDIENTE_YA_EXISTE]` sin insertar
    - Método `obtenerPorId(int $id): ?array` — devuelve `cliente`, `oferta_prfv`, `ruta_comercial` (R00/R01) y `estado_hito` para ambos hitos
    - Método `existeParaCliente(int $clienteId): bool`
    - Método `registrarDecisionesDiseno(int $id, string $sector, string $profundidad, string $idiomas): bool` — almacena las tres decisiones como campos ENUM, no texto libre
    - _Requisitos: R-09_

  - [ ]* 2.2 Escribir prueba de propiedad para unicidad de expediente
    - **Property 15: Unicidad de expediente por cliente**
    - **Validates: Requirements R-09.1**
    - Generar aleatoriamente `cliente_id` y verificar que el segundo intento de creación devuelve HTTP 409 con `EXPEDIENTE_YA_EXISTE`

  - [ ] 2.3 Crear el endpoint REST del expediente
    - Crear `src/api/expediente_api.php`
    - `GET /api/expediente/{id}` — devuelve JSON con `cliente`, `oferta_prfv`, `ruta_comercial`, `estado_hito`; responde HTTP 404 si no existe
    - `POST /api/expediente` — crea expediente validando campos ENUM (`sector`, `profundidad`, `idiomas`); responde HTTP 409 si el cliente ya tiene expediente
    - Usar `header('Content-Type: application/json')` en todos los casos
    - _Requisitos: R-09.1, R-09.2, R-09.3_

  - [ ] 2.4 Crear la vista HTML del panel de expediente
    - Crear `src/vistas/expediente.php`
    - Formulario con campos `<select>` para `sector` (Minería, Energía, Construcción), `profundidad` (Estratégico, Operativo) e `idiomas` (es, en, es+en)
    - Sección de estado de hitos: muestra R00 y R01 con indicador visual (pendiente / cumplido)
    - Consumir `GET /api/expediente/{id}` con `fetch` para cargar los datos sin recarga
    - _Requisitos: R-09_

---

- [ ] 3. Base de evidencias — entidades core, dominio y reglas del motor (Componente 2)
  - [ ] 3.1 Implementar modelos Organizacion y Sede
    - Crear `src/modelos/organizacion.php` con clase `Organizacion`: métodos `crear()`, `obtenerPorId()`, `listar()`
    - Crear `src/modelos/sede.php` con clase `Sede`: métodos `crear()`, `obtenerPorId()`, `listarPorOrganizacion(int $orgId)`
    - Usar sentencias preparadas PDO en todos los métodos
    - _Requisitos: R-10 (prerequisito)_

  - [ ] 3.2 Implementar el modelo Cargo con preservación literal
    - Crear `src/modelos/cargo.php` con clase `Cargo`
    - Método `crear(array $datos): array` — inserta `titulo_literal` sin ninguna modificación de mayúsculas, espacios ni traducción
    - Método `obtenerPorId(int $id): ?array` — recupera el registro; el `titulo_literal` retornado debe ser idéntico byte a byte al texto insertado
    - Método `calcularHashTituloLiteral(string $texto): string` — devuelve `hash('sha256', $texto)`
    - Verificar en `crear()` que el hash del texto de entrada coincide con el hash del valor almacenado antes de confirmar la operación
    - _Requisitos: R-02.1, R-02.3, R-02.4 — INV-2, INV-3_

  - [ ]* 3.3 Escribir prueba de propiedad para titulo_literal
    - **Property 2: Preservación byte a byte de titulo_literal**
    - **Validates: Requirements R-02.1, R-02.3, R-02.4**
    - Generar cadenas Unicode arbitrarias (incluyendo emojis, caracteres de control, inglés, español) y verificar que el hash SHA-256 del texto insertado coincide con el hash del valor recuperado

  - [ ] 3.4 Implementar el modelo Persona con restricciones DEMO- y fuentes oficiales
    - Crear `src/modelos/persona.php` con clase `Persona`
    - Método `crear(array $datos): array` — si `es_simulado = true`, exigir que `nombre` comience con `DEMO-` y asignar `estado = 'Sugerido'` automáticamente
    - Si la URL de fuente asociada contiene un dominio de `DOMINIOS_PROHIBIDOS`, rechazar con `FUENTE_NO_OFICIAL` y registrar en `log_rechazo`
    - No almacenar emails personales ni URLs de redes sociales en ningún campo
    - Método `esDemoPersona(string $nombre): bool`
    - _Requisitos: R-07.1, R-07.2 — INV-7_

  - [ ]* 3.5 Escribir prueba de propiedad para aislamiento DEMO-
    - **Property 12: Aislamiento de personas DEMO- del directorio principal**
    - **Validates: Requirements R-07.2, R-07.3, R-07.4**
    - Generar combinaciones arbitrarias de personas (con y sin prefijo DEMO-) y verificar que el endpoint de directorio nunca incluye personas DEMO- y que toda persona `DEMO-` tiene `estado = 'Sugerido'`

  - [ ]* 3.6 Escribir prueba de propiedad para rechazo de URLs de redes sociales
    - **Property 11: Rechazo universal de URLs de redes sociales como fuente de personas**
    - **Validates: Requirements R-07.1**
    - Generar URLs pertenecientes a `DOMINIOS_PROHIBIDOS` (incluyendo subdominios y variantes) e intentar registrar una persona; verificar que se rechaza con `FUENTE_NO_OFICIAL` y se registra en `log_rechazo`

  - [ ] 3.7 Implementar el modelo Vinculo
    - Crear `src/modelos/vinculo.php` con clase `Vinculo`
    - Método `crear(array $datos): array` — acepta `cargo_id` nullable (el cargo puede existir sin titular conocido); verifica FK de `persona_id` y `organizacion_id`
    - Verificar que crear un vínculo no modifica ninguna columna de las tablas `cargo` ni `persona`
    - _Requisitos: R-02.1, R-02.2 — INV-2_

  - [ ]* 3.8 Escribir prueba de propiedad para separación cargo-persona
    - **Property 3: Separación de entidades cargo y persona tras creación de vínculo**
    - **Validates: Requirements R-02.1, R-02.2**
    - Generar pares (cargo, persona) arbitrarios, crear el vínculo y verificar que `cargo.titulo_literal` no contiene `persona.nombre` y viceversa; y que las tablas no fueron modificadas por la creación del vínculo

  - [ ] 3.9 Implementar clase de dominio DominioRaiz y el modelo Fuente
    - Crear `src/domain/DominioRaiz.php` con clase `DominioRaiz`:
      - Método `extraer(string $url): string` — extrae el eTLD+1 canónico (p. ej. `minera.com` para `portal.minera.com/noticias`, considerando puertos, rutas y fragmentos)
      - Método `esDominioProhibido(string $url): bool` — verifica contra `DOMINIOS_PROHIBIDOS` (incluyendo subdominios)
    - Crear `src/modelos/fuente.php` con clase `Fuente`:
      - Método `crear(array $datos): array` — exige `fecha_dato` y `fecha_consulta` NOT NULL (devuelve `FECHA_FALTANTE` y HTTP 422 si faltan); rechaza URLs de dominios prohibidos con `FUENTE_NO_OFICIAL`; calcula y almacena `dominio_raiz` usando `DominioRaiz::extraer()`
      - Métodos `listar()`, `obtenerPorId(int $id)`, `eliminar(int $id)` para soporte CRUD
    - _Requisitos: R-04.3, R-06.1, R-07.1 — INV-6_

  - [ ]* 3.10 Escribir prueba de propiedad para cálculo de dominio_raiz
    - **Property 7: Cálculo correcto de dominio_raiz (eTLD+1)**
    - **Validates: Requirements R-04.3**
    - Generar URLs arbitrarias (con subdominios, puertos, rutas, fragmentos) y verificar que `DominioRaiz::extraer()` produce el eTLD+1 canónico

  - [ ] 3.11 Implementar el modelo Afirmacion con validación de fuente_id y etiquetado interno
    - Crear `src/modelos/afirmacion.php` con clase `Afirmacion`
    - Método `crear(array $datos): array` — verifica que `fuente_id` no es nulo y que existe una fila en `fuente` con esa PK; si no existe, registra en `log_rechazo` con motivo `SIN_FUENTE` y devuelve HTTP 422
    - Si `fuente_id` falta en el payload JSON de la API, responde `{"error": "fuente_id_requerido"}` con HTTP 400
    - Exige `fecha_dato` y `fecha_consulta` NOT NULL; devuelve `FECHA_FALTANTE` y HTTP 422 si faltan
    - Método `crearInferenciaInterna(array $datos): array` — asigna automáticamente `estado_evidencia = 'Sugerido'` y `etiqueta = 'Sugerido por PREVERIX'`
    - Método `listarPaginado(array $filtros, int $pagina, int $limite): array` — soporta filtros por estado, vigencia, familia y flag separado para personas `DEMO-`
    - _Requisitos: R-01.1, R-01.2, R-01.3, R-05.1, R-06.1 — INV-1, INV-6_

  - [ ]* 3.12 Escribir prueba de propiedad para rechazo sin fuente
    - **Property 1: Rechazo universal de afirmaciones sin fuente**
    - **Validates: Requirements R-01.1, R-01.2**
    - Generar payloads con `fuente_id` nulo, vacío o con valores inexistentes en la tabla `fuente`; verificar que el sistema responde HTTP 422 y que `SELECT COUNT(*) FROM afirmacion WHERE fuente_id IS NULL` = 0

  - [ ]* 3.13 Escribir prueba de propiedad para bloqueo por fechas faltantes
    - **Property 9: Bloqueo universal por fechas faltantes**
    - **Validates: Requirements R-06.1, R-06.2, R-06.3**
    - Generar payloads de inserción en `fuente` y `afirmacion` con `fecha_dato` o `fecha_consulta` omitidas; verificar que la operación es bloqueada y que las consultas de invariante devuelven 0

  - [ ]* 3.14 Escribir prueba de propiedad para etiquetado de afirmaciones internas
    - **Property 8: Etiquetado universal de afirmaciones internas como Sugerido**
    - **Validates: Requirements R-05.1, R-05.3**
    - Generar afirmaciones derivadas de lógica interna sin cita directa de fuente externa; verificar que reciben `estado_evidencia = 'Sugerido'` y `etiqueta = 'Sugerido por PREVERIX'`, y quedan excluidas de los conteos de hito R00

  - [ ] 3.15 Implementar lógica de elevación de estado de evidencia
    - Crear `src/domain/EstadoEvidencia.php` con clase `EstadoEvidencia`
    - Método `elevarEstado(int $afirmacionId, string $estadoDeseado): string` — antes de asignar `Corroborado`, ejecuta `COUNT(DISTINCT dominio_raiz)` sobre `afirmacion_fuente` para esa afirmación; si el resultado es < 2, fija el estado en `Reportado_por_tercero` y registra `DOMINIO_DUPLICADO` en `log_rechazo`
    - Método `esElevacionPermitida(int $afirmacionId, string $estadoDeseado): bool`
    - _Requisitos: R-04.1, R-04.2 — INV-5_

  - [ ]* 3.16 Escribir prueba de propiedad para corroboración con dominio único
    - **Property 6: Corroboración bloqueada con dominio único**
    - **Validates: Requirements R-04.1, R-04.2**
    - Generar conjuntos de URLs con el mismo eTLD+1 y verificar que el intento de elevar a `Corroborado` resulta en `Reportado_por_tercero` y registra `DOMINIO_DUPLICADO`

  - [ ] 3.17 Crear controladores y endpoints REST de fuentes y afirmaciones
    - Crear `src/controladores/guardar_fuente.php` — recibe `POST`, llama a `Fuente::crear()`, devuelve JSON con resultado o error; registra rechazos en `log_rechazo`
    - Crear `src/controladores/guardar_afirmacion.php` — recibe `POST`, llama a `Afirmacion::crear()`, devuelve JSON con resultado o error; registra rechazos en `log_rechazo`
    - Crear `src/api/fuentes_api.php` (`GET /api/fuentes`, `POST /api/fuentes`) para la vista `/fuentes`
    - Crear `src/api/afirmaciones_api.php` (`GET /api/afirmaciones`, `POST /api/afirmaciones`) — valida presencia del campo `fuente_id` (HTTP 400 `{"error": "fuente_id_requerido"}` si falta) y soporta paginación/filtros para `/afirmaciones`
    - Todos usan `header('Content-Type: application/json')` y capturan excepciones PDO para devolver HTTP 500 con `ERROR_INTERNO`
    - _Requisitos: R-01, R-05, R-06, R-07_

  - [ ] 3.18 Crear el proceso programado de vigencia automática
    - Crear `src/jobs/actualizar_vigencia.php` — script PHP CLI (ejecutable con `php actualizar_vigencia.php`)
    - Ejecuta en transacción `UPDATE afirmacion SET estado_evidencia = 'Vigencia_pendiente' WHERE DATEDIFF(NOW(), fecha_dato) > 365 AND estado_evidencia NOT IN ('Vigencia_pendiente','En_conflicto')`
    - Registra en `log_vigencia` el `afirmacion_id`, la `fecha_dato` anterior y la fecha de ejecución del proceso
    - Si falla la conexión a BD, escribe en `error_log` y no actualiza ninguna fila parcialmente
    - _Requisitos: R-06.4_

  - [ ]* 3.19 Escribir prueba de propiedad para transición automática a Vigencia_pendiente
    - **Property 10: Transición automática a Vigencia_pendiente**
    - **Validates: Requirements R-06.4**
    - Insertar afirmaciones con `fecha_dato` de más y de menos de 365 días; ejecutar el proceso y verificar que solo las afirmaciones con más de 365 días cambian a `Vigencia_pendiente`

  - [ ] 3.20 Checkpoint — Verificar modelos core e invariantes
    - Ejecutar las pruebas PHPUnit y de propiedad de los grupos 2 y 3
    - Verificar las consultas de invariante: `SELECT COUNT(*) FROM afirmacion WHERE fuente_id IS NULL` = 0; `SELECT COUNT(*) FROM fuente WHERE fecha_dato IS NULL OR fecha_consulta IS NULL` = 0; `SELECT COUNT(*) FROM persona WHERE nombre LIKE 'DEMO-%' AND estado != 'Sugerido'` = 0
    - Asegurarse de que todos los tests pasan; preguntar al usuario si surgen dudas.

---

- [ ] 4. Directorio, gestión de fuentes y base de evidencias web (Componentes 3, 6 y 7 de UI)
  - [ ] 4.1 Crear el endpoint API del directorio
    - Crear `src/api/directorio_api.php`
    - `GET /api/directorio` — devuelve JSON con cargos agrupados por `sede.nombre` y luego por `familia_funcional`; incluye para cada cargo: `titulo_literal`, `estado_evidencia` (con color indicador), vigencia calculada desde `fecha_dato`, y la fuente más reciente (`url`, `fecha_dato`)
    - Excluir siempre personas con `nombre LIKE 'DEMO-%'` usando `WHERE persona.nombre NOT LIKE 'DEMO-%' OR persona.id IS NULL`
    - Aceptar parámetro `?estado=` para filtrar por `estado_evidencia`
    - _Requisitos: R-10.1, R-10.2, R-10.4 — INV-7_

  - [ ] 4.2 Crear las funciones JavaScript del directorio y vistas
    - Crear `src/publico/js/app.js`
    - Función `cargarDirectorio(filtro = '')` — llama a `fetch('/api/directorio?estado=' + filtro)` y pasa los datos a `renderizarCargos()`
    - Función `renderizarCargos(datos)` — genera el HTML dinámicamente agrupando por sede y familia; aplica clase CSS `vigencia-pendiente` (fondo amarillo) a cargos con `estado_evidencia = 'Vigencia_pendiente'`; aplica clase CSS indicadora de estado (`estado-confirmado`, `estado-corroborado`, `estado-sugerido`, etc.)
    - Función `aplicarFiltro(estado)` — listener del `<select>` que llama a `cargarDirectorio(estado)` sin recarga de página
    - Sin ninguna librería JS externa
    - _Requisitos: R-10.3, R-10.4_

  - [ ] 4.3 Crear la vista HTML del directorio
    - Crear `src/vistas/directorio.php`
    - Control `<select id="filtro-estado">` con opciones para los 6 estados de evidencia más «Todos»
    - Contenedor `<div id="directorio-contenido">` donde JS inyecta el HTML renderizado
    - Incluir `<script src="/publico/js/app.js">` al final del body y llamar a `cargarDirectorio()` en `DOMContentLoaded`
    - _Requisitos: R-10.1, R-10.3, R-10.4_

  - [ ]* 4.4 Escribir prueba de propiedad para completitud de campos en el directorio
    - **Property 16: Completitud de campos renderizados en el directorio**
    - **Validates: Requirements R-10.2**
    - Generar cargos completos con `titulo_literal`, `estado_evidencia`, `fecha_dato` y fuente reciente; verificar que la salida contiene todos los campos requeridos, indicador de estado y vigencia calculada

  - [ ] 4.5 Crear la vista HTML de gestión de fuentes
    - Crear `src/vistas/fuentes.php` (ruta `/fuentes`)
    - Formulario CRUD de fuentes con validación obligatoria de doble fecha (`fecha_dato` y `fecha_consulta`)
    - Visualización del `dominio_raiz` calculado para cada fuente registrada
    - Alerta clara con mensaje `FUENTE_NO_OFICIAL` si se intenta registrar una URL de LinkedIn, Gmail, Hotmail u otra red social
    - Consume `GET/POST /api/fuentes` mediante `fetch` en JS vanilla
    - _Requisitos: R-06, R-07_

  - [ ] 4.6 Crear la vista HTML de base de evidencias
    - Crear `src/vistas/afirmaciones.php` (ruta `/afirmaciones`)
    - Lista paginada de afirmaciones con filtros por estado de evidencia, vigencia y familia funcional
    - Marca visualmente con etiqueta «Sugerido por PREVERIX» (`.etiqueta-sugerido-preverix`) las afirmaciones con `estado = 'Sugerido'`
    - Resalta con fondo amarillo (`.vigencia-pendiente`) las filas con `estado = 'Vigencia_pendiente'`
    - Las personas `DEMO-` aparecen únicamente al activar un filtro separado de datos simulados, nunca en la vista principal
    - _Requisitos: R-01, R-02, R-04, R-05, R-07_

  - [ ] 4.7 Crear el archivo CSS base
    - Crear `src/publico/css/estilos.css`
    - Definir clases: `.vigencia-pendiente { background-color: #FFF3CD; }`, `.estado-confirmado`, `.estado-corroborado`, `.estado-sugerido`, `.estado-reportado`, `.estado-conflicto`, `.etiqueta-sugerido-preverix`
    - Estilos de layout para las 7 pantallas (expediente, directorio, extractor, auditor, estratega, fuentes, afirmaciones) y barra de navegación común
    - _Requisitos: R-05.2, R-10.3_

---

- [ ] 5. Extractor con IA — Gemini (Componente 4)
  - [ ] 5.1 Crear el JSON Schema para Gemini
    - Crear `src/api/gemini_schema.json`
    - Campos obligatorios de primer nivel: `advertencia_injection` (boolean), `cargos_propuestos` (array), `afirmaciones` (array), `campos_descartados` (array)
    - Cada ítem de `afirmaciones[]` debe tener como requeridos: `cargo`, `estado_propuesto`, `fuente_url`, `fecha_dato`; `fuente_id` declarado como nullable
    - `estado_propuesto` restringido al enum `['Sugerido','Reportado_por_tercero','Confirmado','Corroborado']`
    - Usar `"additionalProperties": false` en todos los objetos para garantizar clausura del schema
    - _Requisitos: R-03.3, R-11.4_

  - [ ]* 5.2 Escribir prueba de propiedad para clausura del JSON Schema
    - **Property 5: Clausura del JSON Schema — descarte de campos extra**
    - **Validates: Requirements R-03.3, R-11.2, R-11.4**
    - Generar JSONs con campos extra aleatorios y verificar que el validador de schema los descarta y los lista en `campos_descartados`

  - [ ]* 5.3 Escribir prueba de propiedad para campos mínimos obligatorios
    - **Property 17: JSON Schema obliga presencia de campos mínimos**
    - **Validates: Requirements R-11.4**
    - Generar JSONs que omitan uno o más de los campos `cargo`, `estado_propuesto`, `fuente_url`, `fecha_dato` y verificar que el validador rechaza la respuesta

  - [ ] 5.4 Crear el endpoint del Extractor IA
    - Crear `src/api/gemini_extractor.php`
    - Recibe `POST` con `{"expediente_id": int, "texto_fuente": string, "fuente_meta": {...}}`
    - Construye el prompt con instrucción explícita de responder en JSON y adjunta el contenido de `gemini_schema.json`
    - Llama a la API de Gemini vía `curl` con timeout de 30 s y la `GEMINI_API_KEY` leída desde `getenv()`
    - Si Gemini responde con 4xx/5xx o timeout, devuelve HTTP 502 con `SERVICIO_IA_NO_DISPONIBLE` y registra en `error_log`
    - Valida el JSON de respuesta contra `gemini_schema.json`; descarta campos no previstos listándolos en `campos_descartados`; si la estructura mínima falla, descarta y devuelve `RESPUESTA_INVALIDA_SCHEMA` con HTTP 422
    - _Requisitos: R-11.1, R-11.2_

  - [ ] 5.5 Implementar la lógica anti-injection en el Extractor
    - Dentro de `gemini_extractor.php`, después de validar el schema:
    - Si `advertencia_injection = true`: iterar sobre todas las afirmaciones del lote y limitar `estado_propuesto` a máximo `Reportado_por_tercero` (nunca `Confirmado` ni `Corroborado`)
    - Registrar el evento en `log_rechazo` (motivo `PROMPT_INJECTION`) antes de presentar el formulario de confirmación
    - _Requisitos: R-03.1, R-03.2 — INV-4_

  - [ ]* 5.6 Escribir prueba de propiedad para resistencia a prompt injection
    - **Property 4: Resistencia a prompt injection — no elevación de estado**
    - **Validates: Requirements R-03.1, R-03.2**
    - Generar textos con instrucciones de inyección (en español e inglés) como entradas al Extractor mockeando la respuesta de Gemini; verificar que `advertencia_injection = true` y que ningún `estado_propuesto` supera `Reportado_por_tercero`

  - [ ] 5.7 Crear la vista HTML del Extractor IA
    - Crear `src/vistas/extractor.php`
    - `<textarea>` para pegar texto de la fuente
    - Campos de metadatos: `url` (texto), `fecha_dato` (date), `fecha_consulta` (date)
    - Botón «Extraer» que hace `fetch` al endpoint `gemini_extractor.php`
    - Sección de formulario de confirmación (inicialmente oculta con `display:none`) que se muestra solo cuando la respuesta es válida; presenta cada campo extraído con su valor para revisión
    - Alerta visual prominente (banner rojo) cuando `advertencia_injection = true`, con texto «⚠ Posible intento de manipulación detectado en el texto fuente»
    - Ningún dato se persiste sin que el usuario pulse el botón de confirmación explícita
    - _Requisitos: R-03, R-11.3_

  - [ ] 5.8 Crear el controlador de procesamiento de extracción
    - Crear `src/controladores/procesar_extraccion.php`
    - Recibe `POST` con la lista de afirmaciones confirmadas por el usuario
    - Para cada afirmación: primero crea la fila en `fuente` con `Fuente::crear()` para obtener el `fuente_id` real; luego llama a `Afirmacion::crear()` con el `fuente_id` resuelto
    - Si `Fuente::crear()` falla, no inserta la afirmación y devuelve el error específico
    - Devuelve JSON con resumen: cantidad de afirmaciones insertadas, cantidad rechazadas y motivos
    - _Requisitos: R-01, R-11.3_

  - [ ] 5.9 Checkpoint — Verificar flujo completo del Extractor
    - Verificar el flujo completo: texto → Gemini (mock en tests) → validación schema → formulario de confirmación → `procesar_extraccion.php` → INSERT en BD con todas las restricciones activas
    - Verificar que textos con prompt injection no elevan estado por encima de `Reportado_por_tercero`
    - Asegurarse de que todos los tests pasan; preguntar al usuario si surgen dudas.

---

- [ ] 6. Auditor — matriz 3×3 (Componente 5)
  - [ ] 6.1 Implementar el modelo CeldaMatriz
    - Crear `src/modelos/celda_matriz.php` con clase `CeldaMatriz`
    - Método `crearParaExpediente(int $expedienteId): bool` — crea las 9 celdas (3 familias × 3 niveles) automáticamente al crear el expediente; usar una transacción para las 9 inserciones
    - Método `obtenerPorExpediente(int $expedienteId): array` — retorna todas las celdas con su `estado_investigacion` actual
    - Método `actualizarEstado(int $celdaId, string $estado): bool`
    - Método `calcularCobertura(int $expedienteId): array` — para cada celda, busca afirmaciones con `estado_evidencia IN ('Confirmado','Corroborado')` y determina si está cubierta
    - _Requisitos: R-08_

  - [ ] 6.2 Crear el endpoint REST del Auditor
    - Crear `src/api/auditor_api.php`
    - `GET /api/auditor/reporte?expediente_id={id}` que:
      - Consulta todas las `CeldaMatriz` del expediente con `CeldaMatriz::calcularCobertura()`
      - Construye `cobertura_matriz[]` con `familia`, `nivel`, `estado_investigacion`, `afirmaciones_count` y `mejor_estado_evidencia`
      - Construye `vacios_declarados[]` con `familia`, `nivel`, `causa` (`sin_afirmacion` / `estado_insuficiente` / `vigencia_vencida`), `detalle` y `prioridad`
      - Ordena `vacios_declarados` por regla de desempate: Compras (1) < Contratos (2) < Tecnico (3) < Logistica (4); dentro de la misma familia, Gerencia (1) < Jefatura (2) < Operativo (3)
      - Fija `estado_hito_r00 = 'cumplido'` **solo** si `vacios_declarados` está vacío y todas las celdas críticas son `Cubierta`
      - Devuelve siempre HTTP 200 con el campo `vacios_declarados` presente (como array vacío `[]` si no hay vacíos)
    - _Requisitos: R-08.1, R-08.2, R-08.3, R-08.4 — INV-8_

  - [ ]* 6.3 Escribir prueba de propiedad para reporte del Auditor con vacíos
    - **Property 13: Auditor reporta vacíos para cualquier expediente incompleto**
    - **Validates: Requirements R-08.1, R-08.2, R-08.4**
    - Generar expedientes con distintas configuraciones de celdas vacías y cubiertas; verificar que `vacios_declarados` siempre tiene al menos una entrada cuando existe alguna celda sin cobertura; verificar que `estado_hito_r00 = 'cumplido'` solo cuando `vacios_declarados` está vacío

  - [ ]* 6.4 Escribir prueba de propiedad para ordenamiento de vacíos
    - **Property 14: Ordenamiento de vacíos por regla de desempate**
    - **Validates: Requirements R-08.3**
    - Generar conjuntos aleatorios de celdas vacías con distintas familias y niveles; verificar que el array `vacios_declarados` está ordenado exactamente por Compras < Contratos < Tecnico < Logistica, y dentro de cada familia por Gerencia < Jefatura < Operativo

  - [ ] 6.5 Crear la vista HTML del Auditor
    - Crear `src/vistas/auditor.php`
    - Renderizar la matriz 3×3 (filas = Gerencia/Jefatura/Operativo, columnas = Compras/Contratos/Tecnico/Logistica) con color de fondo por estado: verde = Cubierta, amarillo = En_progreso, rojo = Sin_iniciar / Vacia_declarada
    - Sección «Vacíos declarados» que lista cada vacío con su `causa`, `detalle` y `prioridad`
    - Indicador del hito R00: banner verde «R00 Cumplido» o banner rojo «R00 Pendiente — X celdas sin cobertura»
    - Cargar datos con `fetch` a `GET /api/auditor/reporte?expediente_id={id}`
    - _Requisitos: R-08_

---

- [ ] 7. Agente Estratega R01 — MCP + n8n (Componente 6)
  - [ ] 7.1 Crear las herramientas de consulta del MCP
    - Crear `mcp/herramientas/consultar_cargos.py` — función que ejecuta `SELECT` de cargos con sus afirmaciones verificables para un `expediente_id`; excluye siempre `WHERE persona.nombre NOT LIKE 'DEMO-%'`
    - Crear `mcp/herramientas/consultar_afirmaciones.py` — función que filtra por `estado_evidencia != 'Sugerido'` y excluye `DEMO-`; acepta parámetro `estado_minimo` para filtrar por nivel de evidencia
    - Crear `mcp/herramientas/consultar_matriz.py` — función que devuelve la cobertura de la matriz 3×3 para un expediente
    - Cada módulo importa conexión MySQL con credenciales `MCP_DB_USER` y `MCP_DB_PASS` (solo SELECT)
    - Cada función usa `cursor.execute()` con parámetros (`%s`), nunca concatenación de strings
    - _Requisitos: R-12.4 — INV-7_

  - [ ] 7.2 Crear el servidor MCP Python
    - Crear `mcp/servidor_mcp.py` — punto de entrada del servidor
    - Importar y registrar las tres herramientas de `herramientas/`
    - Conexión MySQL con `MCP_DB_USER` / `MCP_DB_PASS` leídos desde variables de entorno
    - Ningún método del servidor expone operaciones `INSERT`, `UPDATE` ni `DELETE`; si el usuario de BD intenta escritura, MySQL devuelve error de permisos que el servidor propaga como error de herramienta
    - Crear `mcp/requirements.txt` con: `mysql-connector-python>=8.0`, `mcp>=1.0`, `pytest>=8.0`, `hypothesis>=6.0`
    - _Requisitos: R-12.1_

  - [ ]* 7.3 Escribir prueba de propiedad Hypothesis para el MCP
    - **Property 18: MCP rechaza toda operación de escritura**
    - **Validates: Requirements R-12.1**
    - Generar secuencias aleatorias de llamadas a las herramientas del MCP; verificar que ninguna ejecuta `INSERT`, `UPDATE` ni `DELETE` inspeccionando las queries enviadas a MySQL mediante mock del cursor
    - Verificar también que las consultas excluyen siempre `DEMO-` y afirmaciones `Sugerido`

  - [ ] 7.4 Crear el flujo n8n del Estratega R01
    - Crear `n8n/estratega_r01.json` — flujo n8n exportado con los siguientes nodos:
      - Nodo Webhook: recibe `expediente_id` vía POST
      - Nodo MCP — Cargos: llama a `consultar_cargos(expediente_id)`
      - Nodo MCP — Afirmaciones: llama a `consultar_afirmaciones(expediente_id, 'Reportado_por_tercero')`
      - Nodo MCP — Matriz: llama a `consultar_matriz(expediente_id)`
      - Nodo Código — Plan R01: construye el array `plan_r01[]` asignando `prioridad_orden` según la regla Compras (1) < Contratos (2) < Tecnico (3) < Logistica (4); calcula `score_pertinencia` y `score_confianza` (`{Corroborado: 1.0, Confirmado: 0.8, Reportado_por_tercero: 0.5}`); excluye toda afirmación `Sugerido` y toda persona `DEMO-` y registra conteo en `afirmaciones_excluidas`
      - Nodo PDF: genera el PDF con encabezado (nombre expediente + fecha), resumen R00, lista priorizada de acciones y sección de vacíos declarados
      - Nodo Respuesta: devuelve JSON con plan + URL del PDF o error al webhook
    - _Requisitos: R-12.2, R-12.3, R-12.4_

  - [ ]* 7.5 Escribir prueba de propiedad para ordenamiento del plan R01
    - **Property 19: Plan R01 respeta la regla de desempate de familias**
    - **Validates: Requirements R-12.2**
    - Generar conjuntos de acciones con distintas familias y niveles; verificar que `prioridad_orden` en el plan sigue siempre Compras < Contratos < Tecnico < Logistica

  - [ ]* 7.6 Escribir prueba de propiedad para exclusión de Sugeridos y DEMO- del plan
    - **Property 20: Plan R01 excluye afirmaciones Sugeridas y personas DEMO-**
    - **Validates: Requirements R-12.4, R-05.3**
    - Generar bases de datos con mezcla de afirmaciones `Sugerido` y personas `DEMO-`; verificar que el plan R01 no contiene ninguna de ellas y que `afirmaciones_excluidas` refleja el conteo correcto

  - [ ] 7.7 Crear la vista HTML del Estratega R01
    - Crear `src/vistas/estratega.php`
    - Tabla con columnas: `prioridad_orden`, `familia`, `cargo_titulo_literal`, `accion`, `canal`, `score_pertinencia`, `score_confianza`, `estado_evidencia_base`
    - Botón «Generar plan R01» que hace `fetch POST` al controlador `generar_reporte.php` con `expediente_id`
    - Sección de vacíos en el plan (`vacios_en_plan[]`) con acción sugerida para cada uno
    - Botón «Descargar PDF» que aparece después de la generación; hace `GET` a la URL del PDF
    - Contador de afirmaciones excluidas (por `Sugerido` y por `DEMO-`)
    - _Requisitos: R-12_

  - [ ] 7.8 Crear el controlador de generación de reporte
    - Crear `src/controladores/generar_reporte.php`
    - Recibe `POST` con `expediente_id`
    - Llama al webhook n8n (URL en variable de entorno `N8N_WEBHOOK_URL`) con `curl`
    - Si n8n responde con éxito, devuelve la URL del PDF y el plan en JSON: `{"pdf_url": "...", "plan_r01": [...]}`
    - Si n8n falla, devuelve `{"error": "ERROR_FLUJO_N8N", "nodo": "..."}` con HTTP 502
    - _Requisitos: R-12_

  - [ ] 7.9 Checkpoint — Verificar flujo completo del Estratega
    - Verificar que el MCP no ejecuta escrituras (prueba Hypothesis)
    - Verificar que el plan R01 excluye `Sugerido` y `DEMO-` (prueba de propiedad)
    - Verificar el flujo de disparo desde la vista `estratega.php` hasta la descarga del PDF
    - Asegurarse de que todos los tests pasan; preguntar al usuario si surgen dudas.

---

- [ ] 8. Pruebas transversales (unitarias, de ejemplo, propiedad e integración)
  - [ ] 8.1 Crear pruebas unitarias y de ejemplo PHPUnit para modelos y endpoints
    - Crear `tests/php/AfirmacionTest.php` — verifica INV-1 (`fuente_id = null`, `0`, FK inexistente) y ejemplo R-01.3 (`POST /api/afirmaciones` sin `fuente_id` -> HTTP 400 `{"error": "fuente_id_requerido"}`)
    - Crear `tests/php/CargoTest.php` — verifica INV-3 con strings Unicode (emojis, caracteres de control, solo espacios, mayúsculas, mezcla inglés/español)
    - Crear `tests/php/FuenteTest.php` — verifica INV-6 con fechas faltantes (`fecha_dato = null`, `fecha_consulta = null`, ambas nulas)
    - Crear `tests/php/PersonaTest.php` — verifica INV-7 (`DEMO-X` sin `es_simulado = true`, sin prefijo con `es_simulado = true`, URL de LinkedIn -> `FUENTE_NO_OFICIAL`)
    - Crear `tests/php/IntegracionEjemploTest.php` — verifica los ejemplos restantes de `design.md`: R-05.2 (etiqueta «Sugerido por PREVERIX»), R-09.2 (campos de `GET /api/expediente/{id}`), R-10.1/R-10.3 (agrupación y fondo amarillo en `/directorio`), R-11.1/R-11.3 (payload Gemini mock y confirmación previa) y R-12.3 (contenido del PDF exportado)
    - _Requisitos: R-01, R-02, R-05, R-06, R-07, R-09, R-10, R-11, R-12_

  - [ ] 8.2 Crear suite de pruebas de propiedad PHPUnit + eris (mín. 100 iteraciones)
    - Crear `tests/php/PropertyTest.php` como clase base con semilla fija para reproducibilidad en CI y etiqueta de trazabilidad `Feature: preverix-pmv, Property N: ...`
    - Crear tests para las propiedades PHP (Properties 1–17, 19–20):
      - `Property1_RechazoSinFuenteTest.php`
      - `Property2_TituloLiteralTest.php`
      - `Property3_SeparacionCargoPersonaTest.php`
      - `Property4_AntiInjectionTest.php`
      - `Property5_ClausuraSchemaTest.php`
      - `Property6_CorroboracionDominioUnicoTest.php`
      - `Property7_DominioRaizTest.php`
      - `Property8_EtiquetadoSugeridoTest.php`
      - `Property9_BloqueoFechasFaltantesTest.php`
      - `Property10_VigenciaAutomaticaTest.php`
      - `Property11_RechazoRedesSocialesTest.php`
      - `Property12_AislamientoDemoTest.php`
      - `Property13_AuditorVaciosTest.php`
      - `Property14_AuditorOrdenamientoTest.php`
      - `Property15_UnicidadExpedienteTest.php`
      - `Property16_CompletitudDirectorioTest.php`
      - `Property17_CamposMinimosSchemaTest.php`
      - `Property19_PlanR01OrdenamientoTest.php`
      - `Property20_PlanR01ExclusionesTest.php`
    - _Requisitos: R-01 a R-12 — INV-1 a INV-8_

  - [ ] 8.3 Crear pruebas Hypothesis para el servidor MCP (mín. 100 iteraciones)
    - Crear `tests/python/test_mcp_escritura.py` — verifica Property 18 con Hypothesis que ninguna herramienta del MCP ejecuta operaciones de escritura; usa `unittest.mock` para interceptar el cursor MySQL y verificar que todos los queries son `SELECT`
    - Crear `tests/python/test_mcp_exclusiones.py` — verifica que las consultas del MCP excluyen siempre personas `DEMO-` y afirmaciones con `estado_evidencia = 'Sugerido'`
    - _Requisitos: R-12.1, R-12.4 — INV-7_

  - [ ] 8.4 Checkpoint final — Verificar cobertura integral
    - Ejecutar toda la suite de tests PHPUnit (unitarios + propiedad) contra `preverix_test` y verificar que pasan
    - Ejecutar `pytest tests/python/` y verificar que las propiedades Hypothesis pasan
    - Verificar las 8 consultas de invariante (INV-1 a INV-8) contra la BD de test
    - Revisar que todas las 7 pantallas (`/expediente`, `/directorio`, `/extractor`, `/auditor`, `/estratega`, `/fuentes`, `/afirmaciones`) son accesibles sin errores HTTP 500
    - Asegurarse de que todos los tests pasan; preguntar al usuario si surgen dudas.

---

## Notes

- Las tareas marcadas con `*` son opcionales y pueden omitirse para un MVP más rápido; corresponden a pruebas de propiedad y unitarias
- Cada tarea referencia los requisitos específicos (`R-XX`) e invariantes (`INV-X`) que implementa para trazabilidad completa
- Los checkpoints aseguran validación incremental antes de avanzar al siguiente grupo
- El stack es fijo: PHP 8.x + MySQL 8.x (XAMPP), HTML/CSS/JS vanilla, Gemini API, MCP Python, n8n — ningún framework PHP ni JS
- Toda operación de BD usa PDO con sentencias preparadas (`prepare` + `execute`); prohibido concatenar variables de usuario en SQL
- El usuario MySQL `preverix_mcp_ro` solo tiene permiso `SELECT`; el MCP nunca puede modificar datos
- Las pruebas de propiedad usan **eris** para PHP y **Hypothesis** para Python; mínimo 100 iteraciones por propiedad
- Los datos de prueba para personas simuladas siempre usan el prefijo `DEMO-`

---

## Task Dependency Graph

```json
{
  "waves": [
    { "id": 0, "tasks": ["1.1"] },
    { "id": 1, "tasks": ["1.2", "1.3"] },
    { "id": 2, "tasks": ["1.4", "1.5", "1.6"] },
    { "id": 3, "tasks": ["1.7", "2.1", "3.1"] },
    { "id": 4, "tasks": ["2.2", "2.3", "3.2", "3.4", "3.9"] },
    { "id": 5, "tasks": ["2.4", "3.3", "3.5", "3.6", "3.7", "3.8", "3.10", "5.1"] },
    { "id": 6, "tasks": ["3.11", "3.12", "3.13", "3.14", "3.15", "3.18", "4.7"] },
    { "id": 7, "tasks": ["3.16", "3.17", "3.19", "4.1", "5.2", "5.3"] },
    { "id": 8, "tasks": ["3.20", "4.2", "4.3", "4.5", "4.6", "5.4", "6.1"] },
    { "id": 9, "tasks": ["4.4", "5.5", "5.6", "5.7", "6.2", "7.1"] },
    { "id": 10, "tasks": ["5.8", "5.9", "6.3", "6.4", "6.5", "7.2", "7.3"] },
    { "id": 11, "tasks": ["7.4", "7.5", "7.6", "8.1", "8.2"] },
    { "id": 12, "tasks": ["7.7", "7.8", "8.3"] },
    { "id": 13, "tasks": ["7.9", "8.4"] }
  ]
}
```
