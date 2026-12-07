# Bitácora — Día 3

**Proyecto:** PREVERIX PMV — Motor de Inteligencia Comercial B2B  
**Fecha:** 2026-12-06

## Bloque A — Prompts

Los textos siguientes se transcriben literalmente de la guía de trabajo de Día 3 facilitada por el equipo. No se adjuntó una exportación o historial de Antigravity con el que verificar cuáles se enviaron efectivamente.

### Prompt 1 — Esquema de base de datos

```text
Lee `.kiro/specs/preverix-pmv/design.md` y `.kiro/steering/reglas-preverix.md`. Genera `database/schema.sql` para MySQL sobre XAMPP con las nueve entidades del diseño (más `sedes` si está en tu diseño).
Haz cumplir en la base, con restricciones, los invariantes INV-1, INV-2, INV-3, INV-4, INV-5, INV-6 e INV-8, con estos mecanismos:
- INV-1: En la tabla de afirmaciones, la referencia a la fuente es obligatoria (NOT NULL) y tiene clave foránea.
- INV-2: En la tabla de cargos hay tres campos: título original, idioma del título y traducción. La traducción admite nulo.
- INV-3: Cargo, persona y vínculo son tablas distintas. En vínculo, la referencia al cargo admite nulo. La tabla de personas no tiene ningún campo de cargo.
- INV-4: En la tabla de fuentes, la fecha de consulta es obligatoria (NOT NULL) y la fecha del dato admite nulo.
- INV-5: Estado de evidencia y vigencia son campos ENUM (o con CHECK) que aceptan exactamente los siete estados («Confirmado por el cliente», «Declarado por el profesional», «Corroborado por fuentes independientes», «Reportado por tercero», «Sugerido por PREVERIX», «Pendiente o en conflicto», «Validado por el usuario») y las tres vigencias («vigente con evidencia», «vigencia pendiente», «histórico»).
- INV-6: La tabla de afirmaciones tiene número de versión e indicador de histórico. La aplicación nunca actualiza el valor de una afirmación: inserta una versión nueva.
- INV-8: Todo registro simulado lleva un código que empieza por `DEMO-` (usa CHECK si tu MySQL/MariaDB lo soporta o restricción equivalente). No existen columnas de correo ni de teléfono en personas.

No agregues tablas ni campos que no estén en el diseño. Antes de escribir el archivo, lista cada invariante con la restricción que usarás y espera mi confirmación.
```

### Prompt 2 — Datos semilla

```text
Lee `database/schema.sql` y `docs/D0.pdf`. Genera `database/seed.sql` respetando estrictamente estos mínimos y la regla de datos simulados (ninguna persona real entra a la base; todo lo no oficial lleva código `DEMO-`; las afirmaciones sobre personas simuladas apuntan solo a fuentes simuladas):

1. Organización (1 real): Minera Las Bambas S.A., nombre comercial Las Bambas, alias en español e inglés, dominio `lasbambas.com`.
2. Fuentes (6 mínimo):
   - 3 fuentes oficiales reales (fecha de consulta `2026-12-06`):
     * https://www.lasbambas.com/seccion-acerca-de-las-bambas-conociendo-a-las-bambas
     * https://www.lasbambas.com/contactenos
     * https://www.lasbambas.com/proveedores-registro-de-proveedores
   - 3 fuentes simuladas con código `DEMO-` (por ejemplo `DEMO-FNT-01` a `03`).
3. Cargos (10 mínimo): cubriendo al menos las 3 familias funcionales y 3 niveles de la matriz del D0; al menos 2 con título original en inglés y su traducción en campos separados (INV-2), y al menos 2 sin titular asignado.
4. Personas (8 mínimo): TODAS simuladas con código/identificador `DEMO-` y nombres evidentemente ficticios; al menos 2 sin cargo conocido.
5. Vínculos (8 mínimo): 6 con cargo asignado y 2 con `cargo_id` en NULL.
6. Afirmaciones (25 mínimo): cubriendo los 7 estados de evidencia y las 3 vigencias. Al menos 3 sobre la organización apuntando a las 3 fuentes oficiales reales, y al menos 1 afirmación con dos versiones (versión 1 marcada como histórica y versión 2 vigente).
7. Celdas de matriz (9): las 9 combinaciones familia × nivel de la Sección F de `docs/D0.pdf`.
8. Expediente (1): la ficha del caso Las Bambas + productos PRFV + ruta R00/R01 + las 3 decisiones de la Sección B de `docs/D0.pdf`.
9. Acciones (6): los hitos del plan R01 en estado `pendiente` (registro, categoría, interlocutor, presentación, evaluación y solicitud de cotización).

Al final, dame las consultas `SELECT COUNT(*)` para verificar los mínimos en phpMyAdmin.
```

### Prompt 3A — Configuración y P1

