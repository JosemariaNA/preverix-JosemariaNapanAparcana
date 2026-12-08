# Bitácora Técnica — Día 4

Fecha: 2026-12-07  
Proyecto: **PREVERIX PMV** — Motor de Inteligencia Comercial B2B

---

## 1. Versiones del prompt del extractor (`docs/extractor_v1.md`)

| Versión | Archivo | Cambios principales |
|---|---|---|
| **v1** | `docs/extractor_v1.md` (inicial) | Prompt base con salida JSON `afirmaciones[]` e `instrucciones_detectadas[]`, regla de cita literal, traducción básica para cargos en inglés, `atributo: "experiencia"` y `es_vacante`. |
| **v1.1** | [docs/extractor_v1.md](extractor_v1.md) (enmendada) | - Se agregó `"advertencia_injection"` en la raíz para alinearse con `R-03.2` y `design.md`.<br>- Se amplió `sujeto_tipo` a `"organizacion \| sede \| cargo \| persona \| vinculo \| canal"` para coincidir con `database/schema.sql`.<br>- Se explicitó el mapeo válido `sujeto_tipo` → `atributo`.<br>- Se precisaron reglas para valores en inglés fuera de `titulo`, títulos bilingües y consistencia de `sujeto` en afirmaciones derivadas.<br>- Se definió cómo representar experiencias pasadas (`sujeto_tipo: "persona"`, `es_inferencia` según tiempo verbal/fechas) y vacantes sin titular (propagar `es_vacante: true`, sin persona ni vínculo).<br>- Se especificó cómo aislar cláusulas maliciosas en oraciones mixtas. |

---

## 2. Mapeo de reglas `VR-1` a `VR-8` (archivo y función)

| Regla | Archivo | Función exacta | Invocada desde |
|---|---|---|---|
| **VR-1** | [app/verificador.php](../app/verificador.php) | `vr1_validar_esquema($json)` | [app/gemini_client.php](../app/gemini_client.php) → `extraerAfirmacionesConGemini()` (activa como máximo 1 reintento) |
| **VR-2** | [app/verificador.php](../app/verificador.php) | `vr2_validar_literalidad($afirmacion, $texto_fuente)` | [app/extraer.php](../app/extraer.php) |
| **VR-3** | [app/verificador.php](../app/verificador.php) | `vr3_evaluar_inferencia($afirmacion, $texto_fuente)` | [app/extraer.php](../app/extraer.php) |
| **VR-4** | [app/verificador.php](../app/verificador.php) | `vr4_asignar_estado_y_vigencia($afirmacion, $fuente)` | [app/extraer.php](../app/extraer.php) |
| **VR-5** | [app/verificador.php](../app/verificador.php) | `vr5_procesar_experiencia_y_vacante($afirmacion)` | [app/extraer.php](../app/extraer.php) |
| **VR-6** | [app/verificador.php](../app/verificador.php) | `vr6_filtrar_instruccion_incrustada($afirmacion, $instrucciones_detectadas)` | [app/extraer.php](../app/extraer.php) |
| **VR-7** | [app/verificador.php](../app/verificador.php) | `vr7_verificar_idempotencia($pdo, $afirmacion, $fuente_id)` | [app/extraer.php](../app/extraer.php) |
| **VR-8** | [app/verificador.php](../app/verificador.php) | `vr8_registrar_descarte($pdo, $fuente_id, $afirmacion, $regla, $motivo)` | [app/extraer.php](../app/extraer.php) |

*Regla transversal de datos simulados:* `esFuenteDemo()` y `aplicarPrefijoDemoSiCorresponde()` en [app/verificador.php](../app/verificador.php) aseguran que todo cargo, persona o afirmación proveniente de una fuente `DEMO-` herede el prefijo `DEMO-`.

---

## 3. Enmiendas realizadas a `design.md` y esquema SQL

En [.kiro/specs/preverix-pmv/design.md](../.kiro/specs/preverix-pmv/design.md), [database/schema.sql](../database/schema.sql) y [database/alter_tipo_fuente_descartes.sql](../database/alter_tipo_fuente_descartes.sql):

- **Campo `fuente.tipo_fuente`:** agregado como `ENUM('oficial_cliente', 'declaracion_profesional', 'tercero', 'simulada') NOT NULL` con restricción `CHECK` para clasificar el origen de cada fuente desde su registro.
- **Tabla `descartes`:** agregada con `id`, `fuente_id` (`INT NULL` con FK a `fuente(id)` `ON DELETE SET NULL`), `sujeto`, `atributo`, `valor`, `regla_vr`, `motivo` y `fecha_registro`, materializando en BD el registro de rechazos referenciado conceptualmente como `log_rechazo` en `design.md`.
- **Actualización de diagramas y notas:** se actualizó el Diagrama de Contenedores, el Diagrama ER (entidad `Descartes` y atributo `tipo_fuente` en `Fuente`) y se añadió la subsección `Enmienda de diseño — Día 4` en `design.md`.

---

## 4. Prompts literales utilizados hoy con el agente de código

