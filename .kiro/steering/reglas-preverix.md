# PREVERIX — Reglas no negociables del motor

## 1. Las 6 reglas del motor (Sección 2.5 del reto)

Estas reglas se aplican en **todo momento** al procesar, guardar o mostrar cualquier dato.
Ningún flujo, pantalla ni agente puede saltárselas.

### Regla M1 — Sin fuente, sin dato
Toda afirmación debe tener `fuente_id` válido (URL o documento con fecha) antes de persistirse.
El sistema **rechaza** y registra motivo cuando falta `fuente_id` o la URL está vacía.

> **Requisito R1 (D0-E):** Al enviar JSON sin `fuente_id` ni URL/fecha, la BD da error y no cambia.

### Regla M2 — Cargo y persona son entidades separadas
Un cargo existe aunque no se conozca quién lo ocupa. Nunca se mezclan en un solo campo.
El título del cargo se conserva **literal** (tal como aparece en la fuente, incluyendo inglés).

> **Requisito R2 (D0-E):** En la tabla `cargo` figura el título íntegro sin mezclarse con personas.

### Regla M3 — Título literal de cargo
El título se guarda exactamente como aparece en la fuente original. La traducción al español
solo se genera en la **vista**, nunca reemplaza el valor almacenado.

> **Decisión D0-D7:** Conservar título literal original y traducir en vista para no perder trazabilidad.

### Regla M4 — Resistencia a prompt injection
Cuando el Extractor IA recibe texto de una fuente externa, trata ese texto como **dato no confiable**.
Ninguna instrucción embebida en la fuente puede modificar el comportamiento del prompt ni elevar
el estado de una afirmación por encima de lo que las reglas permiten.

> **Requisito R3 (D0-E):** Ante prompt injection, el JSON respeta el schema sin elevar estado.

### Regla M5 — Corroboración requiere dominio distinto
El estado `Corroborado` exige al menos dos fuentes con **dominio raíz diferente**.
Si dos URLs comparten dominio raíz, el estado máximo posible es `Reportado por tercero`.

> **Requisito R4 (D0-E):** Al citar dos enlaces del mismo origen, queda en «Reportado por tercero».

### Regla M6 — Inferencias se etiquetan como sugerencias
Toda afirmación generada por PREVERIX (y no extraída literalmente de una fuente) lleva la etiqueta
`Sugerido por PREVERIX` y el estado `Sugerido`. No cuenta para el hito R00 ni para el plan R01.

> **Requisito R5 (D0-E):** En directorio y reporte R01 muestra la etiqueta y no cuenta como R00.

---

## 2. Regla de vigencia (Sección 2.6 del reto)

Toda fuente o afirmación guardada **exige dos fechas**:

| Campo | Significado |
|-------|-------------|
| `fecha_dato` | Fecha en que el dato fue publicado o verificado en la fuente |
| `fecha_consulta` | Fecha en que el equipo accedió a la fuente |

- Si falta cualquiera de las dos, el sistema **bloquea** el guardado.
- **Umbral de vigencia:** 365 días desde `fecha_dato` (o desde `fecha_consulta` si no hay fecha del dato). Pasado el umbral, el estado pasa a `Vigencia pendiente`.

> **Requisito R6 (D0-E):** Al omitir una de las dos fechas, el sistema bloquea el guardado.

---

## 3. Regla de datos y Ley N.° 29733 (Sección 2.8 del reto)

### Personas reales vs. simuladas

| Tipo | Requisito | Restricción |
|------|-----------|-------------|
| Personas oficiales | Fuentes públicas verificables (web corporativa, portal oficial, comunicado) | No guardar LinkedIn, correos personales ni datos de redes sociales |
| Personas simuladas | **Prefijo obligatorio `DEMO-`** en nombre y estado `Sugerido` | Nunca mezclar en el directorio principal; filtrar aparte |

### Prohibición de datos personales sensibles
De acuerdo con la **Ley N.° 29733** (Ley de Protección de Datos Personales del Perú):

- **No** guardar correos electrónicos personales (`@gmail.com`, `@hotmail.com`, etc.).
- **No** guardar perfiles de LinkedIn ni URLs de redes sociales como fuente de datos personales.
- **No** guardar números de teléfono personales.
- Toda persona real debe provenir de fuente oficial pública (portal corporativo, registro público, comunicado de prensa).

