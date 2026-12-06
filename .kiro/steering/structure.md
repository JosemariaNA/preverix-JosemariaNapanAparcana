# PREVERIX — Estructura de carpetas y convenciones de nombres

## Árbol del repositorio

```
preverix-JosemariaNapanAparcana/
│
├── docs/                          # Documentos del proyecto (D0.pdf, etc.)
│   └── adr/                       # Architecture Decision Records
│
├── .kiro/                         # Configuración del IDE Kiro
│   ├── specs/                     # Especificaciones de funcionalidades
│   └── steering/                  # Reglas de contexto para el agente
│
├── src/                           # Código fuente principal
│   ├── config/                    # Configuración de BD y constantes
│   │   ├── db.php                 # Conexión PDO a MySQL
│   │   └── constantes.php         # Estados, umbrales, prefijos
│   │
│   ├── modelos/                   # Clases PHP que mapean tablas MySQL
│   │   ├── expediente.php
│   │   ├── sede.php
│   │   ├── cargo.php
│   │   ├── persona.php
│   │   ├── vinculo.php
│   │   ├── afirmacion.php
│   │   └── fuente.php
│   │
│   ├── vistas/                    # Páginas HTML generadas por PHP
│   │   ├── directorio.php         # Componente 3: directorio/mapa web
│   │   ├── extractor.php          # Componente 4: formulario de extracción IA
│   │   ├── auditor.php            # Componente 5: vista del auditor
│   │   └── estratega.php          # Componente 6: plan R01
│   │
│   ├── controladores/             # Lógica de negocio (reciben POST/GET)
│   │   ├── guardar_afirmacion.php
│   │   ├── guardar_fuente.php
│   │   ├── procesar_extraccion.php
│   │   └── generar_reporte.php
│   │
│   ├── api/                       # Endpoints PHP que devuelven JSON
│   │   ├── gemini_extractor.php   # Llama a la API de Gemini
│   │   └── auditor_api.php        # Consultas del auditor
│   │
│   └── publico/                   # Archivos estáticos servidos directamente
│       ├── css/
│       │   └── estilos.css
│       └── js/
│           └── app.js
│
├── mcp/                           # Servidor MCP en Python (solo lectura)
│   ├── servidor_mcp.py            # Punto de entrada del servidor MCP
│   ├── herramientas/              # Módulos de cada herramienta MCP
│   │   ├── consultar_cargos.py
│   │   ├── consultar_afirmaciones.py
│   │   └── consultar_matriz.py
│   └── requirements.txt
│
├── n8n/                           # Flujos de n8n exportados en JSON
│   └── estratega_r01.json
│
├── bd/                            # Scripts SQL
│   ├── esquema.sql                # DDL completo (CREATE TABLE)
│   └── datos_demo.sql             # Datos de prueba con prefijo DEMO-
│
├── tests/                         # Pruebas unitarias y de propiedad
│   ├── php/
│   └── python/
│
├── .env.example                   # Variables de entorno (sin valores reales)
├── .gitignore
└── README.md
```

---

## Convenciones de nombres

### Archivos PHP
- **snake_case** en minúsculas: `guardar_afirmacion.php`, `procesar_extraccion.php`.
- Los nombres deben reflejar la acción o entidad, no abreviaciones crípticas.
- Un archivo = una responsabilidad (no mezclar vista y lógica de BD).

### Tablas MySQL
- **snake_case** en minúsculas y singular: `expediente`, `sede`, `cargo`, `persona`, `vinculo`, `afirmacion`, `fuente`.
- Tabla de relación M:N: `<tabla_a>_<tabla_b>` en orden alfabético: `cargo_sede`.
- No usar prefijos tipo `tbl_` ni sufijos tipo `_data`.

### Campos / columnas MySQL
- **snake_case** en minúsculas: `fecha_dato`, `fecha_consulta`, `titulo_literal`, `estado_vigencia`.
- Clave primaria siempre: `id` (INT AUTO_INCREMENT).
- Claves foráneas: `<tabla_referenciada>_id` (ej. `fuente_id`, `cargo_id`).
- Fechas: tipo `DATE` para fecha_dato, `DATETIME` para registros de auditoría.
- Estados controlados: usar `ENUM` o tabla de catálogo, nunca texto libre.

### Archivos Python (MCP)
- **snake_case**: `servidor_mcp.py`, `consultar_cargos.py`.
- Funciones y variables en snake_case; clases en PascalCase.

### Archivos JavaScript
- **camelCase** para variables y funciones: `guardarAfirmacion()`, `cargarDirectorio()`.
- Archivos en snake_case igual que PHP: `app.js`, `validar_formulario.js`.

### Clases PHP
- **PascalCase**: `Expediente`, `Cargo`, `AfirmacionModelo`.
- Métodos en camelCase: `guardar()`, `obtenerPorEstado()`.

---

## Regla de acceso a la BD

- Toda operación de base de datos pasa por **PDO** con sentencias preparadas (`prepare` + `execute`).
- Prohibido construir SQL concatenando variables de usuario (riesgo de inyección).
- El servidor MCP usa un usuario MySQL **distinto** con permisos `SELECT` únicamente.

---

## Variables de entorno obligatorias (`.env`)

```
GEMINI_API_KEY=...
DB_HOST=localhost
DB_NAME=preverix
DB_USER=preverix_app
DB_PASS=...
MCP_DB_USER=preverix_mcp_ro
MCP_DB_PASS=...
```

Nunca commitear valores reales; usar `.env.example` con claves vacías.