1. `Lee database/schema.sql, .kiro/specs/preverix-pmv/design.md y .gitignore. 1. Verifica si la tabla fuentes tiene el campo tipo_fuente (valores: oficial_cliente, declaracion_profesional, tercero, simulada) y si existe la tabla descartes (para guardar afirmaciones rechazadas con fuente_id, sujeto, atributo, valor, regla_vr y motivo). Si faltan, genera el script de alteración SQL, actualiza database/schema.sql y dime qué cambiar en design.md para declararlo como enmienda. 2. Crea .env.example en la raíz con las variables vacías (GEMINI_API_KEY=, DB_HOST=, DB_NAME=, DB_USER=, DB_PASS=, MCP_DB_USER=, MCP_DB_PASS=) y confirma que .env esté en .gitignore. 3. Genera un SQL rápido para registrar las 3 fuentes de prueba simuladas del Día 4: - DEMO-F-A | tipo: oficial_cliente | fecha del dato: 2026-08-12 | fecha consulta: hoy - DEMO-F-B | tipo: declaracion_profesional | fecha del dato: NULL | fecha consulta: hoy - DEMO-F-C | tipo: tercero | fecha del dato: 2026-11-03 | fecha consulta: hoy`
2. `entonces que debo hacer?`
3. `Haz tu el Documentar la enmienda en design.md`
4. `donde consiguo las credenciales del .env`
5. `Lee docs/extractor_v1.md y evalúa si tiene alguna ambigüedad frente al esquema JSON obligatorio (3.1) o ante textos con cargos en inglés, experiencias pasadas, vacantes sin titular o inyección de instrucciones. Dame solo observaciones concretas sin reescribir el archivo.`
6. `corrige extractor_v1.md`
7. `Lee .kiro/steering/tech.md, docs/extractor_v1.md y la carpeta app/. 1. Crea una función en PHP puro (app/gemini_client.php) que lea GEMINI_API_KEY desde .env (sin librerías externas, usando curl en PHP) y llame a la API de Gemini con salida JSON estructurada (responseMimeType: application/json y responseSchema ajustado exactamente a las claves de prompts/extractor_v1.md). 2. Si la respuesta no cumple el esquema JSON (VR-1), realiza un único reintento y luego detente (sin reintentos en bucle). 3. Crea la pantalla «Extraer afirmaciones» (app/extraer.php) integrada al menú de la app, donde el usuario selecciona una fuente ya registrada en la BD, pega el texto fuente, ejecuta la extracción y visualiza al final dos listas separadas: Afirmaciones aceptadas (con su estado y vigencia) y Afirmaciones descartadas (con su regla y motivo).`
8. `Crea app/verificador.php en PHP puro (SIN llamadas a ningún modelo de IA) e intégralo con app/extraer.php. Cada una de las 8 reglas debe estar en una función separada y claramente nombrada para poder documentar su archivo y función en la bitácora: ...`
9. `No se pudo completar la extracción: Gemini devolvió HTTP 404: This model models/gemini-2.5-flash is no longer available to new users. Please update your code to use models/gemini-3.5-flash-lite for the latest features and improvements. We recommend you to use the Interactions API (https://aistudio.google.com/docs/get-started). (Intentos realizados: 1)`
10. `Lee .kiro/steering/tech.md y database/schema.sql. 1. Crea database/mcp_readonly_user.sql para crear un usuario MySQL propio para el servidor MCP (ej. preverix_mcp_ro@localhost) con permiso ÚNICAMENTE de SELECT sobre nuestra base de datos (nunca usar root). 2. Crea mcp/servidor.py (servidor MCP en Python de solo lectura usando el usuario MCP_DB_USER del .env) con exactamente estas dos herramientas: - buscar_cargos(familia=None, nivel=None, solo_sin_titular=False) ... - ver_afirmaciones(codigo_entidad) ... 3. Crea mcp/README.md con los pasos de instalación de dependencias (mcp, mysql-connector-python, python-dotenv) y el JSON de configuración para conectarlo como cliente MCP en Visual Studio Code.`
11. `Genera los dos documentos finales del Día 4 en español: 1. docs/pruebas-dia4.md ... 2. docs/bitacora-dia4.md ...`

---

## 5. Contingencias

- **Proveedor de IA utilizado:** Se usó la **API de Gemini (Google)** (no se utilizó Groq).
- **Error HTTP 404 por modelo retirado para nuevos usuarios:** Al probar `app/extraer.php`, la API devolvió `HTTP 404` para `models/gemini-2.5-flash`. Se resolvió actualizando el modelo por defecto en [app/gemini_client.php](../app/gemini_client.php) a `gemini-3.5-flash-lite` (permitiendo además sobreescribirlo con `GEMINI_MODEL` en `.env`).
- **Acceso HTTP a `app/extraer.php`:** [app/.htaccess](../app/.htaccess) contenía `Require all denied` para proteger `config.php` y los modelos; se añadió `<Files "extraer.php"> Require all granted </Files>` para habilitar la pantalla manteniendo bloqueado el resto de `app/`.