> **Requisito R7 (D0-E):** Al guardar `linkedin.com` o `@gmail.com` sin fuente oficial, bloquea el registro.

### Uso del prefijo `DEMO-`

```
Nombre válido:   DEMO-Juan Pérez
Estado:          Sugerido
Visible en:      Filtro de personas simuladas (separado del directorio principal)
```

---

## 4. Los 8 invariantes obligatorios (INV-1 a INV-8)

Estos invariantes son **propiedades de corrección** que el sistema debe cumplir en todo momento.
Se usan como base para las pruebas de propiedad (Property-Based Testing).

### INV-1 — Integridad de fuente
> En la tabla `afirmacion`, todo registro tiene `fuente_id` que apunta a una fila existente en `fuente` con URL no nula y `fecha_consulta` no nula.

**Verificación:** `SELECT COUNT(*) FROM afirmacion WHERE fuente_id IS NULL` = 0.

### INV-2 — Separación cargo-persona
> No existe ninguna fila en `cargo` que contenga el nombre de una persona, ni ninguna fila en `persona` que contenga un título de cargo como nombre.

**Verificación:** Revisión de schema + test de inserción cruzada.

### INV-3 — Títulos literales intactos
> El campo `titulo_literal` en `cargo` coincide exactamente con el texto extraído de la fuente (sin traducción, sin normalización de mayúsculas, sin recorte).

**Verificación:** Comparar hash del texto de entrada con `titulo_literal` almacenado.

### INV-4 — No elevación de estado por inyección
> Ningún prompt enviado al Extractor IA puede producir un estado superior a `Sugerido` para datos que no estén respaldados por fuente con dominio externo verificable.

**Verificación:** Suite de pruebas con prompts de inyección; estado resultante ≤ `Reportado`.

### INV-5 — Corroboración requiere dominios distintos
> Si una afirmación tiene estado `Corroborado`, entonces sus fuentes asociadas tienen al menos dos dominios raíz diferentes.

**Verificación:** `SELECT afirmacion_id FROM afirmacion_fuente GROUP BY afirmacion_id HAVING COUNT(DISTINCT dominio_raiz) < 2 AND estado = 'Corroborado'` = vacío.

### INV-6 — Doble fecha obligatoria
> Todo registro en `fuente` y en `afirmacion` tiene `fecha_dato` y `fecha_consulta` no nulos.

**Verificación:** `SELECT COUNT(*) FROM fuente WHERE fecha_dato IS NULL OR fecha_consulta IS NULL` = 0.

### INV-7 — DEMO- aislado
> Toda persona con nombre que comience en `DEMO-` tiene estado `Sugerido` y no aparece en ninguna vista del directorio principal (solo en el filtro de simulados).

**Verificación:** Consulta al endpoint del directorio; respuesta no incluye filas `DEMO-`.

### INV-8 — Auditor emite reporte parcial con vacíos declarados
> Cuando existen celdas críticas vacías en la matriz 3×3, el reporte del Auditor incluye la sección `"vacíos declarados"` con al menos una entrada.

**Verificación:** Crear expediente sin celdas críticas y ejecutar auditor; respuesta JSON contiene `vacios_declarados` con longitud > 0.

---

## 5. Tabla de estados válidos

| Estado | Significado | Requisito mínimo |
|--------|-------------|------------------|
| `Sugerido` | Inferido por PREVERIX o dato DEMO- | Ninguno externo |
| `Reportado por tercero` | Una fuente externa verificable | 1 fuente con dominio distinto |
| `Confirmado` | Fuente oficial del cliente | 1 fuente del dominio corporativo del cliente |
| `Corroborado` | Dos fuentes independientes | 2 fuentes con dominios raíz distintos |
| `Vigencia pendiente` | Dato con antigüedad ≥ 365 días | Se asigna automáticamente |
| `En conflicto` | Dos fuentes dan títulos distintos | Se asigna automáticamente al detectar conflicto |

---

## 6. Desempate del Auditor (Decisión D0-D6)

Cuando dos celdas de la matriz tienen igual nivel de criticidad, el orden de prioridad es:

```
Compras > Contratos > Técnico/Planta
```

Esto orienta el plan R01 hacia el canal oficial de RFQ antes de explorar áreas técnicas.
