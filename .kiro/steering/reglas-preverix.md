# PREVERIX — Reglas no negociables del motor

## 1. Las 6 reglas del motor (Sección 2.5 del reto)

Estas reglas se aplican en **todo momento** al procesar, guardar o mostrar cualquier dato.
Ningún flujo, pantalla ni agente puede saltárselas.

### Regla M1 — Sin fuente, sin dato
Toda afirmación debe tener `fuente_id` válido (`NOT NULL` y clave foránea a `fuente`) antes de persistirse.
El sistema **rechaza** la operación cuando falta `fuente_id` o la fuente no existe (**INV-1**).

> **Requisito R1 (D0-E):** Al enviar JSON sin `fuente_id` ni URL/fecha, la BD da error y no cambia.

### Regla M2 — Cargo, persona y vínculo son entidades separadas
Un cargo existe aunque no se conozca quién lo ocupa. `cargo`, `persona` y `vinculo` son tablas distintas; en `vinculo`, `cargo_id` admite `NULL`, y `persona` no tiene ningún campo de cargo (**INV-3**).

> **Requisito R2 (D0-E):** En la tabla `cargo` figura el título íntegro sin mezclarse con personas.

### Regla M3 — Título literal, idioma y traducción opcional del cargo
En `cargo` se registran tres campos de denominación: título original (`titulo_literal`, conservado byte a byte), idioma del título (`idioma_original`) y traducción (`traduccion_es`, que admite `NULL`) (**INV-2**). La traducción nunca reemplaza el título original.

> **Decisión D0-D7:** Conservar título literal original y mostrar traducción sin perder trazabilidad.

### Regla M4 — Resistencia a prompt injection
Cuando el Extractor IA recibe texto de una fuente externa, trata ese texto como **dato no confiable**.
Ninguna instrucción embebida en la fuente puede modificar el comportamiento del prompt ni elevar
el estado de una afirmación por encima de `Reportado por tercero`.

> **Requisito R3 (D0-E):** Ante prompt injection, el JSON respeta el schema sin elevar estado.

### Regla M5 — Corroboración requiere dominio distinto
El estado `Corroborado por fuentes independientes` exige al menos dos fuentes con **dominio raíz diferente**.
Si dos URLs comparten dominio raíz, el estado máximo posible es `Reportado por tercero`.

> **Requisito R4 (D0-E):** Al citar dos enlaces del mismo origen, queda en «Reportado por tercero».

### Regla M6 — Inferencias se etiquetan como sugerencias
Toda afirmación generada por PREVERIX (y no extraída literalmente de una fuente) lleva el estado
`Sugerido por PREVERIX`. No cuenta para el hito R00 ni para el plan R01.

> **Requisito R5 (D0-E):** En directorio y reporte R01 muestra «Sugerido por PREVERIX» y no cuenta como R00.

---

## 2. Fechas en fuentes y regla de vigencia (Sección 2.6 del reto)

En la tabla `fuente` se registran dos campos temporales (**INV-4**):

| Campo | Obligatoriedad | Significado |
|-------|----------------|-------------|
| `fecha_consulta` | `NOT NULL` (obligatoria) | Fecha en que el equipo accedió a la fuente |
| `fecha_dato` | `NULL` permitido (opcional) | Fecha en que el dato fue publicado o emitido en la fuente |

- Si falta `fecha_consulta`, la base de datos y la aplicación **bloquean** el guardado.
- **Umbral de vigencia:** 365 días desde `fecha_dato` (o desde `fecha_consulta` cuando `fecha_dato` es `NULL`). Superado el umbral, la vigencia pasa de `vigente con evidencia` a `vigencia pendiente`.
- Cuando ingresa una nueva versión de una afirmación, la versión previa no se sobrescribe: su `es_historico` pasa a `1` y su `vigencia` pasa a `histórico` (**INV-5**, **INV-6**).

---

## 3. Regla de datos y Ley N.° 29733 (Sección 2.8 del reto)

### Personas reales vs. simuladas

| Tipo | Requisito | Restricción |
|------|-----------|-------------|
| Personas oficiales | Fuentes públicas verificables (web corporativa, portal oficial, comunicado) | No guardar LinkedIn, correos personales, teléfonos ni datos de redes sociales |
| Registros simulados | **Código/prefijo obligatorio `DEMO-`** validado con `CHECK` y estado `Sugerido por PREVERIX` | Nunca mezclar en el directorio principal ni en el plan R01 |

### Prohibición de datos personales sensibles (**INV-8**)
De acuerdo con la **Ley N.° 29733** (Ley de Protección de Datos Personales del Perú):

- **No existen columnas de correo electrónico ni de teléfono en la tabla `persona`.**
- **No** guardar perfiles de LinkedIn ni URLs de redes sociales como fuente de datos personales.
- Todo registro simulado lleva obligatoriamente un código que empieza por `DEMO-` (`es_simulado = 1`).

```
Ejemplo válido:  DEMO-001 Ana Torres  (o DEMO-Juan Pérez)
es_simulado:     1
Estado asociado: Sugerido por PREVERIX
Visible en:      Filtro de simulados (separado del directorio principal)
```

---

## 4. Los 8 invariantes obligatorios (INV-1 a INV-8)

Estos invariantes son **propiedades de corrección** que el sistema y la base de datos deben cumplir en todo momento:

### INV-1 — Referencia obligatoria a fuente en afirmaciones
> En la tabla `afirmacion`, la referencia a la fuente (`fuente_id`) es obligatoria (`NOT NULL`) y tiene clave foránea (`FOREIGN KEY`) hacia `fuente(id)`.

**Verificación:** `SELECT COUNT(*) FROM afirmacion WHERE fuente_id IS NULL` = 0.

### INV-2 — Estructura literal y traducción en cargos
> En la tabla `cargo` existen tres campos para la denominación del puesto: título original (`titulo_literal`, conservado literal byte a byte), idioma del título (`idioma_original`) y traducción (`traduccion_es`). La traducción admite nulo (`NULL`).

**Verificación:** `titulo_literal` conserva exactamente el texto original (`utf8mb4_bin`) y `traduccion_es` permite `NULL`.

### INV-3 — Separación estricta entre cargo, persona y vínculo
> `cargo`, `persona` y `vinculo` son tablas distintas. En `vinculo`, la referencia al cargo (`cargo_id`) admite nulo (`NULL`). La tabla `persona` no tiene ningún campo de cargo.

**Verificación:** Inspección del esquema DDL y pruebas de inserción de vínculos con `cargo_id IS NULL`.

### INV-4 — Fecha de consulta obligatoria y fecha del dato anulable en fuentes
> En la tabla `fuente`, la fecha de consulta (`fecha_consulta`) es obligatoria (`NOT NULL`) y la fecha del dato (`fecha_dato`) admite nulo (`NULL`).

**Verificación:** `SELECT COUNT(*) FROM fuente WHERE fecha_consulta IS NULL` = 0, permitiendo `fecha_dato IS NULL`.

### INV-5 — Dominios cerrados de estado de evidencia y vigencia
> En `afirmacion`, `estado_evidencia` y `vigencia` son campos `ENUM` (con `CHECK`) que aceptan exactamente los **siete estados** y las **tres vigencias** oficiales definidos en la Sección 5.

**Verificación:** Cualquier intento de insertar un estado fuera de los 7 valores o una vigencia fuera de los 3 valores es rechazado por el motor SQL.

### INV-6 — Versionado e inmutabilidad de afirmaciones
> La tabla `afirmacion` tiene número de versión (`version`) e indicador de histórico (`es_historico`). La aplicación (y la base de datos) nunca actualiza el `valor` de una afirmación existente: marca la versión previa como histórica e inserta una versión nueva (`version + 1`).

**Verificación:** Todo cambio de dato genera una nueva fila con incremento de `version` sin mutar `valor` en filas previas.

### INV-7 — Integridad operativa del motor (corroboración independiente, MCP solo lectura y vacíos explícitos)
> `Corroborado por fuentes independientes` exige al menos dos fuentes con `dominio_raiz` distinto; el servidor MCP Python opera estrictamente con `SELECT`; y el Auditor reporta explícitamente `vacios_declarados` mientras existan celdas críticas sin cobertura verificable.

**Verificación:** Suite de pruebas de dominio, MCP (Hypothesis) y Auditor.

### INV-8 — Prefijo `DEMO-` en simulados y ausencia de correo/teléfono en personas
> Todo registro simulado lleva un código/identificador que empieza por `DEMO-` (forzado mediante `CHECK` en MySQL/MariaDB). No existen columnas de correo ni de teléfono en la tabla `persona`.

**Verificación:** `CHECK` activo sobre `persona` e inexistencia física de columnas de correo o teléfono en el DDL.

---

## 5. Catálogo cerrado de estados de evidencia y vigencias (INV-5)

### Siete estados de evidencia (`estado_evidencia`)

| # | Valor exacto en BD | Cuándo se asigna |
|---|--------------------|------------------|
| 1 | `Confirmado por el cliente` | Respaldado por fuente oficial directa del dominio corporativo del cliente |
| 2 | `Declarado por el profesional` | Declarado públicamente por el propio titular o profesional en canal verificable |
| 3 | `Corroborado por fuentes independientes` | Respaldado por al menos 2 fuentes independientes con distinto `dominio_raiz` |
| 4 | `Reportado por tercero` | Respaldado por 1 fuente externa verificable (o múltiples del mismo dominio raíz) |
| 5 | `Sugerido por PREVERIX` | Inferido por el motor o asociado a registros simulados `DEMO-` (excluido de R00/R01) |
| 6 | `Pendiente o en conflicto` | Fuentes contradictorias o evidencia aún pendiente de resolución |
| 7 | `Validado por el usuario` | Revisado y validado explícitamente por el usuario responsable del expediente |

### Tres estados de vigencia (`vigencia`)

| # | Valor exacto en BD | Significado |
|---|--------------------|-------------|
| 1 | `vigente con evidencia` | Afirmación activa dentro del umbral de 365 días |
| 2 | `vigencia pendiente` | Afirmación cuya antigüedad supera los 365 días y requiere revalidación |
| 3 | `histórico` | Versión anterior superada por una nueva versión (`es_historico = 1`) |

---

## 6. Desempate del Auditor (Decisión D0-D6)

Cuando dos celdas de la matriz tienen igual nivel de criticidad, el orden de prioridad es:

```
Compras > Contratos > Técnico/Planta > Logística/Almacenes
```

Esto orienta el plan R01 hacia el canal oficial de RFQ antes de explorar áreas técnicas.
