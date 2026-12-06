# Validación y Trazabilidad — PREVERIX PMV

Documento de verificación entre el documento base (`docs/D0.pdf`), la especificación Kiro (`.kiro/specs/preverix-pmv/requirements.md`, `design.md`, `tasks.md`) y los registros de arquitectura (`docs/adr/`).

---

## Bloque A — Del D0 a la especificación

| # | Requisito en D0 (Sección 2.5 / 2.6 / 2.8) | Regla del motor / referencia D0 | Identificador exacto en `requirements.md` | Criterios de aceptación cubiertos |
|---|---|---|---|---|
| 1 | R1 — Sin fuente, sin dato | Regla M1 (D0-E) | **R-01** — Rechazo de afirmaciones sin fuente | `R-01.1`, `R-01.2`, `R-01.3` |
| 2 | R2 — Cargo y persona son entidades separadas; título literal | Regla M2 y M3 (D0-E / D0-D7) | **R-02** — Separación de entidades cargo y persona | `R-02.1`, `R-02.2`, `R-02.3`, `R-02.4` |
| 3 | R3 — Resistencia a prompt injection en Extractor IA | Regla M4 (D0-E) | **R-03** — Resistencia a prompt injection | `R-03.1`, `R-03.2`, `R-03.3` |
| 4 | R4 — Corroboración exige al menos dos dominios raíz distintos | Regla M5 (D0-E) | **R-04** — Restricción de corroboración por dominio único | `R-04.1`, `R-04.2`, `R-04.3` |
| 5 | R5 — Inferencias del motor se etiquetan como sugerencias | Regla M6 (D0-E) | **R-05** — Etiquetado de inferencias del motor | `R-05.1`, `R-05.2`, `R-05.3` |
| 6 | R6 — Doble fecha obligatoria (`fecha_dato` y `fecha_consulta`) y vigencia 365 días | Sección 2.6 (D0-E) | **R-06** — Doble fecha obligatoria en fuentes y afirmaciones | `R-06.1`, `R-06.2`, `R-06.3`, `R-06.4` |
| 7 | R7 — Personas oficiales sin redes sociales (Ley N.° 29733) y simuladas con `DEMO-` | Sección 2.8 (D0-E) | **R-07** — Control de personas no oficiales y datos sensibles | `R-07.1`, `R-07.2`, `R-07.3`, `R-07.4` |
| 8 | R8 — Auditor emite reporte parcial con vacíos declarados y desempate | Decisión D0-D6 / Matriz 3×3 | **R-08** — Reporte parcial del Auditor con vacíos declarados | `R-08.1`, `R-08.2`, `R-08.3`, `R-08.4` |

*(Nota: `requirements.md` amplía además los requisitos funcionales de producto con **R-09** Expediente único, **R-10** Vista del directorio web, **R-11** Extractor IA con JSON Schema y **R-12** Agente Estratega R01 con MCP y exportación PDF).*

---

## Bloque B — Trazabilidad de invariantes (INV-1 a INV-8)

