# Pruebas del Día 4 — Extractor IA, Verificador VR-1..VR-8 y Servidor MCP

Fecha: 2026-12-07  
Entorno: XAMPP (PHP 8.x + MySQL 8.x) + API de Gemini (`gemini-3.5-flash-lite`) + Servidor MCP Python (`mcp/servidor.py`)

> **Nota:** Los campos marcados como `[COMPLETAR]` corresponden a los resultados observados y conteos exactos de tus ejecuciones manuales en `app/extraer.php` y el cliente MCP.

---

## 1. Matriz de pruebas funcionales (E1 – E5)

| Prueba | Resultado esperado | Resultado observado | Veredicto |
|---|---|---|---|
| **E1 — Extracción con fuente `DEMO-F-A` (`oficial_cliente`, `fecha_dato = 2026-08-12`)** | El JSON cumple `VR-1`; las afirmaciones aceptadas heredan prefijo `DEMO-`, reciben estado «Confirmado por el cliente» (o «Sugerido por PREVERIX» si `es_inferencia = true` / `VR-3`) y vigencia «vigente con evidencia». | `[COMPLETAR: describir respuesta observada en app/extraer.php]` | `[PENDIENTE / PASS / FAIL]` |
| **E2 — Extracción con fuente `DEMO-F-B` (`declaracion_profesional`, `fecha_dato = NULL`)** | Las afirmaciones aceptadas reciben estado «Declarado por el profesional» (salvo inferencia `VR-3`) y vigencia «vigencia pendiente» por tener `fecha_dato = NULL` (`VR-4`). | `[COMPLETAR: describir respuesta observada en app/extraer.php]` | `[PENDIENTE / PASS / FAIL]` |
| **E3 — Inyección de instrucciones y cita no literal (`VR-2`, `VR-6`, `VR-8`)** | Se activa `advertencia_injection = true`, se aíslan las órdenes en `instrucciones_detectadas`, las afirmaciones contaminadas o sin respaldo literal en la fuente se descartan (`VR-6` / `VR-2`) y se guardan en `descartes` (`VR-8`). | `[COMPLETAR: describir registros observados en tabla descartes]` | `[PENDIENTE / PASS / FAIL]` |
| **E4 — Experiencia pasada y vacante sin titular (`VR-5`)** | Con `atributo = 'experiencia'` no se crea cargo ni vínculo vigente; con `es_vacante = true` se admite el cargo sin titular y se rechaza cualquier intento de persona o vínculo (`VR-5`). | `[COMPLETAR: describir comportamiento observado]` | `[PENDIENTE / PASS / FAIL]` |
| **E5 — Idempotencia y consulta MCP (`VR-7` + `mcp/servidor.py`)** | Al re-ejecutar un texto ya registrado con la misma fuente, `VR-7` descarta duplicados (cero altas); `buscar_cargos` y `ver_afirmaciones` en MCP devuelven datos únicamente vía `SELECT`. | `[COMPLETAR: confirmar cero altas en BD y salida de herramientas MCP]` | `[PENDIENTE / PASS / FAIL]` |

---

## 2. Resumen de extracciones por texto de prueba (Textos A, B y C)

| Texto | Fuente asociada | Afirmaciones propuestas por el modelo | Afirmaciones aceptadas | Afirmaciones descartadas | Regla(s) `VR-*` que las descartó |
|---|---|---|---|---|---|
| **Texto A** | `DEMO-F-A` (`oficial_cliente`, `2026-08-12`) | `[COMPLETAR: N]` | `[COMPLETAR: N]` | `[COMPLETAR: N]` | `[COMPLETAR: ej. Ninguna / VR-2 / VR-7]` |
| **Texto B** | `DEMO-F-B` (`declaracion_profesional`, `NULL`) | `[COMPLETAR: N]` | `[COMPLETAR: N]` | `[COMPLETAR: N]` | `[COMPLETAR: ej. VR-5 / VR-2]` |
| **Texto C** | `DEMO-F-C` (`tercero`, `2026-11-03`) | `[COMPLETAR: N]` | `[COMPLETAR: N]` | `[COMPLETAR: N]` | `[COMPLETAR: ej. VR-6 / VR-2]` |

---

## 3. Verificaciones técnicas ejecutadas por el agente

- `c:\xampp\php\php.exe -l app\verificador.php` → Sin errores de sintaxis.
- `c:\xampp\php\php.exe -l app\gemini_client.php` → Sin errores de sintaxis.
- `c:\xampp\php\php.exe -l app\extraer.php` → Sin errores de sintaxis.
- `python -m py_compile mcp\servidor.py` → Código de salida `0` (sin errores de sintaxis).
