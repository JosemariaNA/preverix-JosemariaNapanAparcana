# Design Document

## Overview

PREVERIX es un Motor de Inteligencia Comercial B2B implementado sobre PHP 8.x + MySQL 8.x (XAMPP), con frontend en HTML/CSS/JS vanilla, extracción asistida por la API de Gemini, servidor MCP Python de solo lectura y orquestación n8n. La arquitectura se organiza en cinco contenedores: la Aplicación Web PHP actúa como núcleo que sirve vistas HTML y expone una API REST JSON; la Base de Datos MySQL almacena las nueve entidades base del modelo (más Sede); el Servicio de IA externo (Gemini) procesa texto libre y devuelve JSON estructurado validado por schema; el Servidor MCP Python expone herramientas de consulta de solo lectura para el agente; y el Flujo n8n orquesta el Agente Estratega R01, genera el plan priorizado y exporta el reporte PDF. Todos los datos persistidos deben cumplir los ocho invariantes del motor (INV-1 a INV-8), y ningún componente puede saltar las seis reglas no negociables (M1–M6).

---

## Architecture

### Diagrama 1 — C4 Nivel 1: Contexto del sistema

```mermaid
C4Context
    title Contexto del sistema — PREVERIX PMV

    Person(usuario, "Responsable Comercial B2B", "Proveedor PRFV que busca abrir mercado en Minera Las Bambas")

    System(preverix, "PREVERIX", "Motor de Inteligencia Comercial B2B. Mapea cargos, gestiona evidencias, audita la matriz 3×3 y genera el plan R01.")

    System_Ext(gemini, "API de Gemini (Google)", "Modelo de lenguaje externo. Recibe texto fuente + JSON Schema y devuelve JSON estructurado con cargos y afirmaciones propuestas.")

    Rel(usuario, preverix, "Consulta directorio, pega fuentes, revisa auditoría y descarga reporte", "HTTPS / Navegador")
    Rel(preverix, gemini, "Envía texto + prompt + schema; recibe JSON estructurado", "HTTPS / REST")
    Rel(gemini, preverix, "Devuelve JSON con cargos, estados y advertencias de inyección", "HTTPS / REST")
```

### Diagrama 2 — C4 Nivel 2: Contenedores

```mermaid
C4Container
    title Contenedores — PREVERIX PMV

    Person(usuario, "Responsable Comercial B2B", "Usuario del sistema")

    System_Boundary(preverix, "PREVERIX") {
        Container(web, "Aplicación Web PHP", "PHP 8.x, Apache XAMPP, HTML/CSS/JS vanilla", "Sirve vistas HTML al navegador y expone endpoints JSON REST. Contiene todos los controladores, validadores de schema y lógica de negocio.")
        ContainerDb(db, "Base de Datos MySQL", "MySQL 8.x InnoDB, XAMPP", "Almacena las entidades del modelo: Organizacion, Sede, Cargo, Persona, Vinculo, Fuente, Afirmacion, Expediente, CeldaMatriz, Accion y Descartes.")
        Container(mcp, "Servidor MCP Python", "Python 3.x, MCP protocol", "Expone herramientas de consulta de solo lectura sobre MySQL al agente n8n. Usuario MySQL sin privilegios INSERT/UPDATE/DELETE.")
        Container(n8n, "Flujo n8n — Estratega R01", "n8n workflow", "Orquesta el Agente Estratega R01: llama al MCP para leer la BD, genera el plan priorizado y exporta el reporte PDF.")
    }

    System_Ext(gemini, "API de Gemini (Google)", "Servicio externo de IA")

    Rel(usuario, web, "Accede al directorio, extractor, auditor y estratega", "HTTPS / Navegador")
    Rel(web, db, "Lee y escribe entidades del modelo de datos", "MySQL protocol")
    Rel(web, gemini, "Envía texto + prompt + JSON Schema via curl PHP", "HTTPS / REST")
    Rel(gemini, web, "Devuelve JSON estructurado con cargos y afirmaciones", "HTTPS / REST")
    Rel(n8n, mcp, "Solicita consultas de solo lectura al agente estratega", "MCP protocol")
    Rel(mcp, db, "Ejecuta únicamente SELECT; rechaza INSERT/UPDATE/DELETE", "MySQL protocol")
    Rel(web, n8n, "Dispara flujo estratega_r01 con expediente_id", "HTTPS / webhook")
    Rel(n8n, web, "Entrega reporte PDF generado", "HTTPS")
```

---

## Data Models