```text
Lee `.kiro/steering/tech.md`, `.kiro/steering/structure.md` y `database/schema.sql`.
Crea `app/config.example.php` (con placeholders sin credenciales reales) y `app/config.php` (ignorado en `.gitignore`) usando PDO con `ERRMODE_EXCEPTION` y sentencias preparadas, sin frameworks.
Construye la pantalla **P1. Ficha de expediente** (HTML, CSS y JS puro) para crear y editar el expediente en la base, validando campos obligatorios (cliente, país, oferta y objetivo) tanto en cliente como en servidor.
Al terminar, indícame exactamente en qué líneas se cumple cada invariante aplicable.
```

### Prompt 3B — P2

```text
Construye la pantalla **P2. Directorio** conectada por PDO a la base de datos. Debe listar cargos y personas con filtros funcionales por familia funcional, nivel, estado de evidencia y vigencia.
Requisitos visuales obligatorios:
- Mostrar el estado de evidencia y la vigencia de cada dato.
- Mostrar la etiqueta visible «Simulado» en todo registro con código `DEMO-`.
- Mostrar las afirmaciones con estado «Sugerido por PREVERIX» con un estilo visual claramente distinto al de un hecho («Confirmado por el cliente», etc.).
- Mostrar también los cargos sin titular y las personas sin cargo sin errores ni ocultarlos.
Al terminar, indícame en qué líneas se cumplen los invariantes aplicables.
```

### Prompt 3C — P3

```text
Construye la pantalla **P3. Detalle con evidencia** accesible desde P2 para ver un cargo o una persona atributo por atributo.
Debe mostrar obligatoriamente:
- La fuente asociada con su enlace (o código `DEMO-`), fecha del dato y fecha de consulta.
- Para los cargos, el título original, su idioma y la traducción en campos claramente separados (INV-2).
- El historial completo de versiones de cada afirmación, distinguiendo la versión vigente de las versiones marcadas como históricas (INV-6).
Al terminar, indícame en qué líneas se cumplen los invariantes aplicables.
```

### Prompt 3D — P4

```text
Construye la pantalla **P4. Registrar o corregir afirmación**.
- Al registrar una nueva afirmación, debe exigir obligatoriamente una fuente válida (INV-1) y validar en servidor y cliente.
- Al corregir una afirmación existente, NUNCA hagas `UPDATE` sobre su valor: inserta una nueva fila incrementando el número de versión (`version + 1`), marca la anterior como histórica (`es_historico = 1` / vigencia `histórico`) dentro de una transacción PDO (INV-6).
Al terminar, indícame en qué líneas se cumplen INV-1, INV-5 e INV-6.
```

### Prompt 4 — Auditoría de invariantes

```text
Revisa `database/schema.sql`, `database/seed.sql` y toda la carpeta `app/`. Intenta romper cada invariante (INV-1, INV-2, INV-3, INV-4, INV-5, INV-6 e INV-8) tanto por formulario como por inserción directa en SQL o manipulación de parámetros POST. Infórmame el resultado exacto de cada intento y corrige cualquier vulnerabilidad encontrada. Si algún cambio afecta lo definido en `.kiro/specs/preverix-pmv/design.md`, dime qué cambió para registrarlo como enmienda.
```

### Prompt 5 — Bitácora y README

