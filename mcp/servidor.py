"""
PREVERIX PMV — Servidor MCP Python de solo lectura sobre MySQL.

Reglas de seguridad (R-12.1 / INV-7):
  - Conecta exclusivamente con `MCP_DB_USER` y `MCP_DB_PASS` definidos en `.env`.
  - Rechaza conectarse como `root`.
  - Ejecuta únicamente consultas `SELECT`.
"""

from __future__ import annotations

import os
from pathlib import Path
from typing import Any

import mysql.connector
from dotenv import load_dotenv
from mcp.server.fastmcp import FastMCP

RAIZ_PROYECTO = Path(__file__).resolve().parent.parent
load_dotenv(RAIZ_PROYECTO / ".env")

mcp = FastMCP("preverix-readonly")


def _obtener_conexion_solo_lectura() -> mysql.connector.MySQLConnection:
    """Abre una conexión MySQL de solo lectura usando MCP_DB_USER del .env."""
    usuario = (os.getenv("MCP_DB_USER") or "").strip()
    password = os.getenv("MCP_DB_PASS") or ""
    host = (os.getenv("DB_HOST") or "127.0.0.1").strip()
    database = (os.getenv("DB_NAME") or "preverix").strip()
    port = int((os.getenv("DB_PORT") or "3306").strip())

    if not usuario:
        raise RuntimeError("MCP_DB_USER no está configurado en el archivo .env.")
    if usuario.lower() == "root":
        raise RuntimeError("Prohibido usar 'root' en el servidor MCP de solo lectura.")

    return mysql.connector.connect(
        host=host,
        port=port,
        user=usuario,
        password=password,
        database=database,
        charset="utf8mb4",
    )


def _ejecutar_select(sql: str, params: tuple[Any, ...] = ()) -> list[dict[str, Any]]:
    """Ejecuta únicamente sentencias SELECT y devuelve filas como diccionarios."""
    if not sql.lstrip().upper().startswith("SELECT"):
        raise ValueError("Operación rechazada: el servidor MCP solo permite consultas SELECT.")

    conn = _obtener_conexion_solo_lectura()
    try:
        cursor = conn.cursor(dictionary=True)
        try:
            cursor.execute(sql, params)
            filas = cursor.fetchall()
            for fila in filas:
                for clave, valor in fila.items():
                    if hasattr(valor, "isoformat"):
                        fila[clave] = valor.isoformat()
            return filas
        finally:
            cursor.close()
    finally:
        conn.close()


@mcp.tool()
def buscar_cargos(
    familia: str | None = None,
    nivel: str | None = None,
    solo_sin_titular: bool = False,
) -> dict[str, Any]:
    """
    Busca cargos en la base de datos PREVERIX y devuelve su título original,
    traducción al español y estado de evidencia más reciente.

    Args:
        familia: Filtro opcional por familia_funcional (Compras, Contratos, Tecnico, Logistica).
        nivel: Filtro opcional por nivel (Gerencia, Jefatura, Operativo).
        solo_sin_titular: Si es True, devuelve únicamente cargos sin vínculo vigente.
    """
    condiciones: list[str] = ["1 = 1"]
    params: list[Any] = []

    if familia is not None and familia.strip() != "":
        condiciones.append("c.familia_funcional = %s")
        params.append(familia.strip())

    if nivel is not None and nivel.strip() != "":
        condiciones.append("c.nivel = %s")
        params.append(nivel.strip())

    if solo_sin_titular:
        condiciones.append("v.id IS NULL")

    where_sql = " AND ".join(condiciones)

    sql = f"""
        SELECT
            c.id AS cargo_id,
            c.titulo_literal,
            c.idioma_original,
            c.traduccion_es,
            c.familia_funcional,
            c.nivel,
            s.nombre AS sede,
            o.nombre_comercial AS organizacion,
            CASE WHEN COUNT(v.id) > 0 THEN 1 ELSE 0 END AS tiene_titular,
            COALESCE(
                (
                    SELECT a.estado_evidencia
                    FROM afirmacion a
                    WHERE a.sujeto_tipo = 'cargo'
                      AND a.sujeto_id = c.id
                      AND a.es_historico = 0
                    ORDER BY a.version DESC, a.id DESC
                    LIMIT 1
                ),
                'Sin evidencia'
            ) AS estado_evidencia
        FROM cargo c
        INNER JOIN sede s ON s.id = c.sede_id
        INNER JOIN organizacion o ON o.id = s.organizacion_id
        LEFT JOIN vinculo v ON v.cargo_id = c.id AND v.es_vigente = 1
        WHERE {where_sql}
        GROUP BY
            c.id, c.titulo_literal, c.idioma_original, c.traduccion_es,
            c.familia_funcional, c.nivel, s.nombre, o.nombre_comercial
        ORDER BY c.id ASC
    """

    cargos = _ejecutar_select(sql, tuple(params))
    return {
        "total": len(cargos),
        "cargos": cargos,
    }