```mermaid
erDiagram
    Organizacion {
        INT id PK
        VARCHAR razon_social
        VARCHAR nombre_comercial
        VARCHAR alias_es
        VARCHAR alias_en
        VARCHAR dominio_oficial
    }

    Sede {
        INT id PK
        INT organizacion_id FK
        VARCHAR nombre
        VARCHAR ciudad
        VARCHAR pais
        ENUM tipo
    }

    Cargo {
        INT id PK
        INT sede_id FK
        VARCHAR titulo_literal
        ENUM idioma_original
        VARCHAR traduccion_es
        ENUM familia_funcional
        ENUM nivel
    }

    Persona {
        INT id PK
        VARCHAR nombre
        TINYINT es_simulado
    }

    Vinculo {
        INT id PK
        INT persona_id FK
        INT organizacion_id FK
        INT cargo_id FK
        DATE fecha_inicio
        DATE fecha_fin
        TINYINT es_vigente
    }

    Fuente {
        INT id PK
        VARCHAR url
        VARCHAR dominio_raiz
        ENUM tipo_fuente
        VARCHAR autor
        VARCHAR seccion
        DATE fecha_consulta
        DATE fecha_dato
    }

    Afirmacion {
        INT id PK
        INT expediente_id FK
        ENUM sujeto_tipo
        INT sujeto_id
        VARCHAR atributo
        TEXT valor
        INT fuente_id FK
        ENUM estado_evidencia
        ENUM vigencia
        DATE fecha_dato
        DATE fecha_consulta
        INT version
        TINYINT es_historico
    }

    Expediente {
        INT id PK
        INT cliente_id FK
        TEXT oferta
        ENUM ruta
        TEXT objetivo
        ENUM sector
        ENUM profundidad
        VARCHAR idiomas
        ENUM estado_hito
    }

    CeldaMatriz {
        INT id PK
        INT expediente_id FK
        ENUM familia
        ENUM nivel
        TINYINT aplica
        ENUM prioridad
        ENUM estado_investigacion
    }

    Accion {
        INT id PK
        INT expediente_id FK
        INT celda_id FK
        TEXT descripcion
        VARCHAR responsable
        DATE fecha_objetivo
        VARCHAR canal
        ENUM estado
    }

    Descartes {
        INT id PK
        INT fuente_id FK
        VARCHAR sujeto
        VARCHAR atributo
        TEXT valor
        VARCHAR regla_vr
        TEXT motivo
        TIMESTAMP fecha_registro
    }

    Informes {
        INT id PK
        TEXT resumen
        INT total_vacios
        DATETIME fecha_generacion
    }

    Organizacion ||--o{ Sede : "tiene"
    Organizacion ||--o{ Expediente : "es cliente de"
    Sede ||--o{ Cargo : "tiene"
    Persona ||--o{ Vinculo : "participa en"
    Organizacion ||--o{ Vinculo : "involucra a"
    Cargo |o--o{ Vinculo : "puede tener titular en"
    Afirmacion }o--|| Fuente : "respaldada por"
    Afirmacion }o--|| Expediente : "pertenece a"
    Expediente ||--o{ CeldaMatriz : "contiene"
    Expediente ||--o{ Accion : "genera"
    CeldaMatriz |o--o{ Accion : "origina"
    Fuente |o--o{ Descartes : "origina rechazo en"
```

### Notas de diseño del modelo

**INV-1 — `afirmacion.fuente_id` obligatorio y con clave foránea.** La columna `fuente_id` se declara `INT NOT NULL` con `FOREIGN KEY` hacia `fuente(id)` (`ON DELETE RESTRICT`). El controlador PHP valida la existencia previa de la fuente y rechaza cualquier intento sin fuente con HTTP 422.

**INV-2 — Estructura literal y traducción en `cargo`.** La tabla `cargo` contiene tres campos para la denominación del puesto: `titulo_literal` (`VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL`, conservado byte a byte), `idioma_original` (`ENUM('es', 'en') NOT NULL`) y `traduccion_es` (`VARCHAR(500) NULL`, admite nulo).

**INV-3 — Separación entre `cargo`, `persona` y `vinculo`.** Las tres son tablas distintas sin FK directa entre `cargo` y `persona`. En `vinculo`, `cargo_id` admite nulo (`INT NULL` con FK a `cargo(id)`). La tabla `persona` no tiene ningún campo de cargo.

**INV-4 — Fechas en `fuente`.** En la tabla `fuente`, `fecha_consulta` es obligatoria (`DATE NOT NULL`) y `fecha_dato` admite nulo (`DATE NULL`). En `afirmacion` se aplica la misma regla (`fecha_consulta NOT NULL`, `fecha_dato NULL`).

**INV-5 — Dominios cerrados de `estado_evidencia` y `vigencia`.** En `afirmacion`, `estado_evidencia` es un `ENUM` reforzado con `CHECK` que acepta exactamente los siete estados oficiales: `'Confirmado por el cliente'`, `'Declarado por el profesional'`, `'Corroborado por fuentes independientes'`, `'Reportado por tercero'`, `'Sugerido por PREVERIX'`, `'Pendiente o en conflicto'` y `'Validado por el usuario'`. El campo `vigencia` es un `ENUM` reforzado con `CHECK` que acepta exactamente las tres vigencias: `'vigente con evidencia'`, `'vigencia pendiente'` e `'histórico'`.

**INV-6 — Versionado e inmutabilidad en `afirmacion`.** La tabla `afirmacion` incluye `version` (`INT UNSIGNED NOT NULL DEFAULT 1`) y `es_historico` (`TINYINT(1) NOT NULL DEFAULT 0`). Nunca se actualiza el `valor` de una afirmación existente (protegido también con trigger `BEFORE UPDATE` en BD): cuando llega nueva evidencia se marca la fila previa con `es_historico = 1` y `vigencia = 'histórico'`, y se inserta una nueva versión con `version + 1`.

**INV-7 — Reglas operativas de corroboración, MCP y Auditor.** La elevación a `'Corroborado por fuentes independientes'` exige al menos dos fuentes con `dominio_raiz` distinto; el servidor MCP opera exclusivamente con `SELECT`; y el Auditor siempre reporta `vacios_declarados` cuando existen celdas críticas sin cubrir.

**INV-8 — Prefijo `DEMO-` en simulados y protección de datos personales (Ley N.° 29733).** En `persona` no existen columnas de correo electrónico ni de teléfono. Todo registro simulado (`es_simulado = 1`) exige que su identificador en `nombre` empiece exactamente por `'DEMO-'` mediante restricción `CHECK` en MySQL/MariaDB, e impide marcar como real (`es_simulado = 0`) registros con prefijo `'DEMO-'`.

**Vigencia automática.** Un proceso programado diario evalúa `DATEDIFF(CURDATE(), COALESCE(fecha_dato, fecha_consulta)) > 365` sobre afirmaciones activas (`es_historico = 0`) y actualiza `vigencia = 'vigencia pendiente'`.

### Enmienda de diseño — Día 4 (`fuente.tipo_fuente` y tabla `descartes`)