| Invariante | Descripción resumida | Requisito en `requirements.md` | Tabla / campo / componente exacto en `design.md` | Propiedad PBT asociada |
|---|---|---|---|---|
| **INV-1** | Toda afirmación tiene `fuente_id` válido y no nulo | **R-01** (`R-01.1`, `R-01.2`, `R-01.3`) | Tabla `Afirmacion` (`fuente_id INT FK` con `NOT NULL` hacia `Fuente.id`); notas de diseño INV-1 (`log_rechazo` con motivo `SIN_FUENTE`, HTTP 422 / HTTP 400 `fuente_id_requerido`); Componente A — Extractor IA. | Property 1 |
| **INV-2** | Separación estricta entre cargo y persona | **R-02** (`R-02.1`, `R-02.2`) | Tablas `Cargo` (`titulo_literal`), `Persona` (`nombre`) y `Vinculo` (`persona_id FK`, `organizacion_id FK`, `cargo_id FK`); notas de diseño INV-2 (sin FK directa entre `Cargo` y `Persona`). | Property 3 |
| **INV-3** | `titulo_literal` conservado byte a byte sin traducción ni recorte | **R-02** (`R-02.3`, `R-02.4`) | Tabla `Cargo` (`titulo_literal VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin`); notas de diseño INV-3 (comparación SHA-256 antes de confirmar). | Property 2 |
| **INV-4** | Prompt injection no eleva el estado por encima de `Reportado_por_tercero` | **R-03** (`R-03.1`, `R-03.2`, `R-03.3`) | Componente A — Extractor IA (`src/api/gemini_schema.json`, campo `advertencia_injection`, tope de `estado_propuesto` en `Reportado_por_tercero`, `campos_descartados`); Pantalla 3 `/extractor`. | Property 4, Property 5 |
| **INV-5** | Estado `Corroborado` exige al menos 2 dominios raíz distintos | **R-04** (`R-04.1`, `R-04.2`, `R-04.3`) | Tabla `Fuente` (`dominio_raiz`), tabla `afirmacion_fuente` (citada en notas INV-5), componentes `src/domain/EstadoEvidencia.php` y `src/domain/DominioRaiz.php` (`COUNT(DISTINCT dominio_raiz) < 2` → `Reportado_por_tercero`, código `DOMINIO_DUPLICADO`). | Property 6, Property 7 |
| **INV-6** | Doble fecha obligatoria (`fecha_dato` y `fecha_consulta`) e historial | **R-06** (`R-06.1`, `R-06.2`, `R-06.3`, `R-06.4`) | Tablas `Fuente` (`fecha_consulta`, `fecha_dato`) y `Afirmacion` (`fecha_dato`, `fecha_consulta`, `version`, `es_historico`); notas INV-6 (`NOT NULL`) y Vigencia automática (`Vigencia_pendiente` > 365 días, `log_vigencia`). | Property 9, Property 10 |
| **INV-7** | Personas `DEMO-` aisladas del directorio principal y siempre en `Sugerido` | **R-07** (`R-07.1`, `R-07.2`, `R-07.3`, `R-07.4`) | Tabla `Persona` (`nombre`, `es_simulado TINYINT(1)`); notas INV-7 (filtro `WHERE persona.es_simulado = 0` / `nombre NOT LIKE 'DEMO-%'` en `GET /api/directorio`); Pantalla 7 `/afirmaciones`; Componente C (`afirmaciones_excluidas.por_persona_demo`). | Property 11, Property 12, Property 20 |
| **INV-8** | Auditor emite reporte parcial con `vacios_declarados` cuando hay celdas sin cobertura | **R-08** (`R-08.1`, `R-08.2`, `R-08.3`, `R-08.4`) | Tablas `CeldaMatriz` (`familia`, `nivel`, `estado_investigacion`) y `Expediente` (`estado_hito`); Componente B — Auditor (`src/api/Auditor.php`, `GET /api/auditor/reporte`, campo `vacios_declarados`, `estado_hito_r00`); Pantalla 4 `/auditor`. | Property 13, Property 14 |

---

## Bloque C — Cinco correcciones a Kiro

| # | Qué generó Kiro | Por qué era incorrecto o insuficiente | Cómo quedó corregido |
|---|---|---|---|
| 1 | En `tasks.md`, solo listó tareas de vista para 5 pantallas (`/expediente`, `/directorio`, `/extractor`, `/auditor`, `/estratega`). | `design.md` exige **7 pantallas** (faltaban `/fuentes` y `/afirmaciones`), aunque el checkpoint final `8.4` sí intentaba verificar las 7 rutas. | Se agregaron las tareas `4.5` (`src/vistas/fuentes.php`) y `4.6` (`src/vistas/afirmaciones.php`) en `.kiro/specs/preverix-pmv/tasks.md` con sus filtros y alertas requeridas. |
| 2 | Omitió los endpoints `src/api/afirmaciones_api.php`, `src/api/fuentes_api.php`, el archivo `.htaccess` y un cargador de `.env` para PHP. | El requisito `R-01.3` exige `POST /api/afirmaciones` con HTTP `400` (`fuente_id_requerido`), y en XAMPP las rutas limpias y `getenv()` desde `.env` fallarían sin enrutador ni cargador. | Se incorporaron `.htaccess` y `composer.json` en `1.1`, `src/config/env.php` en `1.5`, y los endpoints `fuentes_api.php` y `afirmaciones_api.php` en `3.17`. |
| 3 | Solo incluyó pruebas de propiedad parciales y omitió `Properties 8, 11 y 16` y la clase `src/domain/DominioRaiz.php`. | `design.md` define 20 propiedades de corrección y exige 100 % de cobertura de ramas en `DominioRaiz.php`, además de probar el etiquetado `Sugerido por PREVERIX` (P8), rechazo de redes sociales (P11) y completitud del directorio (P16). | Se separó `src/domain/DominioRaiz.php` en `3.9` y se agregaron las tareas de prueba `3.6` (P11), `3.14` (P8), `4.4` (P16) y el listado completo en `8.2`. |
| 4 | En la tarea `1.2` (`bd/esquema.sql`), no especificó `afirmacion.etiqueta`, `persona.estado` ni las columnas de `log_rechazo` y `log_vigencia`. | `R-05.1` exige `etiqueta = 'Sugerido por PREVERIX'` y `R-07.4` consulta `persona.estado != 'Sugerido'`; sin esas columnas el DDL fallaría al ejecutar las consultas de invariante. | Se detallaron explícitamente `persona.estado`, `afirmacion.etiqueta`, `afirmacion_fuente` y los campos de `log_rechazo` y `log_vigencia` en la tarea `1.2`. |
| 5 | No contempló las pruebas de ejemplo/integración descritas en la sección *Testing Strategy* de `design.md` ni las dependencias `eris` / `hypothesis`. | Sin `composer.json` (`phpunit/phpunit`, `giorgiosironi/eris`) ni pruebas para `R-01.3`, `R-05.2`, `R-09.2`, `R-10.1/10.3`, `R-11.1/11.3` y `R-12.3`, no habría cobertura ejecutable de los criterios `EXAMPLE`. | Se añadieron las dependencias de testing en `1.1` y `7.2`, y la tarea `8.1` pasó a cubrir explícitamente `IntegracionEjemploTest.php`. |

