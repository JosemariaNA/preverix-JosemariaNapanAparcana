# Bitácora Técnica — Día 5

Fecha: 2026-12-08  
Proyecto: **PREVERIX PMV** — Motor de Inteligencia Comercial B2B

---

## 1. Ruta elegida

- **Ruta elegida:** **Ruta A — Agente dentro de la aplicación PHP con *function calling* de Gemini** (`app/agente_cliente.php`, `app/agente.php`, `app/herramientas_agente.php` y `app/validador_plan.php`).
- **Justificación breve:**
  - Aprovecha directamente la arquitectura PHP 8.x + MySQL 8.x (XAMPP) y la integración cURL con la API de Gemini (`app/gemini_client.php`) ya implementada en el Día 4, sin depender de un orquestador externo para el chat ni para la generación del Plan R01 en la pantalla P7 (`app/agente.php`).
  - Mantiene el aislamiento de seguridad en la propia aplicación: todas las consultas del agente pasan por `app/herramientas_agente.php` usando exclusivamente `MCP_DB_USER` (solo `SELECT`, prohibiendo `root`), con un límite de 5 iteraciones de herramienta en `app/agente_cliente.php`.
  - Permite validar de forma determinista en PHP puro (`validar_plan_r01()` en `app/validador_plan.php`) antes de que el usuario acepte el plan y lo persista en la tabla `accion`, dejando la integración con n8n desacoplada a través de endpoints REST ligeros (`app/api/auditoria.php` y `app/api/informe.php`).

---

## 2. Versiones del prompt del agente

| Versión | Archivo | Estado / Cambios principales |
|---|---|---|
| **v1** | [prompts/estratega_v1.md](../prompts/estratega_v1.md) | Versión inicial (`v1`). Define el rol del **Agente Estratega R01**, las 4 herramientas de solo lectura (`buscar_cargos`, `ver_afirmaciones`, `ver_vacios`, `ver_expediente`), las 7 reglas obligatorias de negocio/seguridad y el formato JSON estricto del Plan R01 (`plan_r01`, `vacios_que_limitan_el_plan`, `advertencia`). |
| **v2** | *(No existe `prompts/estratega_v2.md`)* | No se ha creado una versión `v2` en el repositorio. En [app/agente_cliente.php](../app/agente_cliente.php) (`cargarPromptEstrategaV1()`), el sistema carga la sección `## Prompt del sistema` de `prompts/estratega_v1.md` y, cuando `$modoPlanJson === true`, añade únicamente una instrucción puntual para devolver JSON puro sin bloques markdown. |

---

## 3. Ubicación exacta en código (Auditor determinista y Validador del Plan R01)

| Componente / Regla | Archivo | Función / Constante exacta | Detalle observado en código |
|---|---|---|---|
| **Auditor determinista — 5 estados** | [app/auditor.php](../app/auditor.php) | `auditor_clasificar_celda(bool $aplica, array $afirmacionesVigentes): string` | Clasifica cada celda en uno de los 5 estados oficiales: `No aplica` (`AUDITOR_ESTADO_NO_APLICA`), `Sin evidencia` (`AUDITOR_ESTADO_SIN_EVIDENCIA`), `Solo sugerida` (`AUDITOR_ESTADO_SOLO_SUGERIDA`), `Evidencia parcial` (`AUDITOR_ESTADO_EVIDENCIA_PARCIAL`) y `Con evidencia del cliente` (`AUDITOR_ESTADO_CON_EVIDENCIA_CLIENTE`). |
| **Auditor determinista — Matriz 3×3 y frase de cierre** | [app/auditor.php](../app/auditor.php) | `auditar_matriz(PDO $pdo): array` | Contrasta `celda_matriz` contra `cargo` y `afirmacion` (`es_historico = 0`, `vigencia = 'vigente con evidencia'`), ordena los vacíos por prioridad/familia/nivel y construye `mensaje_cierre`: usa `AUDITOR_MENSAJE_SIN_VACIOS` (*«Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos»*) si `total_vacios === 0`, o el mensaje de *«Vacíos declarados: N celda(s)... Ninguna fuente registrada prueba cobertura total.»* en caso contrario. |
| **Auditor determinista — Detalle y consultas D0** | [app/auditor.php](../app/auditor.php) | `auditor_detalle_vacio(...)` y `auditor_consultas_d0(...)` | Genera `motivo`, `tarea_correctiva` y las consultas ES/EN de D0 (Sección F) para las 3 celdas críticas (`Compras\|Jefatura`, `Contratos\|Jefatura`, `Compras\|Operativo`). |
| **Validación del Plan R01** | [app/validador_plan.php](../app/validador_plan.php) | `validar_plan_r01(string\|array $json): array` (auxiliar: `limpiarCercasJsonPlan(string $texto): string`) | Verifica en PHP puro (sin IA) las claves raíz (`plan_r01`, `vacios_que_limitan_el_plan`, `advertencia`), entre 5 y 8 pasos, `afirmaciones_citadas` no vacío, separación y dominios válidos de `pertinencia` (`alta\|media\|baja`) y `confianza` (7 estados oficiales + `Sin evidencia`), y tipos booleanos en `es_verificacion` y `simulado`. Invocada desde [app/agente.php](../app/agente.php). |