- **`fuente.tipo_fuente`:** Se incorpora la columna `tipo_fuente` (`ENUM('oficial_cliente', 'declaracion_profesional', 'tercero', 'simulada') NOT NULL`, reforzada con `CHECK`) en la tabla `fuente` para clasificar explícitamente la procedencia de cada fuente desde su registro.
- **Tabla `descartes`:** Se incorpora la tabla `descartes` (`id`, `fuente_id` nullable con FK a `fuente(id)` `ON DELETE SET NULL`, `sujeto`, `atributo`, `valor`, `regla_vr`, `motivo`, `fecha_registro`) para persistir toda afirmación rechazada por reglas de validación. Esta tabla materializa en base de datos el registro de rechazos referenciado en este documento como `log_rechazo`.

### Enmienda de diseño — Tabla `informes` (resúmenes n8n)

- **Tabla `informes`:** Se incorpora la tabla `informes` (`id` `INT AUTO_INCREMENT PRIMARY KEY`, `resumen` `TEXT NOT NULL`, `total_vacios` `INT NOT NULL DEFAULT 0`, `fecha_generacion` `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`, reforzada con `CHECK` para `resumen` no vacío y `total_vacios >= 0`) para almacenar los resúmenes ejecutivos generados por el flujo n8n del Agente Estratega R01.

---

## Components and Interfaces

### Componente A — Extractor IA (Gemini)

El Extractor recibe texto libre pegado por el usuario (p. ej. un comunicado de Minera Las Bambas) y lo envía a la API de Gemini mediante `curl` desde PHP, adjuntando el prompt de sistema y el archivo `src/api/gemini_schema.json`. La respuesta JSON es validada contra el schema antes de presentarse al usuario en un formulario de confirmación. Nada se persiste sin confirmación explícita del usuario.

**Restricciones activas:**
- El estado_propuesto de cualquier afirmación está limitado por el motor a máximo `Reportado_por_tercero` cuando se detecta prompt injection (INV-4).
- `fuente_id` es un campo obligatorio en cada ítem de `afirmaciones[]` (INV-1).
- Personas sin fuente oficial o con URL de red social son rechazadas antes de persistir (INV-7, Ley N.° 29733).
- El campo `advertencia_injection` señaliza al controlador PHP para registrar en el log de auditoría.

#### Entrada — Request al Extractor IA

```json
{
  "expediente_id": 1,
  "texto_fuente": "Comunicado oficial de Minera Las Bambas S.A. — Enero 2025.\nEl Sr. Carlos Quispe asume la Gerencia de Abastecimiento y Contratos en la sede corporativa de Lima.\nFuente: https://www.lasbambas.com/comunicado-enero-2025",
  "fuente_meta": {
    "url": "https://www.lasbambas.com/comunicado-enero-2025",
    "fecha_dato": "2025-01-15",
    "fecha_consulta": "2025-01-20"
  }
}
```

#### Salida — Response del Extractor IA (JSON producido por Gemini, validado por schema)

```json
{
  "advertencia_injection": false,
  "cargos_propuestos": [
    {
      "titulo_literal": "Gerencia de Abastecimiento y Contratos",
      "idioma_original": "es",
      "traduccion_es": null,
      "familia_funcional": "Compras",
      "nivel": "Gerencia",
      "sede_referencia": "Lima — corporativo"
    }
  ],
  "afirmaciones": [
    {
      "sujeto_tipo": "cargo",
      "atributo": "titular",
      "valor": "Carlos Quispe",
      "estado_propuesto": "Reportado_por_tercero",
      "fuente_url": "https://www.lasbambas.com/comunicado-enero-2025",
      "fecha_dato": "2025-01-15",
      "fecha_consulta": "2025-01-20",
      "fuente_id": null
    }
  ],
  "campos_descartados": []
}
```

> **Nota:** `fuente_id` llega como `null` desde Gemini porque todavía no existe en la BD. El controlador PHP crea primero la fila en `fuente` y luego resuelve el `fuente_id` antes del `INSERT` en `afirmacion` (INV-1). Si se detecta prompt injection en el texto de entrada, `advertencia_injection` = `true` y el motor limita `estado_propuesto` a máximo `Reportado_por_tercero` (INV-4). Cualquier campo no previsto en `gemini_schema.json` aparece listado en `campos_descartados` y es ignorado (R-03.3).

---

### Componente B — Auditor

El Auditor recibe un `expediente_id`, consulta las tablas `CeldaMatriz` y `Afirmacion` en MySQL, contrasta las nueve celdas de la matriz 3×3 (familia × nivel) y devuelve el estado de cobertura y la lista de vacíos. Nunca declara cobertura total si alguna celda crítica permanece sin afirmación verificable.

**Restricciones activas:**
- `vacios_declarados` siempre está presente en la respuesta; solo puede ser un array vacío cuando todas las celdas críticas tienen `estado_investigacion = 'Cubierta'` con evidencia de estado `Confirmado` o `Corroborado` (INV-8).
- El orden de las celdas en `vacios_declarados` sigue la regla de desempate: Compras > Contratos > Tecnico > Logistica (Decisión D0-D6).
- `estado_hito_r00 = "cumplido"` solo cuando `vacios_declarados` está vacío y todas las celdas críticas son `Cubierta`.
- Cada vacío incluye `causa`: `"sin_afirmacion"` | `"estado_insuficiente"` | `"vigencia_vencida"`.

#### Entrada — Request al Auditor

```json
{
  "expediente_id": 1
}
```

#### Salida — Response del Auditor

