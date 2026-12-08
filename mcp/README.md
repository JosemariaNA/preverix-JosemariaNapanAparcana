# Servidor MCP Python (Solo Lectura) — PREVERIX PMV

Servidor MCP en Python que expone consultas de **solo lectura (`SELECT`)** sobre MySQL para el agente Estratega R01 o clientes MCP compatibles como Visual Studio Code.

## 1. Crear el usuario MySQL de solo lectura

Nunca uses `root` para el servidor MCP. Ejecuta en MySQL / phpMyAdmin el script [database/mcp_readonly_user.sql](../database/mcp_readonly_user.sql) y configura las credenciales en el `.env` de la raíz del proyecto:

```env
DB_HOST=127.0.0.1
DB_NAME=preverix
MCP_DB_USER=preverix_mcp_ro
MCP_DB_PASS=Cambiar_Password_MCP_2026!
```

## 2. Instalar dependencias en Python

Desde la raíz del proyecto (o dentro de un entorno virtual):

```bash
pip install mcp mysql-connector-python python-dotenv
```

## 3. Probar el servidor manualmente

```bash
python mcp/servidor.py
```

## 4. Configuración en Visual Studio Code

Crea o actualiza el archivo `.vscode/mcp.json` en tu proyecto (o en tu configuración de usuario de VS Code) con el siguiente JSON:

```json
{
  "servers": {
    "preverix-mcp-readonly": {
      "type": "stdio",
      "command": "python",
      "args": [
        "c:/xampp/htdocs/preverix-JosemariaNapanAparcana/mcp/servidor.py"
      ]
    }
  }
}
```

## 5. Herramientas expuestas

- `buscar_cargos(familia=None, nivel=None, solo_sin_titular=False)`: lista los cargos con `titulo_literal`, `traduccion_es` y su `estado_evidencia`.
- `ver_afirmaciones(codigo_entidad)`: devuelve las afirmaciones de un cargo o persona (`id`, `C-<id>`, `P-<id>` o nombre/título) junto con `estado_evidencia`, `vigencia`, `fuente` y fechas.
