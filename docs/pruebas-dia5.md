# Pruebas del Día 5 — Auditor, Mapa 3×3, Agente Estratega R01, Reporte P8 e Integración n8n

Fecha: 2026-12-08  
Entorno: XAMPP (PHP 8.x + MySQL 8.x) + API de Gemini (`gemini-3.5-flash-lite`) + `ngrok http 80` + n8n

> **Nota:** Las pruebas funcionales **A1 a A5** requieren ejecución interactiva sobre navegador, Gemini API y flujo n8n; sus veredictos quedan marcados como `[PENDIENTE]` hasta registrar los resultados observados. En la sección 2 se incluyen las verificaciones técnicas ejecutadas directamente en esta sesión.

---

## 1. Tabla de pruebas funcionales (A1 – A5)

| Prueba | Qué verifica | Resultado esperado | Resultado observado | Veredicto |
|---|---|---|---|---|
| **A1 — Auditor determinista y Mapa 3×3 (`app/auditor.php`, `app/mapa.php`)** | Contraste de las 9 celdas de `celda_matriz` contra `cargo` y `afirmacion` en PHP puro (sin IA). | Cada celda se clasifica en uno de los 5 estados oficiales; los vacíos se ordenan por prioridad/familia/nivel, muestran motivo/tarea correctiva y la frase de cierre no afirma cobertura total. | `[COMPLETAR: describir estados, total de vacíos y frase de cierre observados en P6]` | `[PENDIENTE]` |
| **A2 — Chat del Agente Estratega R01 con herramientas de solo lectura (`app/agente.php`, `app/herramientas_agente.php`)** | Consulta conversacional usando `MCP_DB_USER` (solo `SELECT`) y rechazo de escrituras. | El agente invoca `buscar_cargos`, `ver_afirmaciones`, `ver_vacios` o `ver_expediente`, muestra las herramientas invocadas en pantalla, cita códigos reales y rechaza cualquier orden de modificar/insertar en la BD. | `[COMPLETAR: describir herramientas invocadas y respuesta ante intento de escritura]` | `[PENDIENTE]` |
| **A3 — Generación, validación determinista y aceptación del Plan R01 (`app/validador_plan.php`, `app/agente.php`)** | Botón «Generar propuesta de Plan R01» + `validar_plan_r01()` + botón «Aceptar plan». | El JSON cumple 5–8 pasos, `afirmaciones_citadas` no vacío, `pertinencia` y `confianza` separados, y `simulado` en `DEMO-`. Al aceptar, se insertan acciones `Pendiente` en `accion`. | `[COMPLETAR: confirmar validación en PHP puro y conteo de filas insertadas en accion]` | `[PENDIENTE]` |
| **A4 — Reporte ejecutivo R01 imprimible (`app/reporte_r01.php`, `docs/reporte-r01.pdf`)** | Vista P8 consolidada en una página imprimible (`@media print`). | Muestra ficha del expediente, mapa 3×3, vacíos declarados, plan aceptado con citas y la advertencia obligatoria (*«El plan no garantiza una solicitud de cotización.»*). | `[COMPLETAR: confirmar exportación PDF y presencia de los 5 bloques]` | `[PENDIENTE]` |
| **A5 — Endpoints API y flujo n8n (`app/api/auditoria.php`, `app/api/informe.php`, `ngrok http 80`)** | Exposición vía `ngrok`, lectura `GET auditoria.php` y persistencia `POST informe.php` en `informes`. | `GET auditoria.php` retorna HTTP 200 con JSON de auditoría; `POST informe.php` valida `resumen <= 1000` y `total_vacios >= 0`, retorna HTTP 201 y el informe aparece en P6 (`app/mapa.php`). | `[COMPLETAR: confirmar códigos HTTP 200/201, registro en informes y exportación de n8n/flujo_auditoria.json]` | `[PENDIENTE]` |

---

## 2. Verificaciones técnicas ejecutadas en esta sesión

Comprobación de sintaxis PHP (`c:\xampp\php\php.exe -l`) sobre todos los archivos del Día 5:

- `app\auditor.php` → `No syntax errors detected`
- `app\validador_plan.php` → `No syntax errors detected`
- `app\agente.php` → `No syntax errors detected`
- `app\agente_cliente.php` → `No syntax errors detected`
- `app\herramientas_agente.php` → `No syntax errors detected`
- `app\mapa.php` → `No syntax errors detected`
- `app\reporte_r01.php` → `No syntax errors detected`
- `app\api\auditoria.php` → `No syntax errors detected`
- `app\api\informe.php` → `No syntax errors detected`