```text
Crea `docs/bitacora-dia3.md` con los 5 bloques obligatorios:
- Bloque A (Prompts): los prompts literales principales ejecutados hoy en Antigravity.
- Bloque B (Tres explicaciones): deja 3 espacios con 3 fragmentos reales de nuestro SQL/PHP elegidos para que nosotros redactemos la explicación en palabras propias.
- Bloque C (Tareas): estado de las tareas de `.kiro/specs/preverix-pmv/tasks.md` (hechas hoy, pendientes y descartadas con su razón).
- Bloque D (Enmiendas al diseño): cambios realizados a `design.md` (si los hubo) o declaración explícita de que no hubo cambios.
- Bloque E (Fuentes oficiales): tabla con las 3 fuentes reales de Minera Las Bambas, su enlace, fecha de consulta (`2026-12-06`) y el dato tomado de cada una.

Actualiza `README.md` con las instrucciones exactas de instalación local en XAMPP (importar `schema.sql`, importar `seed.sql`, copiar `app/config.example.php` a `app/config.php` y abrir `http://localhost/...`).
```

## Bloque B — Tres explicaciones

Redacten cada explicación con sus propias palabras. Los fragmentos se copiaron de los archivos actuales del proyecto.

### Fragmento 1 — Relación entre afirmación y fuente

Archivo: [`database/schema.sql`](../database/schema.sql), líneas 226–228.

```sql
CONSTRAINT fk_afirmacion_fuente
    FOREIGN KEY (fuente_id) REFERENCES fuente(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
```

**Nuestra explicación:**  
_Escribir aquí._

### Fragmento 2 — Protección de la inmutabilidad

Archivo: [`database/schema.sql`](../database/schema.sql), líneas 256–270.

```sql
CREATE TRIGGER trg_afirmacion_inmutable
BEFORE UPDATE ON afirmacion
FOR EACH ROW
BEGIN
    IF NEW.valor <> OLD.valor
       OR NEW.version <> OLD.version
       OR NEW.fuente_id <> OLD.fuente_id
       OR NEW.atributo <> OLD.atributo
       OR NEW.sujeto_tipo <> OLD.sujeto_tipo
       OR NEW.sujeto_id <> OLD.sujeto_id
       OR NEW.expediente_id <> OLD.expediente_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'INV-6: No se permite actualizar el valor ni la identidad de una afirmacion; inserte una nueva version.';
    END IF;
END
```

**Nuestra explicación:**  
_Escribir aquí._

### Fragmento 3 — Corrección mediante una nueva versión

Archivo: [`app/modelos/afirmacion_modelo.php`](../app/modelos/afirmacion_modelo.php), método `corregirConNuevaVersion`.

```php
$stmtMarcarHistorico = $this->pdo->prepare(
    "UPDATE afirmacion
     SET es_historico = 1,
         vigencia = 'histórico'
     WHERE expediente_id = :exp_id
       AND sujeto_tipo = :sujeto_tipo
       AND sujeto_id = :sujeto_id
       AND atributo = :atributo
       AND es_historico = 0"
);
$stmtMarcarHistorico->execute([
    ':exp_id'      => $expedienteId,
    ':sujeto_tipo' => $sujetoTipo,
    ':sujeto_id'   => $sujetoId,
    ':atributo'    => $atributo,
]);

$stmtInsertarNuevaVersion = $this->pdo->prepare(
    'INSERT INTO afirmacion (
        expediente_id, sujeto_tipo, sujeto_id, atributo, valor,
        fuente_id, estado_evidencia, vigencia, fecha_dato, fecha_consulta,
        version, es_historico
     ) VALUES (
        :expediente_id, :sujeto_tipo, :sujeto_id, :atributo, :valor,
        :fuente_id, :estado_evidencia, :vigencia, :fecha_dato, :fecha_consulta,
        :version, 0
     )'
);
```

**Nuestra explicación:**  
_Escribir aquí._

## Bloque C — Tareas

Estado contrastado con `.kiro/specs/preverix-pmv/tasks.md`: hay **73 casillas y ninguna está marcada `[x]`**. Por tanto, en el plan formal no hay tareas declaradas como completadas ni como descartadas.

### Hechas hoy

- **Marcadas como hechas en `tasks.md`: ninguna.**
- El repositorio sí contiene entregables de la jornada relacionados con el esquema y los datos semilla, configuración PDO, pantallas y endpoints PHP. Se dejan como trabajo visible, pero no se declaran completadas en el plan porque sus casillas siguen vacías y no todos los criterios/checkpoints están verificados.

### Pendientes

- **Todas las tareas numeradas de 1.1 a 8.4 permanecen pendientes según el archivo**, incluyendo los checkpoints.
- Entre las áreas todavía no evidenciadas como completas están los usuarios MySQL diferenciados, constantes del motor, extractor Gemini, Auditor, servidor MCP/n8n y las suites de pruebas descritas en el plan.

### Descartadas

- No se encontraron tareas marcadas como descartadas ni razones de descarte documentadas. No se infieren descartes por la ausencia de archivos.

## Bloque D — Enmiendas al diseño

**Sí hay cambios visibles en el diff local de `.kiro/specs/preverix-pmv/design.md`.** El estado local no permite confirmar por sí solo la fecha o autoría de cada edición. Los cambios visibles:

- Aclara que el modelo tiene nueve entidades base más `Sede`, e incorpora `vigencia` en el diagrama de afirmaciones.
- Reescribe las notas de diseño para precisar los invariantes sobre fuente obligatoria, campos del cargo, separación cargo/persona/vínculo, fechas, estados y versiones históricas.
- Añade reglas operativas de corroboración, MCP de solo lectura y reporte de vacíos del Auditor; también explicita el aislamiento `DEMO-` y la ausencia de correo/teléfono en personas.
- Incorpora una enmienda de seguridad web: lecturas públicas; escrituras protegidas con sesión PHP, hash `PREVERIX_ADMIN_PASSWORD_HASH` y token CSRF.

## Bloque E — Fuentes oficiales

Fuentes y datos tomados según la información de consulta entregada por el equipo. Fecha de consulta registrada: **2026-12-06**.

| Fuente oficial de Minera Las Bambas | Enlace | Fecha de consulta | Dato tomado |
|---|---|---|---|
| Conociendo a Las Bambas | [lasbambas.com — Conociendo a Las Bambas](https://www.lasbambas.com/seccion-acerca-de-las-bambas-conociendo-a-las-bambas) | 2026-12-06 | Operación minera ubicada en Cotabambas y Grau, Región Apurímac; comprende Ferrobamba, Chalcobamba y Sulfobamba. |
| Contáctenos | [lasbambas.com — Contáctenos](https://www.lasbambas.com/contactenos) | 2026-12-06 | Oficinas corporativas en Av. El Derby 055, Surco, Lima, y oficinas operativas en Cotabambas, Apurímac. |
| Registro para Proveedores | [lasbambas.com — Registro para Proveedores](https://www.lasbambas.com/proveedores-registro-de-proveedores) | 2026-12-06 | Canal oficial para el registro y proceso de homologación de proveedores. |
