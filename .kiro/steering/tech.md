# PREVERIX — Stack tecnológico obligatorio

## Stack fijo del reto (no negociable)

| Capa | Tecnología | Versión / Notas |
|------|-----------|-----------------|
| Servidor web | Apache (XAMPP) | Incluido en XAMPP para Windows |
| Backend | **PHP** | PHP 8.x sobre XAMPP; sin frameworks (Laravel, Symfony, etc.) |
| Base de datos | **MySQL** | MySQL 8.x incluido en XAMPP; motor InnoDB |
| Frontend | **HTML + CSS + JavaScript** | Vanilla; sin React, Vue, Angular, Svelte ni ningún framework JS |
| IA / extracción | **API de Gemini (Google)** | Salida obligatoria en **JSON estructurado** validado con JSON Schema |
| Servidor MCP | **Python** (solo lectura) | Lee la BD MySQL; no escribe; expone herramientas al agente Estratega |
| Automatización | **n8n** | Orquesta el flujo del Estratega R01 y exporta el reporte |
| Control de versiones | **GitHub** | Repositorio `preverix-JosemariaNapanAparcana` |
| Diagramas | **Mermaid** | ER, flujos y secuencia dentro de los documentos Markdown del repositorio |

---

## Restricciones absolutas (prohibido usar)

Las siguientes tecnologías están **explícitamente prohibidas** por las reglas del reto:

- ❌ **React, Vue, Angular, Svelte** o cualquier framework de JavaScript
- ❌ **Node.js** (ni Express, ni Next.js, ni similares)
- ❌ **PostgreSQL, SQLite, MongoDB** o cualquier SGBD distinto de MySQL
- ❌ **Laravel, Symfony, CodeIgniter** o cualquier framework PHP
- ❌ **Bootstrap, Tailwind CSS** (se permite CSS propio; pedir autorización expresa para librerías de utilidad)
- ❌ **Scraping automático** de LinkedIn, redes sociales o web sin intervención humana
- ❌ **Pasarelas de pago** (Stripe, PayPal, Izipay, etc.)
- ❌ **Bases de datos en la nube** (Firebase, Supabase, PlanetScale, etc.)
- ❌ Cualquier servicio externo que procese datos personales reales sin cumplir Ley N.° 29733

---

## Detalles de integración obligatorios

### API de Gemini
- Llamadas desde PHP via `curl` o `file_get_contents` con la clave en variable de entorno.
- El prompt **siempre** incluye instrucción de responder con JSON y el schema esperado.
- La respuesta debe validarse contra JSON Schema antes de persistir en MySQL.
- Ante prompt injection en la fuente, tratar como dato no confiable y no elevar estado.

### Servidor MCP (Python, solo lectura)
- Conecta a MySQL con credenciales de solo lectura (usuario MySQL sin `INSERT/UPDATE/DELETE`).
- Expone herramientas de consulta al agente n8n (Estratega R01).
- No ejecuta escrituras; cualquier operación de escritura viola la regla del reto.

### n8n
- Orquesta el flujo del Estratega: llama al MCP, genera plan R01, exporta PDF.
- No envía correos ni mensajes automáticos a contactos externos.

### Mermaid
- Todo diagrama ER, de flujo o de secuencia se escribe en Mermaid dentro de archivos `.md`.
- No usar herramientas de diagramas externas (Lucidchart, draw.io, etc.) como artefactos principales.

---

## Entorno de desarrollo

- **SO:** Windows con XAMPP instalado.
- **Raíz web:** `c:/xampp/htdocs/preverix-JosemariaNapanAparcana/`
- **PHP CLI:** disponible en `c:/xampp/php/php.exe`
- **MySQL CLI:** disponible en `c:/xampp/mysql/bin/mysql.exe`
- **Python:** disponible en PATH para el servidor MCP.
