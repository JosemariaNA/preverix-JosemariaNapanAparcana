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

try:
    from mcp.server.mcpserver import MCPServer
except ImportError:
    from mcp.server.fastmcp import FastMCP as MCPServer  # type: ignore[no-redef]

RAIZ_PROYECTO = Path(__file__).resolve().parent.parent
load_dotenv(RAIZ_PROYECTO / ".env")

mcp = MCPServer("preverix-readonly")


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


_CONSULTAS_D0: dict[tuple[str, str], dict[str, str]] = {
    ("Compras", "Jefatura"): {
        "codigo": "Crítica 1",
        "es": '"Minera Las Bambas" superintendente OR jefe compras abastecimiento',
        "en": '"Minera Las Bambas" procurement OR purchasing superintendent OR head',
    },
    ("Contratos", "Jefatura"): {
        "codigo": "Crítica 2",
        "es": '"Minera Las Bambas" superintendente OR jefe contratos proveedores',
        "en": '"Minera Las Bambas" contracts superintendent OR head vendor',
    },
    ("Compras", "Operativo"): {
        "codigo": "Crítica 3",
        "es": '"Minera Las Bambas" comprador OR especialista abastecimiento homologación',
        "en": '"Minera Las Bambas" buyer OR procurement specialist supplier registration',
    },
}


def _clasificar_celda_auditor(aplica: bool, afirmaciones_vigentes: list[dict[str, Any]]) -> str:
    """Clasifica una celda de `celda_matriz` en uno de los 5 estados oficiales."""
    if not aplica:
        return "No aplica"
    if not afirmaciones_vigentes:
        return "Sin evidencia"

    tiene_cliente_o_corroborado = False
    tiene_parcial = False
    todas_sugeridas_o_conflicto = True

    for af in afirmaciones_vigentes:
        estado_ev = str(af.get("estado_evidencia") or "")
        vigencia = str(af.get("vigencia") or "")
        if vigencia == "vigente con evidencia" and estado_ev in (
            "Confirmado por el cliente",
            "Corroborado por fuentes independientes",
        ):
            tiene_cliente_o_corroborado = True
        if estado_ev in ("Reportado por tercero", "Declarado por el profesional"):
            tiene_parcial = True
        if estado_ev not in ("Sugerido por PREVERIX", "Pendiente o en conflicto"):
            todas_sugeridas_o_conflicto = False

    if tiene_cliente_o_corroborado:
        return "Con evidencia del cliente"
    if tiene_parcial:
        return "Evidencia parcial"
    if todas_sugeridas_o_conflicto:
        return "Solo sugerida"
    return "Evidencia parcial"


