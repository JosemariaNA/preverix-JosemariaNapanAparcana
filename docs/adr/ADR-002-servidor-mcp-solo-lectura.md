# ADR-002: Servidor MCP en Python estrictamente de solo lectura

**Estado:** Aceptado  
**Fecha:** 2026-12-05  
**Proyecto:** PREVERIX PMV — Motor de Inteligencia Comercial B2B (caso Minera Las Bambas)

---

## 1. Contexto

En PREVERIX, el **Agente Estratega R01** (orquestado en **n8n**) analiza la información del expediente de Minera Las Bambas para construir un plan de acción priorizado hacia la primera solicitud de cotización (**R01**) y exportar el reporte PDF. Para acceder a los cargos, afirmaciones y estado de la matriz 3×3 en MySQL, el flujo de n8n se conecta a un **servidor MCP en Python** (`mcp/servidor_mcp.py`).

Permitir que un agente de IA o un flujo automatizado escriba directamente en la base de datos operacional introduce riesgos críticos: podría alterar estados de evidencia (`Confirmado`, `Corroborado`), insertar afirmaciones sin fuente (violando **INV-1**), mezclar personas `DEMO-` en el directorio principal (violando **INV-7**) o eludir la confirmación humana exigida en el Extractor IA.

---

## 2. Decisión

El servidor MCP en Python se diseña y despliega como un servicio **estrictamente de solo lectura** en dos niveles complementarios:

1. **Aislamiento de credenciales en MySQL (`bd/usuarios.sql`):**
   - Se crea un usuario dedicado `preverix_mcp_ro` con privilegio exclusivo `SELECT` sobre la base `preverix`.
   - El servidor MCP (`mcp/servidor_mcp.py`) y sus herramientas (`mcp/herramientas/consultar_cargos.py`, `consultar_afirmaciones.py`, `consultar_matriz.py`) se conectan únicamente mediante las variables de entorno `MCP_DB_USER` y `MCP_DB_PASS`, nunca con `preverix_app`.
   - Cualquier intento de ejecutar `INSERT`, `UPDATE`, `DELETE` o DDL desde el MCP falla a nivel de motor MySQL por falta de permisos (verificado por la Propiedad 18 con Hypothesis).

2. **Superficie de herramientas limitada a consultas parametrizadas:**
   - El servidor MCP expone únicamente herramientas de lectura (`consultar_cargos`, `consultar_afirmaciones`, `consultar_matriz`), todas implementadas con `cursor.execute()` y marcadores `%s` (sin concatenación de strings).
   - Las consultas aplican por defecto los filtros de seguridad del motor: excluyen afirmaciones con `estado_evidencia = 'Sugerido'` y personas cuyo nombre comience con `DEMO-`, garantizando que el plan R01 del flujo `n8n/estratega_r01.json` solo utilice evidencia verificable.

---

## 3. Alternativas descartadas

- **Permitir escritura controlada al MCP (por ejemplo, guardar las acciones del plan R01 en la tabla `accion` desde Python):**  
  Descartada porque rompe el principio de separación de responsabilidades del PMV: toda escritura en MySQL debe pasar por la capa PHP donde residen las validaciones de esquema, `log_rechazo`, reglas de dominio único (INV-5) y confirmación humana.
- **Restringir la lectura únicamente en código Python manteniendo el usuario `preverix_app`:**  
  Descartada porque un bug en una herramienta, una modificación accidental o una inyección en parámetros podría ejecutar operaciones de escritura si la conexión tuviera privilegios `INSERT`/`UPDATE`/`DELETE`. La restricción debe estar garantizada por MySQL.
- **Conectar n8n directamente a MySQL sin servidor MCP:**  
  Descartada porque acoplaría los nodos de n8n a consultas SQL crudas y dispersaría las reglas de exclusión (`Sugerido`, `DEMO-`) fuera de un punto central auditable y testeable con `pytest` + `Hypothesis`.

---

## 4. Consecuencias

### Positivas
- **Inmutabilidad garantizada desde los agentes:** Ningún fallo de razonamiento del Agente Estratega ni error en n8n puede corromper evidencias, elevar estados ni violar los invariantes INV-1 a INV-8 en MySQL.
- **Superficie de ataque mínima:** Incluso ante una manipulación en el flujo de n8n, la cuenta `preverix_mcp_ro` impide físicamente cualquier modificación o borrado de datos.
- **Verificabilidad automática:** Permite validar la Propiedad 18 mediante pruebas de propiedad con Hypothesis (`tests/python/test_mcp_escritura.py`) asegurando que el 100 % de las consultas emitidas son `SELECT`.

### Negativas y trade-offs
- **Los agentes no pueden persistir resultados directamente:** Si el equipo comercial desea guardar en MySQL el plan R01 generado por n8n o registrar nuevas acciones en la tabla `accion`, la persistencia debe delegarse de vuelta a un endpoint/controlador PHP (`preverix_app`) o mostrarse directamente en la vista `/estratega` y en el PDF exportado.
- **Imposibilidad de registrar logs de uso del agente en BD desde el MCP:** Cualquier traza o error de ejecución del MCP debe registrarse en logs de archivo/stderr o ser capturado por n8n y los controladores PHP (`ERROR_FLUJO_N8N`), no en tablas de MySQL desde el propio servidor Python.
- **Gestión de dos conjuntos de credenciales:** Requiere mantener y rotar por separado `DB_USER`/`DB_PASS` (para PHP) y `MCP_DB_USER`/`MCP_DB_PASS` (para Python) en `.env` y en `bd/usuarios.sql`.