---

## 4. Enmiendas a `design.md`

- **Tabla `informes`:**
  - Ya incorporada en [.kiro/specs/preverix-pmv/design.md](../.kiro/specs/preverix-pmv/design.md) dentro del Diagrama ER (`Informes`, líneas 176–181) y en la subsección *«Enmienda de diseño — Tabla `informes` (resúmenes n8n)»* (líneas 222–225), así como en [database/schema.sql](../database/schema.sql) (líneas 350–357): `id`, `resumen` (`TEXT NOT NULL` con `CHECK` no vacío), `total_vacios` (`INT NOT NULL DEFAULT 0` con `CHECK >= 0`) y `fecha_generacion` (`DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`).
- **Endpoints `app/api/auditoria.php` y `app/api/informe.php`:**
  - Implementados en código en el commit `b399cd0` para la integración con n8n:
    - `GET` [app/api/auditoria.php](../app/api/auditoria.php): ejecuta `auditar_matriz($pdo)` y devuelve JSON (`ok`, `celdas`, `vacios`, `total_vacios`, `mensaje_cierre`, `resumen_estados`).
    - `POST` [app/api/informe.php](../app/api/informe.php) (`procesar_guardado_informe()`): valida `resumen` (obligatorio, texto no vacío, máximo 1000 caracteres) y `total_vacios` (entero `>= 0`), inserta en `informes` con sentencia preparada PDO y responde HTTP `201`.
  - *Nota de documentación:* Estos dos endpoints ya existen en `app/api/`, pero aún no figuran listados explícitamente en el texto de [.kiro/specs/preverix-pmv/design.md](../.kiro/specs/preverix-pmv/design.md).

---

## 5. Decisiones sobre n8n

- **Conexión entre n8n y XAMPP local:**
  - Se incorporó `ngrok.exe` en la raíz del repositorio para exponer el servidor Apache/XAMPP local mediante `ngrok http 80` y permitir que n8n consuma `GET /preverix-JosemariaNapanAparcana/app/api/auditoria.php` y envíe el resumen ejecutivo a `POST /preverix-JosemariaNapanAparcana/app/api/informe.php`.
  - Los resúmenes guardados en `informes` se muestran en la pantalla P6 ([app/mapa.php](../app/mapa.php), últimos 10 registros).
- **Resumen de los 5 nodos de `n8n/flujo_auditoria.json`:**
  - **Brecha detectada:** El archivo `n8n/flujo_auditoria.json` **no existe** todavía en el repositorio, por lo que no es posible documentar sus 5 nodos a partir de la exportación real sin inventar nombres o parámetros.
  - `[PENDIENTE: exportar el flujo desde n8n sin credenciales a n8n/flujo_auditoria.json y completar aquí la tabla con los 5 nodos]`.

---

## 6. Prompts usados con el agente de código

> **Nota:** El historial literal de los prompts enviados al agente de código en sesiones anteriores no está guardado en el repositorio. Se dejan los bloques listos para completar con los textos exactos enviados, junto con el alcance implementado en código.

1. **Auditor y Mapa 3×3 (`app/auditor.php`, `app/mapa.php`):**
   - `[COMPLETAR: pegar el prompt literal usado para implementar el auditor determinista de 5 estados, la frase de cierre y la pantalla P6 · Auditor y Mapa]`
2. **Herramientas de solo lectura (`app/herramientas_agente.php`, `mcp/servidor.py`):**
   - `[COMPLETAR: pegar el prompt literal usado para implementar las 4 herramientas de solo lectura con MCP_DB_USER y consultas SELECT]`
3. **Agente R01, Validador y Reporte PDF (`app/agente_cliente.php`, `app/agente.php`, `app/validador_plan.php`, `app/reporte_r01.php`, `prompts/estratega_v1.md`):**
   - `[COMPLETAR: pegar el prompt literal usado para implementar el Agente Estratega R01 con function calling, el validador validar_plan_r01() y la vista imprimible P8 · Reporte R01]`
4. **Endpoints para n8n y tabla `informes` (`app/api/auditoria.php`, `app/api/informe.php`, `database/schema.sql`):**
   - `[COMPLETAR: pegar el prompt literal usado para crear la tabla informes, los endpoints GET auditoria.php y POST informe.php, y la integración con n8n/ngrok]`