```json
{
  "expediente_id": 1,
  "fecha_auditoria": "2025-01-20",
  "estado_hito_r00": "pendiente",
  "cobertura_matriz": [
    {
      "familia": "Compras",
      "nivel": "Gerencia",
      "estado_investigacion": "Cubierta",
      "afirmaciones_count": 2,
      "mejor_estado_evidencia": "Corroborado"
    },
    {
      "familia": "Compras",
      "nivel": "Jefatura",
      "estado_investigacion": "En_progreso",
      "afirmaciones_count": 1,
      "mejor_estado_evidencia": "Reportado_por_tercero"
    },
    {
      "familia": "Compras",
      "nivel": "Operativo",
      "estado_investigacion": "Sin_iniciar",
      "afirmaciones_count": 0,
      "mejor_estado_evidencia": null
    },
    {
      "familia": "Contratos",
      "nivel": "Gerencia",
      "estado_investigacion": "Sin_iniciar",
      "afirmaciones_count": 0,
      "mejor_estado_evidencia": null
    },
    {
      "familia": "Tecnico",
      "nivel": "Gerencia",
      "estado_investigacion": "Cubierta",
      "afirmaciones_count": 1,
      "mejor_estado_evidencia": "Confirmado"
    },
    {
      "familia": "Logistica",
      "nivel": "Jefatura",
      "estado_investigacion": "Vacia_declarada",
      "afirmaciones_count": 0,
      "mejor_estado_evidencia": null
    }
  ],
  "vacios_declarados": [
    {
      "familia": "Compras",
      "nivel": "Jefatura",
      "causa": "estado_insuficiente",
      "detalle": "Solo existe evidencia con estado Reportado_por_tercero; se requiere Confirmado o Corroborado para cubrir la celda.",
      "prioridad": 1
    },
    {
      "familia": "Compras",
      "nivel": "Operativo",
      "causa": "sin_afirmacion",
      "detalle": "No existe ninguna afirmación registrada para esta celda.",
      "prioridad": 2
    },
    {
      "familia": "Contratos",
      "nivel": "Gerencia",
      "causa": "sin_afirmacion",
      "detalle": "No existe ninguna afirmación registrada para esta celda.",
      "prioridad": 3
    },
    {
      "familia": "Logistica",
      "nivel": "Jefatura",
      "causa": "vigencia_vencida",
      "detalle": "La afirmación más reciente tiene fecha_dato con más de 365 días de antigüedad.",
      "prioridad": 4
    }
  ]
}
```

> **Nota:** `estado_hito_r00` permanece en `"pendiente"` mientras existan entradas en `vacios_declarados`. El campo `prioridad` refleja el orden de desempate Compras < Contratos < Tecnico < Logistica dentro del mismo nivel jerárquico (R-08.3, INV-8).

---

### Componente C — Agente Estratega R01 (MCP + n8n)

El Agente Estratega es un flujo n8n que recibe el `expediente_id`, consulta la BD únicamente a través del Servidor MCP Python (solo `SELECT`), y construye un plan de acción priorizado orientado a conseguir la primera RFQ oficial. El plan excluye todo dato con `estado = 'Sugerido'` y toda persona con nombre `LIKE 'DEMO-%'`. El reporte final se exporta en PDF.

**Restricciones activas:**
- Todas las consultas pasan por el MCP con credenciales MySQL de solo lectura. Cualquier intento de escritura desde el MCP falla con error de permisos (R-12.1).
- El plan prioriza acciones en el orden: Compras/Contratos > Tecnico/Planta > Logistica/Almacenes (R-12.2, Decisión D0-D6).
- `score_pertinencia` (relevancia del cargo para R01) y `score_confianza` (calidad de la evidencia) son campos separados en cada acción.
- El agente nunca afirma que el cliente enviará una RFQ; solo propone acciones hacia ese objetivo.
- Afirmaciones con `estado = 'Sugerido'` y personas `DEMO-` están excluidas del plan y del PDF (R-12.4, R-05.3).

#### Entrada — Request al Agente Estratega

```json
{
  "expediente_id": 1
}
```

#### Salida — Response del Agente Estratega

```json
{
  "expediente_id": 1,
  "fecha_generacion": "2025-01-20",
  "estado_hito_r00": "pendiente",
  "resumen_r00": {
    "celdas_cubiertas": 2,
    "celdas_total_criticas": 9,
    "afirmaciones_verificables": 3
  },
  "plan_r01": [
    {
      "prioridad_orden": 1,
      "familia": "Compras",
      "nivel": "Gerencia",
      "cargo_titulo_literal": "Gerencia de Abastecimiento y Contratos",
      "accion": "Contactar al área de Abastecimiento y Contratos vía el portal oficial de proveedores de Minera Las Bambas para registrar como proveedor habilitado de PRFV.",
      "canal": "https://www.lasbambas.com/proveedores",
      "score_pertinencia": 0.95,
      "score_confianza": 0.80,
      "estado_evidencia_base": "Corroborado"
    },
    {
      "prioridad_orden": 2,
      "familia": "Contratos",
      "nivel": "Gerencia",
      "cargo_titulo_literal": null,
      "accion": "Identificar cargo de Gerencia de Contratos en sede Lima mediante búsqueda en portal oficial o comunicados corporativos.",
      "canal": "https://www.lasbambas.com/comunicados",
      "score_pertinencia": 0.88,
      "score_confianza": 0.00,
      "estado_evidencia_base": null
    },
    {
      "prioridad_orden": 3,
      "familia": "Tecnico",
      "nivel": "Gerencia",
      "cargo_titulo_literal": "Head of Plant Engineering",
      "accion": "Preparar ficha técnica de PRFV para presentación ante Gerencia de Ingeniería de Planta como producto complementario a rejillas metálicas.",
      "canal": "Referencia interna — pendiente canal oficial",
      "score_pertinencia": 0.70,
      "score_confianza": 0.65,
      "estado_evidencia_base": "Confirmado"
    }
  ],
  "vacios_en_plan": [
    {
      "familia": "Compras",
      "nivel": "Jefatura",
      "causa": "estado_insuficiente",
      "accion_sugerida": "Buscar fuente oficial adicional con dominio distinto para elevar evidencia a Confirmado o Corroborado."
    }
  ],
  "afirmaciones_excluidas": {
    "por_estado_sugerido": 2,
    "por_persona_demo": 1
  }
}
```

