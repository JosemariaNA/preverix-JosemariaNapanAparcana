# ADR-001: Cumplimiento de INV-1 e historial sin sobrescritura (INV-6)

**Estado:** Aceptado  
**Fecha:** 2026-12-05  
**Proyecto:** PREVERIX PMV — Motor de Inteligencia Comercial B2B (caso Minera Las Bambas)

---

## 1. Contexto

PREVERIX recopila datos de fuentes abiertas sobre cargos, sedes y canales de compra en clientes corporativos grandes para habilitar el primer hito comercial (**R00**) y preparar la primera solicitud de cotización (**R01**). En inteligencia comercial B2B, el principal riesgo operativo es acumular afirmaciones huérfanas (sin origen verificable) o perder la trazabilidad de cómo evolucionó un dato en el tiempo cuando cambia un titular o vence una fuente.

Para evitarlo, el motor establece dos invariantes no negociables:
- **INV-1 (Integridad de fuente):** Ninguna afirmación puede existir sin un `fuente_id` válido que apunte a una fila existente en `fuente` con URL no nula y `fecha_consulta` no nula (`SELECT COUNT(*) FROM afirmacion WHERE fuente_id IS NULL = 0`).
- **INV-6 (Doble fecha obligatoria e historial sin sobrescritura):** Todo registro en `fuente` y `afirmacion` exige `fecha_dato` y `fecha_consulta` no nulas, y el sistema conserva la evolución de las afirmaciones sin destruir versiones previas, marcando automáticamente como `Vigencia_pendiente` las que superen los 365 días desde `fecha_dato`.

---

## 2. Decisión

Se adopta una estrategia de **defensa en profundidad en dos capas** (aplicación PHP + esquema MySQL InnoDB) para INV-1, combinada con un **modelo de versionado append-only** para el historial de afirmaciones e INV-6:

1. **Cumplimiento de INV-1 en capa de aplicación (PHP):**
   - En `src/api/afirmaciones_api.php`, toda petición `POST /api/afirmaciones` sin el campo `fuente_id` es rechazada de inmediato con HTTP `400` y `{"error": "fuente_id_requerido"}`.
   - En `src/modelos/afirmacion.php` (`Afirmacion::crear()`) y `src/controladores/guardar_afirmacion.php`, antes de ejecutar el `INSERT`, se verifica mediante sentencia preparada PDO que `fuente_id` exista en la tabla `fuente`. Si no existe o es inválido, se bloquea la inserción, se responde HTTP `422` y se registra el rechazo en `log_rechazo` con motivo `SIN_FUENTE`.
   - En el flujo del Extractor IA (`src/controladores/procesar_extraccion.php`), aunque Gemini devuelva `fuente_id: null` en la propuesta previa, el controlador crea primero el registro en `fuente` mediante `Fuente::crear()` y solo con la clave primaria resultante persiste en `afirmacion`.

2. **Cumplimiento de INV-1 en base de datos (MySQL 8.x InnoDB):**
   - La columna `afirmacion.fuente_id` se declara `INT NOT NULL` con restricción `FOREIGN KEY (fuente_id) REFERENCES fuente(id)`.
   - De este modo, incluso si un script o fallo de controlador intentara omitir la validación PHP, el motor InnoDB rechaza físicamente la fila.

3. **Historial sin sobrescritura y doble fecha (INV-6):**
   - Las tablas `fuente` y `afirmacion` declaran `fecha_dato DATE NOT NULL` y `fecha_consulta DATE NOT NULL` en `bd/esquema.sql`; la ausencia de cualquiera de ambas dispara `FECHA_FALTANTE` (HTTP `422`) en PHP y bloqueo `NOT NULL` en MySQL.
   - La tabla `afirmacion` incluye las columnas `version INT` y `es_historico TINYINT(1)`. Cuando aparece nueva evidencia para un mismo sujeto y atributo, no se sobrescribe el valor ni las fechas de la fila original: la fila previa se marca con `es_historico = 1` y se inserta una nueva fila con `version + 1`, `es_historico = 0` y su propio `fuente_id`, `fecha_dato` y `fecha_consulta`.
   - El proceso diario `src/jobs/actualizar_vigencia.php` actualiza a `Vigencia_pendiente` las afirmaciones con `DATEDIFF(NOW(), fecha_dato) > 365` sin alterar `fecha_dato`, `fecha_consulta` ni `fuente_id`, dejando constancia en `log_vigencia` (`afirmacion_id`, `fecha_dato_anterior`, `fecha_ejecucion`).

---

## 3. Alternativas descartadas

- **Validar `fuente_id` y fechas únicamente en PHP (sin `NOT NULL` ni `FOREIGN KEY` en MySQL):**  
  Descartada porque cualquier error en un controlador futuro, migración manual o carga directa por SQL podría introducir afirmaciones sin fuente o sin fechas, rompiendo INV-1 e INV-6.
- **Validar únicamente con restricciones de MySQL (sin validación previa en PHP):**  
  Descartada porque las excepciones genéricas de PDO (`SQLSTATE[23000]`) no permiten distinguir limpiamente entre `SIN_FUENTE`, `FECHA_FALTANTE` y `FUENTE_ID_REQUERIDO`, ni garantizan el registro estructurado en `log_rechazo`.
- **Actualizar filas de `afirmacion` in-place (`UPDATE valor = ..., fuente_id = ...`) al cambiar un cargo o titular:**  
  Descartada porque destruye la evidencia histórica, impide auditar qué fuente respaldaba la versión anterior y mezcla fechas de publicación distintas en un mismo registro.
- **Tabla de auditoría paralela mediante triggers de MySQL:**  
  Descartada para el PMV porque oculta la lógica fuera del código PHP, complica el mantenimiento en XAMPP y hace más difícil consultar versiones vigentes vs. históricas desde el Auditor y el MCP.

---

## 4. Consecuencias

### Positivas
- **Garantía estricta de trazabilidad:** Es imposible persistir una afirmación huérfana o sin fechas de vigencia, tanto por vía HTTP como por acceso directo a MySQL.
- **Auditoría completa de rechazos y vigencia:** Cada intento fallido queda documentado en `log_rechazo` y cada vencimiento de 365 días en `log_vigencia`, facilitando la depuración y las pruebas de propiedad (Properties 1, 9 y 10).
- **Preservación de evidencia pasada:** El equipo comercial puede reconstruir cambios de titulares o canales en Minera Las Bambas sin perder el respaldo documental previo.

### Negativas y trade-offs
- **Orden estricto de inserción:** Todo flujo (incluido el Extractor IA) debe persistir primero `fuente` y luego `afirmacion`, lo que añade un paso transaccional en los controladores.
- **Crecimiento de la tabla `afirmacion`:** Al no sobrescribir filas, el volumen de registros crece con cada actualización; las consultas del Directorio, Auditor y MCP deben filtrar explícitamente `es_historico = 0` para no contar versiones superadas.
- **Dependencia de limpieza en pruebas:** Los tests de integración y de propiedad deben crear o referenciar una `fuente` válida antes de probar inserciones en `afirmacion`.