@mcp.tool()
def ver_afirmaciones(codigo_entidad: str) -> dict[str, Any]:
    """
    Recibe el código o identificador de un cargo o persona (p. ej. '3', 'C-3',
    'P-4', 'DEMO-...') y devuelve sus afirmaciones con estado, vigencia, fuente y fechas.

    Args:
        codigo_entidad: ID numérico, código con prefijo (C-<id> / P-<id>) o nombre/título de la entidad.
    """
    codigo = (codigo_entidad or "").strip()
    if not codigo:
        return {
            "codigo_entidad": codigo_entidad,
            "total": 0,
            "afirmaciones": [],
            "mensaje": "Debe proporcionar un código o nombre de entidad.",
        }

    # Determinar objetivos (cargo / persona) según formato del código
    entidades: list[tuple[str, int, str]] = []
    codigo_upper = codigo.upper()

    if codigo.isdigit():
        entidad_id = int(codigo)
        for c in _ejecutar_select("SELECT id, titulo_literal AS nombre FROM cargo WHERE id = %s", (entidad_id,)):
            entidades.append(("cargo", int(c["id"]), str(c["nombre"])))
        for p in _ejecutar_select("SELECT id, nombre FROM persona WHERE id = %s", (entidad_id,)):
            entidades.append(("persona", int(p["id"]), str(p["nombre"])))
    elif codigo_upper.startswith("C-") and codigo[2:].isdigit():
        entidad_id = int(codigo[2:])
        for c in _ejecutar_select("SELECT id, titulo_literal AS nombre FROM cargo WHERE id = %s", (entidad_id,)):
            entidades.append(("cargo", int(c["id"]), str(c["nombre"])))
    elif codigo_upper.startswith("P-") and codigo[2:].isdigit():
        entidad_id = int(codigo[2:])
        for p in _ejecutar_select("SELECT id, nombre FROM persona WHERE id = %s", (entidad_id,)):
            entidades.append(("persona", int(p["id"]), str(p["nombre"])))
    else:
        patron = f"%{codigo}%"
        for c in _ejecutar_select("SELECT id, titulo_literal AS nombre FROM cargo WHERE titulo_literal LIKE %s", (patron,)):
            entidades.append(("cargo", int(c["id"]), str(c["nombre"])))
        for p in _ejecutar_select("SELECT id, nombre FROM persona WHERE nombre LIKE %s", (patron,)):
            entidades.append(("persona", int(p["id"]), str(p["nombre"])))

    if not entidades:
        return {
            "codigo_entidad": codigo_entidad,
            "total": 0,
            "afirmaciones": [],
            "mensaje": "No se encontró ningún cargo o persona que coincida con el código indicado.",
        }

    afirmaciones_resultado: list[dict[str, Any]] = []
    for sujeto_tipo, sujeto_id, nombre_entidad in entidades:
        sql = """
            SELECT
                a.id AS afirmacion_id,
                a.sujeto_tipo,
                a.sujeto_id,
                %s AS entidad_nombre,
                a.atributo,
                a.valor,
                a.estado_evidencia,
                a.vigencia,
                a.fecha_dato,
                a.fecha_consulta,
                a.version,
                a.es_historico,
                f.id AS fuente_id,
                f.url AS fuente_url,
                f.dominio_raiz AS fuente_dominio,
                f.tipo_fuente,
                f.autor AS fuente_autor,
                f.fecha_dato AS fuente_fecha_dato,
                f.fecha_consulta AS fuente_fecha_consulta
            FROM afirmacion a
            INNER JOIN fuente f ON f.id = a.fuente_id
            WHERE a.sujeto_tipo = %s
              AND a.sujeto_id = %s
            ORDER BY a.es_historico ASC, a.version DESC, a.id DESC
        """
        filas = _ejecutar_select(sql, (nombre_entidad, sujeto_tipo, sujeto_id))
        afirmaciones_resultado.extend(filas)

    return {
        "codigo_entidad": codigo_entidad,
        "total": len(afirmaciones_resultado),
        "afirmaciones": afirmaciones_resultado,
    }


if __name__ == "__main__":
    mcp.run()