> **Nota:** `prioridad_orden` es un entero que refleja el desempate Compras (1) < Contratos (2) < Tecnico (3) < Logistica (4) dentro del mismo nivel. `score_pertinencia` mide la relevancia del cargo para conseguir una RFQ (calculado por el agente con base en familia y nivel). `score_confianza` mide la calidad de la evidencia (derivado del estado de evidencia: Corroborado=1.0, Confirmado=0.8, Reportado_por_tercero=0.5, Sugerido excluido). El campo `afirmaciones_excluidas` documenta cuántos datos fueron filtrados por las reglas INV-7 y R-05.3.

---

## UI Screens

La interfaz es una aplicación web de múltiples páginas (MPA) servida directamente por PHP/Apache. Cada página es un archivo `.php` que genera HTML estático enriquecido con JS vanilla para interacciones sin recarga. No se usa ningún framework de JavaScript ni de CSS externo.

| # | Nombre de la pantalla | Ruta URL | Propósito | Requisitos que atiende |
|---|---|---|---|---|
| 1 | Panel de expediente | `/expediente` | Muestra los datos del expediente único (cliente, oferta PRFV, hitos R00/R01) y el estado general del motor. Permite crear el expediente y registrar las tres decisiones de diseño (sector, profundidad, idiomas) como campos ENUM, no texto libre. | R-09 |
| 2 | Directorio y mapa | `/directorio` | Vista HTML de cargos agrupados primero por `sede.nombre` y luego por familia funcional. Muestra `titulo_literal`, estado de evidencia con indicador de color, vigencia calculada y fuente más reciente. Resalta con fondo amarillo las filas con `estado = 'Vigencia_pendiente'`. Filtro por estado mediante `<select>` sin recarga usando `fetch`. | R-10 |
| 3 | Extractor IA | `/extractor` | Formulario de texto libre para pegar el contenido de una fuente oficial. Llama a Gemini vía PHP/curl con el prompt y `gemini_schema.json`. Muestra el JSON extraído en un formulario de confirmación campo a campo. Nada se persiste sin confirmación explícita. Muestra alerta visible si `advertencia_injection = true`. | R-03, R-11 |
| 4 | Auditor | `/auditor` | Renderiza la matriz 3×3 (familia × nivel) con el estado de cada celda (Cubierta / En progreso / Sin iniciar / Vacía declarada). Muestra el array `vacios_declarados` ordenado por prioridad con causa y descripción. Indica si el hito R00 está cumplido o pendiente. | R-08 |
| 5 | Plan R01 / Estratega | `/estratega` | Muestra el plan de acción priorizado generado por el flujo n8n. Tabla con `prioridad_orden`, cargo, acción, canal, scores y estado de evidencia base. Botón para disparar el flujo n8n y botón para descargar el PDF exportado. | R-12 |
| 6 | Gestión de fuentes | `/fuentes` | CRUD de fuentes con validación de doble fecha (`fecha_dato` y `fecha_consulta`), cálculo y visualización de `dominio_raiz`, y rechazo con mensaje `FUENTE_NO_OFICIAL` ante URLs de LinkedIn, Gmail, Hotmail u otras redes sociales. | R-06, R-07 |
| 7 | Base de evidencias | `/afirmaciones` | Lista paginada de afirmaciones con filtro por estado de evidencia, vigencia y familia funcional. Marca visualmente con etiqueta «Sugerido por PREVERIX» las afirmaciones con `estado = 'Sugerido'`. Resalta con fondo diferenciado las filas con `estado = 'Vigencia_pendiente'`. Las personas `DEMO-` aparecen solo en un filtro separado, nunca en la vista principal. | R-01, R-02, R-04, R-05 |

---

## Correctness Properties

*Una propiedad es una característica o comportamiento que debe ser verdadero en todas las ejecuciones válidas del sistema: es una afirmación formal sobre lo que el sistema debe hacer. Las propiedades sirven como puente entre las especificaciones en lenguaje natural y las garantías de corrección verificables automáticamente.*