@mcp.tool()
def ver_vacios() -> dict[str, Any]:
    """
    Audita las 9 celdas de `celda_matriz` en modo solo lectura (sin IA), clasifica cada celda
    y devuelve los vacíos declarados con su motivo y tarea correctiva (incluyendo consultas D0).
    """
    filas_celdas = _ejecutar_select(
        """
        SELECT id, expediente_id, familia, nivel, aplica, prioridad, estado_investigacion
        FROM celda_matriz
        ORDER BY
            FIELD(familia, 'Compras', 'Contratos', 'Tecnico', 'Logistica'),
            FIELD(nivel, 'Gerencia', 'Jefatura', 'Operativo')
        """
    )
    filas_cargos = _ejecutar_select(
        "SELECT id, titulo_literal, familia_funcional, nivel FROM cargo ORDER BY id ASC"
    )
    filas_afirmaciones = _ejecutar_select(
        """
        SELECT id, sujeto_id, atributo, valor, estado_evidencia, vigencia
        FROM afirmacion
        WHERE es_historico = 0
          AND sujeto_tipo = 'cargo'
          AND vigencia = 'vigente con evidencia'
        ORDER BY id ASC
        """
    )

    afirmaciones_por_cargo: dict[int, list[dict[str, Any]]] = {}
    for af in filas_afirmaciones:
        afirmaciones_por_cargo.setdefault(int(af["sujeto_id"]), []).append(af)

    cargos_por_celda: dict[tuple[str, str], list[dict[str, Any]]] = {}
    for cargo in filas_cargos:
        clave = (str(cargo["familia_funcional"]), str(cargo["nivel"]))
        cargos_por_celda.setdefault(clave, []).append(cargo)

    celdas: list[dict[str, Any]] = []
    vacios: list[dict[str, Any]] = []

    for fila in filas_celdas:
        familia = str(fila["familia"])
        nivel = str(fila["nivel"])
        aplica = int(fila["aplica"]) == 1
        prioridad = str(fila["prioridad"])
        cargos_celda = cargos_por_celda.get((familia, nivel), [])

        afirmaciones_celda: list[dict[str, Any]] = []
        for cargo in cargos_celda:
            afirmaciones_celda.extend(afirmaciones_por_cargo.get(int(cargo["id"]), []))

        estado = _clasificar_celda_auditor(aplica, afirmaciones_celda)
        es_vacio = estado in ("Sin evidencia", "Solo sugerida", "Evidencia parcial")

        celdas.append(
            {
                "id": int(fila["id"]),
                "celda": f"{familia} · {nivel}",
                "familia": familia,
                "nivel": nivel,
                "aplica": aplica,
                "prioridad": prioridad,
                "estado": estado,
                "es_vacio": es_vacio,
                "total_cargos": len(cargos_celda),
                "total_afirmaciones": len(afirmaciones_celda),
            }
        )

        if es_vacio:
            consultas_d0 = _CONSULTAS_D0.get((familia, nivel))
            if estado == "Sin evidencia":
                motivo = (
                    "No existen cargos ni afirmaciones vigentes registradas para esta celda."
                    if not cargos_celda
                    else f"Existen {len(cargos_celda)} cargo(s) registrado(s), pero ninguna afirmación vigente apunta a esta celda."
                )
            elif estado == "Solo sugerida":
                motivo = (
                    f"Todas las afirmaciones vigentes ({len(afirmaciones_celda)}) están en «Sugerido por PREVERIX» o «Pendiente o en conflicto»."
                )
            else:
                motivo = (
                    f"Existen afirmaciones externas ({len(afirmaciones_celda)}), pero ninguna «Confirmado por el cliente» ni «Corroborado por fuentes independientes»."
                )

            if consultas_d0 is not None:
                tarea = (
                    f"Ejecutar búsqueda documental ({consultas_d0['codigo']}) con fuentes oficiales o independientes. "
                    f"Consulta ES: {consultas_d0['es']} | Consulta EN: {consultas_d0['en']}"
                )
            else:
                tarea = (
                    f"Recopilar al menos una fuente oficial del cliente o dos fuentes independientes para {familia} · {nivel}."
                )

            vacios.append(
                {
                    "celda": f"{familia} · {nivel}",
                    "familia": familia,
                    "nivel": nivel,
                    "prioridad": prioridad,
                    "estado": estado,
                    "motivo": motivo,
                    "tarea_correctiva": tarea,
                    "consultas_d0": consultas_d0,
                }
            )

    peso_prioridad = {"Alta": 1, "Media": 2, "Baja": 3}
    peso_familia = {"Compras": 1, "Contratos": 2, "Tecnico": 3, "Logistica": 4}
    peso_nivel = {"Gerencia": 1, "Jefatura": 2, "Operativo": 3}
    vacios.sort(
        key=lambda v: (
            peso_prioridad.get(v["prioridad"], 9),
            peso_familia.get(v["familia"], 9),
            peso_nivel.get(v["nivel"], 9),
        )
    )

    total_vacios = len(vacios)
    mensaje_cierre = (
        "Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos"
        if total_vacios == 0
        else f"Vacíos declarados: {total_vacios} celda(s) requieren evidencia confirmada por el cliente o corroborada por fuentes independientes. Ninguna fuente registrada prueba cobertura total."
    )

    return {
        "celdas": celdas,
        "vacios": vacios,
        "total_vacios": total_vacios,
        "mensaje_cierre": mensaje_cierre,
    }


@mcp.tool()
def ver_expediente() -> dict[str, Any]:
    """
    Devuelve la ficha del expediente del caso y las 6 acciones R01 con su estado actual.
    """
    expedientes = _ejecutar_select(
        """
        SELECT
            e.id,
            e.cliente_id,
            o.razon_social,
            o.nombre_comercial,
            o.dominio_oficial,
            e.oferta,
            e.ruta,
            e.objetivo,
            e.sector,
            e.profundidad,
            e.idiomas,
            e.estado_hito
        FROM expediente e
        INNER JOIN organizacion o ON o.id = e.cliente_id
        ORDER BY e.id ASC
        LIMIT 1
        """
    )

    if not expedientes:
        return {
            "expediente": None,
            "total_acciones": 0,
            "acciones_r01": [],
        }

    expediente = expedientes[0]
    acciones = _ejecutar_select(
        """
        SELECT
            a.id,
            a.expediente_id,
            a.celda_id,
            cm.familia AS celda_familia,
            cm.nivel AS celda_nivel,
            cm.prioridad AS celda_prioridad,
            a.descripcion,
            a.responsable,
            a.fecha_objetivo,
            a.canal,
            a.estado
        FROM accion a
        LEFT JOIN celda_matriz cm ON cm.id = a.celda_id
        WHERE a.expediente_id = %s
        ORDER BY a.id ASC
        """,
        (int(expediente["id"]),),
    )

    return {
        "expediente": expediente,
        "total_acciones": len(acciones),
        "acciones_r01": acciones,
    }


if __name__ == "__main__":
    mcp.run()