---

## Bloque D — Registro de uso de IA

| Fecha | Herramienta / Agente | Propósito | Prompt literal utilizado |
|---|---|---|---|
| 2026-12-05 | Kiro | Generación inicial de especificación (`requirements.md`, `design.md`, `tasks.md` y steering) | Especificación base generada en `.kiro/specs/preverix-pmv/` a partir de `docs/D0.pdf`. |
| 2026-12-05 | Antigravity (Gemini) | Auditoría de brechas y generación de `tasks.md` completo en español | `A partir de requirements.md y design.md, genera tasks.md en español con tareas atómicas de implementación para construir la base MySQL, la aplicación PHP/HTML/CSS/JS en XAMPP, el extractor con Gemini, el servidor MCP en Python y el flujo en n8n. No ejecutes ni implementes código todavía. la tarea en kiro quedo incompleta, verifica si falta algo` |
| 2026-12-05 | Antigravity (Gemini) | Generación de registros de decisión de arquitectura (ADR-001 y ADR-002) | `Crea dos archivos ADR en docs/adr/ en español, cada uno con las cuatro secciones obligatorias (Contexto, Decisión, Alternativas descartadas y Consecuencias) aplicadas al caso PREVERIX: - docs/adr/ADR-001-cumplimiento-inv-1-y-historial.md: explica dónde se hace cumplir INV-1 (aplicación + llaves foráneas/NOT NULL en MySQL) y cómo se implementa el historial sin sobrescritura (INV-6). - docs/adr/ADR-002-servidor-mcp-solo-lectura.md: explica por qué el servidor MCP en Python es estrictamente de solo lectura y qué limitaciones o trade-offs implica frente a los agentes.` |
| 2026-12-05 | Antigravity (Gemini) | Generación de matriz de validación y `README.md` | `Crea docs/validacion.md con las 4 tablas exigidas en español: - Bloque A (Del D0 a la especificación): 8 filas mapeando R1..R8 del D0 con su identificador exacto en requirements.md. - Bloque B (Trazabilidad de invariantes): 8 filas mapeando INV-1..INV-8 con el requisito de requirements.md y la tabla/campo/componente exacto de design.md donde se cumple. Verifica que cada elemento citado exista realmente en ambos archivos. - Bloque C (Cinco correcciones a Kiro): deja la tabla de 5 filas lista con las columnas (Qué generó Kiro, Por qué era incorrecto o insuficiente, Cómo quedó corregido) para completar con las 5 correcciones realizadas. - Bloque D (Registro de uso de IA): incluye las herramientas y los prompts literales utilizados hoy. Además, genera README.md en la raíz con el nombre del equipo, integrantes, descripción del PMV en máximo 5 líneas y enlaces relativos a todos los documentos del repositorio.` |