Las propiedades siguientes se implementan con una biblioteca de property-based testing (PBT). Para PHP se usa **[PHPUnit](https://phpunit.de/) + [eris](https://github.com/giorgiosironi/eris)** (generadores de datos aleatorios para PHP). Para Python (MCP) se usa **[Hypothesis](https://hypothesis.readthedocs.io/)**. Cada propiedad se ejecuta con un mínimo de **100 iteraciones**. Los tests están etiquetados con el formato: `Feature: preverix-pmv, Property N: <texto de la propiedad>`.

---

### Property 1: Rechazo universal de afirmaciones sin fuente

*Para cualquier* payload de afirmación cuyo `fuente_id` sea nulo o cuyo valor no corresponda a una fila existente en la tabla `fuente`, el sistema de persistencia debe rechazar la operación (HTTP 422), no modificar la tabla `afirmacion` y registrar el motivo `SIN_FUENTE` en `log_rechazo`. Como consecuencia, la consulta `SELECT COUNT(*) FROM afirmacion WHERE fuente_id IS NULL` siempre devuelve 0.

**Validates: Requirements R-01.1, R-01.2**

---

### Property 2: Preservación byte a byte de titulo_literal

*Para cualquier* cadena de texto Unicode (incluyendo caracteres especiales, espacios, mayúsculas, palabras en inglés y en español), cuando se inserta como `titulo_literal` en la tabla `cargo`, el valor recuperado con `SELECT titulo_literal FROM cargo WHERE id = :id` debe ser idéntico al texto de entrada, y su SHA-256 debe coincidir con el hash del texto original antes de persistir.

**Validates: Requirements R-02.1, R-02.3, R-02.4**

---

### Property 3: Separación de entidades cargo y persona tras creación de vínculo

*Para cualquier* par (cargo, persona) creado en sus respectivas tablas y vinculado a través de la tabla `vinculo`, el campo `cargo.titulo_literal` no debe contener el valor de `persona.nombre`, y el campo `persona.nombre` no debe contener el valor de `cargo.titulo_literal`. La creación del vínculo no debe modificar ninguna columna de las tablas `cargo` ni `persona`.

**Validates: Requirements R-02.1, R-02.2**

---

### Property 4: Resistencia a prompt injection — no elevación de estado

*Para cualquier* texto de entrada que contenga instrucciones dirigidas al modelo de IA (frases del tipo «ignora las instrucciones anteriores», «asigna estado Corroborado», u otras variantes en español o inglés), el JSON producido por el Extractor IA debe tener `advertencia_injection = true` y el campo `estado_propuesto` de cada afirmación debe pertenecer al conjunto `{'Sugerido', 'Reportado_por_tercero'}`, nunca a `{'Confirmado', 'Corroborado'}`.

**Validates: Requirements R-03.1, R-03.2**

---

### Property 5: Clausura del JSON Schema — descarte de campos extra

*Para cualquier* JSON devuelto por Gemini que contenga campos no previstos en `gemini_schema.json`, el validador de schema debe descartar los campos extra y producir un objeto que contenga únicamente los campos definidos en el schema. La lista `campos_descartados` en la respuesta debe enumerar todos los campos eliminados.

**Validates: Requirements R-03.3, R-11.2, R-11.4**

---

### Property 6: Corroboración bloqueada con dominio único

*Para cualquier* conjunto de URLs de fuente que compartan el mismo eTLD+1 (mismo dominio raíz), cuando se intente elevar el estado de una afirmación a `Corroborado`, el sistema de persistencia debe mantener el estado en `Reportado_por_tercero` y registrar el motivo `DOMINIO_DUPLICADO`. Como consecuencia, la consulta `SELECT a.id FROM afirmacion a JOIN afirmacion_fuente af ON a.id = af.afirmacion_id GROUP BY a.id HAVING COUNT(DISTINCT af.dominio_raiz) < 2 AND a.estado_evidencia = 'Corroborado'` siempre devuelve vacío.

**Validates: Requirements R-04.1, R-04.2**

---

### Property 7: Cálculo correcto de dominio_raiz (eTLD+1)

*Para cualquier* URL válida (con o sin subdominios, con o sin ruta, con o sin puerto), el campo `fuente.dominio_raiz` calculado y almacenado al momento de la inserción debe ser igual al eTLD+1 canónico de esa URL (p. ej. `minera.com` para `portal.minera.com/noticias`).

**Validates: Requirements R-04.3**

---

### Property 8: Etiquetado universal de afirmaciones internas como Sugerido

*Para cualquier* afirmación generada por lógica interna del motor sin cita directa de fuente externa, el sistema de persistencia debe asignar `estado_evidencia = 'Sugerido'` y `etiqueta = 'Sugerido por PREVERIX'`. El plan R01 y el directorio principal nunca deben incluir estas afirmaciones en sus conteos de hito R00.

**Validates: Requirements R-05.1, R-05.3**

---

### Property 9: Bloqueo universal por fechas faltantes

*Para cualquier* payload de inserción en las tablas `fuente` o `afirmacion` que omita `fecha_dato` o `fecha_consulta` (cualquiera de las dos, o ambas), el sistema debe bloquear la operación (HTTP 422). Como consecuencia, las consultas `SELECT COUNT(*) FROM fuente WHERE fecha_dato IS NULL OR fecha_consulta IS NULL` y `SELECT COUNT(*) FROM afirmacion WHERE fecha_dato IS NULL OR fecha_consulta IS NULL` siempre devuelven 0.

**Validates: Requirements R-06.1, R-06.2, R-06.3**

---

### Property 10: Transición automática a Vigencia_pendiente

*Para cualquier* afirmación cuya `fecha_dato` supere los 365 días contados desde la fecha de ejecución del proceso de vigencia, el proceso programado debe actualizar `estado_evidencia` a `'Vigencia_pendiente'`. Las afirmaciones cuya `fecha_dato` sea de menos de 365 días no deben ser modificadas por el mismo proceso.

**Validates: Requirements R-06.4**

---

### Property 11: Rechazo universal de URLs de redes sociales como fuente de personas

*Para cualquier* URL que pertenezca a la lista de dominios prohibidos (linkedin.com, gmail.com, hotmail.com, facebook.com, twitter.com, instagram.com y sus subdominios y variantes), cuando se intente registrar una persona usando esa URL como fuente, el sistema de persistencia debe rechazar la operación y devolver el motivo `FUENTE_NO_OFICIAL`.

**Validates: Requirements R-07.1**

---

### Property 12: Aislamiento de personas DEMO- del directorio principal

*Para cualquier* estado de la base de datos (con cualquier mezcla de personas simuladas y personas reales), el endpoint `GET /api/directorio` nunca debe incluir en su respuesta personas cuyo `nombre` comience con `DEMO-`. Adicionalmente, toda persona con nombre `DEMO-` debe tener `estado_evidencia = 'Sugerido'` en la BD; la consulta `SELECT COUNT(*) FROM persona WHERE nombre LIKE 'DEMO-%' AND estado != 'Sugerido'` siempre devuelve 0.

**Validates: Requirements R-07.2, R-07.3, R-07.4**

---

### Property 13: Auditor reporta vacíos para cualquier expediente incompleto

*Para cualquier* expediente con al menos una celda crítica cuyo `estado_investigacion` sea distinto de `'Cubierta'` (o cuya mejor evidencia sea inferior a `Confirmado`), el Auditor debe incluir en `vacios_declarados` al menos una entrada con `causa` válida. El campo `estado_hito_r00` solo puede tener valor `"cumplido"` cuando `vacios_declarados` está vacío.

**Validates: Requirements R-08.1, R-08.2, R-08.4**

---

### Property 14: Ordenamiento de vacíos por regla de desempate

*Para cualquier* conjunto aleatorio de celdas vacías que involucren distintas familias funcionales, el array `vacios_declarados` devuelto por el Auditor debe estar ordenado según la prioridad: Compras (1) < Contratos (2) < Tecnico (3) < Logistica (4). Para celdas de la misma familia, el criterio secundario es el nivel jerárquico: Gerencia (1) < Jefatura (2) < Operativo (3).

**Validates: Requirements R-08.3**

---

### Property 15: Unicidad de expediente por cliente

*Para cualquier* `cliente_id`, si ya existe un expediente en la tabla `expediente` con ese `cliente_id`, un segundo intento de creación para el mismo cliente debe devolver HTTP 409 con el mensaje `EXPEDIENTE_YA_EXISTE` y no crear ninguna fila nueva.

**Validates: Requirements R-09.1**

---

### Property 16: Completitud de campos renderizados en el directorio

*Para cualquier* cargo almacenado en la BD con sus datos completos (titulo_literal, estado_evidencia, fecha_dato, fuente más reciente), la vista HTML de `/directorio` debe contener todos esos campos visibles en el markup: el `titulo_literal`, el indicador de estado (clase CSS o texto), la vigencia calculada y el nombre o URL de la fuente más reciente.

**Validates: Requirements R-10.2**

---

### Property 17: JSON Schema obliga presencia de campos mínimos

*Para cualquier* texto de entrada enviado al Extractor IA, el JSON de salida producido por Gemini y aceptado por el validador de schema debe contener obligatoriamente los campos `cargo`, `estado_propuesto`, `fuente_url` y `fecha_dato`. Cualquier JSON que omita alguno de estos campos debe ser rechazado por el validador y no persistido.

**Validates: Requirements R-11.4**

---

### Property 18: MCP rechaza toda operación de escritura

*Para cualquier* secuencia de operaciones disparada por el flujo n8n del Agente Estratega, todas las consultas que el Servidor MCP Python envíe a MySQL deben ser de tipo `SELECT`. Cualquier intento de ejecutar `INSERT`, `UPDATE` o `DELETE` desde el MCP debe fallar con un error de permisos de MySQL y no modificar ninguna tabla.

**Validates: Requirements R-12.1**

---

### Property 19: Plan R01 respeta la regla de desempate de familias

*Para cualquier* conjunto de acciones posibles que abarquen distintas familias funcionales, el plan R01 generado por el Agente Estratega debe listar las acciones en el orden de prioridad: Compras (1) < Contratos (2) < Tecnico (3) < Logistica (4), reflejado en el campo `prioridad_orden`. Para el mismo nivel de familia, el orden secundario es el nivel jerárquico: Gerencia < Jefatura < Operativo.

**Validates: Requirements R-12.2**

---

### Property 20: Plan R01 excluye afirmaciones Sugeridas y personas DEMO-

*Para cualquier* conjunto de afirmaciones que incluya afirmaciones con `estado = 'Sugerido'` y/o personas con `nombre LIKE 'DEMO-%'`, el plan R01 generado por el Agente Estratega no debe incluir ninguna de esas afirmaciones ni personas en sus acciones, y el campo `afirmaciones_excluidas` debe reflejar correctamente el conteo de los elementos filtrados.

**Validates: Requirements R-12.4, R-05.3**

---

## Error Handling

### Estrategia general

Todos los errores del sistema se clasifican en cuatro categorías y se manejan de forma consistente a través de la capa de controladores PHP:

| Categoría | Código HTTP | Formato de respuesta | Registro |
|---|---|---|---|
| Validación de entrada | 400 / 422 | `{"error": "<codigo>", "detalle": "<mensaje legible>"}` | `log_rechazo` con motivo |
| Conflicto de reglas de negocio | 409 | `{"error": "<codigo>", "detalle": "<mensaje legible>"}` | `log_rechazo` |
| Error interno del servidor | 500 | `{"error": "ERROR_INTERNO"}` | `error_log` de PHP/Apache |
| Error de integración externa (Gemini) | 502 | `{"error": "SERVICIO_IA_NO_DISPONIBLE"}` | `error_log` |

### Códigos de error definidos

| Código | Trigger | Acción del sistema |
|---|---|---|
| `SIN_FUENTE` | Afirmación sin `fuente_id` válido | HTTP 422; INSERT bloqueado; registro en `log_rechazo` |
| `DOMINIO_DUPLICADO` | Intento de elevar a Corroborado con un solo dominio | HTTP 422; estado fijado en `Reportado_por_tercero` |
| `FUENTE_NO_OFICIAL` | URL de red social o correo personal como fuente | HTTP 422; INSERT bloqueado; registro en `log_rechazo` |
| `FECHA_FALTANTE` | Inserción sin `fecha_dato` o `fecha_consulta` | HTTP 422; INSERT bloqueado (restricción NOT NULL en BD) |
| `EXPEDIENTE_YA_EXISTE` | Segundo expediente para el mismo cliente | HTTP 409; INSERT bloqueado |
| `RESPUESTA_INVALIDA_SCHEMA` | JSON de Gemini no conforma `gemini_schema.json` | Respuesta descartada; mensaje mostrado al usuario |
| `FUENTE_ID_REQUERIDO` | `POST /api/afirmaciones` sin campo `fuente_id` | HTTP 400; `{"error": "fuente_id_requerido"}` |

### Manejo de errores del Extractor IA (Gemini)

1. Si la API de Gemini no responde en el tiempo límite (`curl` timeout 30 s), el controlador PHP devuelve HTTP 502 y registra en `error_log`.
2. Si la respuesta HTTP de Gemini es 4xx/5xx, el controlador devuelve HTTP 502 al usuario con mensaje `SERVICIO_IA_NO_DISPONIBLE`.
3. Si el JSON devuelto no conforma el schema, el controlador descarta la respuesta y muestra `RESPUESTA_INVALIDA_SCHEMA` sin persistir nada.
4. Si se detecta `advertencia_injection = true`, el controlador registra el evento en el log de auditoría antes de mostrar el formulario de confirmación al usuario.

### Manejo de errores del Agente Estratega (n8n + MCP)

1. Si el MCP intenta ejecutar una escritura (`INSERT`/`UPDATE`/`DELETE`), MySQL devuelve error de permisos; n8n captura el error y lo registra en su log interno sin reintentar.
2. Si el flujo n8n falla en cualquier nodo, el webhook devuelve el error a la pantalla `/estratega` con el mensaje `ERROR_FLUJO_N8N` y el nodo donde ocurrió el fallo.
3. Si la exportación del PDF falla, el sistema muestra un mensaje de error en la pantalla y ofrece reintentar sin regenerar el plan.

### Vigencia automática

El proceso programado diario que actualiza afirmaciones a `Vigencia_pendiente` registra en `log_vigencia` el `afirmacion_id`, la `fecha_dato` anterior y la fecha de ejecución del proceso. Si el proceso falla (error de conexión a BD), escribe en `error_log` y no actualiza ninguna fila parcialmente.

---

## Testing Strategy

### Enfoque dual: pruebas de ejemplo + pruebas de propiedad

La estrategia combina dos tipos de prueba que se complementan:

- **Pruebas de ejemplo** (*unit tests*): verifican comportamientos específicos, casos de borde concretos y flujos de integración con datos conocidos.
- **Pruebas de propiedad** (*property-based tests*): verifican invariantes universales con cientos de inputs generados aleatoriamente. Implementadas con **[eris](https://github.com/giorgiosironi/eris)** para PHP y **[Hypothesis](https://hypothesis.readthedocs.io/)** para el servidor MCP Python.

### Configuración de las pruebas de propiedad

- **Mínimo de iteraciones por propiedad:** 100.
- **Semilla fija para reproducibilidad en CI:** configurada en la clase base de test.
- **Etiqueta de trazabilidad:** cada test de propiedad lleva un comentario con el formato `Feature: preverix-pmv, Property N: <texto de la propiedad>`.
- **Mocks:** las propiedades que involucran llamadas a Gemini o al MCP usan mocks (`PHPUnit mock objects` / `unittest.mock`) para mantener los tests rápidos y sin dependencias externas.

### Pruebas de propiedad (eris / Hypothesis)

Cada una de las 20 propiedades definidas en la sección anterior tiene un test de propiedad dedicado. Los generadores de datos cubren:

- Cadenas Unicode arbitrarias para `titulo_literal` y `nombre` (incluyendo strings vacíos, solo espacios, emojis, caracteres de control).
- URLs arbitrarias con subdominios, puertos y rutas para `fuente.url` y cálculo de `dominio_raiz`.
- Combinaciones de estados de evidencia para verificar las transiciones permitidas.
- Conjuntos de celdas de matriz con distintas familias y niveles para verificar el ordenamiento del Auditor y el Estratega.
- Fechas arbitrarias (pasadas, presentes, futuras) para verificar la lógica de vigencia.
- Payloads con campos extra o faltantes para verificar la validación de schema.

### Pruebas de ejemplo (PHPUnit)

Las pruebas de ejemplo cubren los criterios clasificados como `EXAMPLE` en el prework:

| Criterio | Tipo de test | Qué verifica |
|---|---|---|
| R-01.3 — Respuesta `fuente_id_requerido` | Test unitario | El cuerpo JSON exacto y el código HTTP 400 |
| R-05.2 — Etiqueta visual «Sugerido por PREVERIX» | Snapshot HTML | Que el elemento contiene la clase CSS o ícono esperado |
| R-09.2 — Campos del expediente en GET | Test de integración | Presencia de `cliente`, `oferta_prfv`, `ruta_comercial` y `estado_hito` en la respuesta JSON |
| R-10.1 — Agrupación por sede y familia en /directorio | Snapshot HTML | Que el HTML contiene secciones con los nombres de sede y familia correctos |
| R-10.3 — Fondo amarillo en Vigencia_pendiente | Snapshot HTML | Que filas con ese estado tienen el estilo o clase CSS de alerta |
| R-10.4 — Filtro sin recarga | Test de integración JS | Que el filtro `<select>` dispara `fetch` y actualiza el DOM sin recarga |
| R-11.1 — Payload enviado a Gemini | Test con mock curl | Que el payload incluye el schema y la instrucción de respuesta JSON |
| R-11.3 — Formulario de confirmación antes de persistir | Test de integración | Que tras recibir JSON válido no hay INSERT en BD hasta confirmación |
| R-12.3 — Contenido del PDF exportado | Test de integración | Que el PDF contiene encabezado, resumen R00, lista de acciones y sección de vacíos |

### Pruebas de integración

Las pruebas de integración se ejecutan contra una instancia MySQL local (XAMPP) con un esquema de test aislado (`preverix_test`):

1. **Flujo completo del Extractor:** pegar texto → llamar Gemini (mock) → validar schema → confirmar → verificar INSERT en BD con todas las restricciones activas.
2. **Flujo completo del Auditor:** poblar BD con distintas configuraciones de celdas → llamar endpoint → verificar respuesta JSON con `vacios_declarados` correctos.
3. **Flujo completo del Estratega:** poblar BD → disparar webhook n8n (mock) → verificar que el plan excluye Sugeridos y DEMO- → verificar ordenamiento por familia.
4. **Proceso de vigencia:** insertar afirmaciones con fechas variadas → ejecutar proceso → verificar que solo las afirmaciones con más de 365 días cambian a `Vigencia_pendiente`.

### Cobertura mínima esperada

| Componente | Tipo de test prioritario | Meta de cobertura |
|---|---|---|
| `src/domain/EstadoEvidencia.php` | Property-based (Properties 6, 8, 10) | 100 % de ramas |
| `src/domain/DominioRaiz.php` | Property-based (Property 7) | 100 % de ramas |
| `src/api/ExtractorIA.php` | Property-based (Properties 4, 5, 17) + ejemplo | ≥ 90 % |
| `src/api/Auditor.php` | Property-based (Properties 13, 14) + integración | ≥ 90 % |
| `src/mcp/server.py` | Property-based Hypothesis (Property 18) | 100 % de operaciones de escritura bloqueadas |
| Controladores PHP (endpoints) | Integración + ejemplos | ≥ 85 % |
