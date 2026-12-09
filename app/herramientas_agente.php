<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Herramientas de consulta de solo lectura para el agente en PHP.
 *
 * Reglas de seguridad (R-12.1 / INV-7):
 *   - Conecta exclusivamente con `MCP_DB_USER` y `MCP_DB_PASS` definidos en `.env`.
 *   - Prohibido conectarse como `root`.
 *   - Ejecuta únicamente consultas `SELECT`.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auditor.php';

/**
 * Abre una conexión PDO de solo lectura usando MCP_DB_USER / MCP_DB_PASS del .env.
 */
function obtenerConexionSoloLectura(): PDO
{
    static $pdoRo = null;

    if ($pdoRo instanceof PDO) {
        return $pdoRo;
    }

    $usuario = trim((string)(getenv('MCP_DB_USER') ?: ($_ENV['MCP_DB_USER'] ?? '')));
    $password = (string)(getenv('MCP_DB_PASS') !== false ? getenv('MCP_DB_PASS') : ($_ENV['MCP_DB_PASS'] ?? ''));
    $host = trim((string)(getenv('DB_HOST') ?: '127.0.0.1'));
    $port = trim((string)(getenv('DB_PORT') ?: '3306'));
    $database = trim((string)(getenv('DB_NAME') ?: 'preverix'));

    if ($usuario === '') {
        throw new RuntimeException('MCP_DB_USER no está configurado en el archivo .env.');
    }
    if (strtolower($usuario) === 'root') {
        throw new RuntimeException("Prohibido usar 'root' en las herramientas de solo lectura.");
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $host,
        $port,
        $database,
        DB_CHARSET
    );

    $pdoRo = new PDO($dsn, $usuario, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdoRo;
}

/**
 * Ejecuta únicamente sentencias SELECT usando la conexión de solo lectura.
 *
 * @param array<int|string, mixed> $params
 * @return array<int, array<string, mixed>>
 */
function ejecutarSelectSoloLectura(string $sql, array $params = []): array
{
    if (!str_starts_with(strtoupper(ltrim($sql)), 'SELECT')) {
        throw new InvalidArgumentException('Operación rechazada: solo se permiten consultas SELECT.');
    }

    $pdo = obtenerConexionSoloLectura();
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Herramienta 1: Busca cargos en MySQL y devuelve su título literal, traducción y estado más reciente.
 *
 * @return array{total: int, cargos: array<int, array<string, mixed>>}
 */
function buscar_cargos(
    ?string $familia = null,
    ?string $nivel = null,
    bool $soloSinTitular = false
): array {
    $condiciones = ['1 = 1'];
    $params = [];

    if ($familia !== null && trim($familia) !== '') {
        $condiciones[] = 'c.familia_funcional = ?';
        $params[] = trim($familia);
    }

    if ($nivel !== null && trim($nivel) !== '') {
        $condiciones[] = 'c.nivel = ?';
        $params[] = trim($nivel);
    }

    if ($soloSinTitular) {
        $condiciones[] = 'v.id IS NULL';
    }

    $whereSql = implode(' AND ', $condiciones);

    $sql = "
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
        WHERE {$whereSql}
        GROUP BY
            c.id, c.titulo_literal, c.idioma_original, c.traduccion_es,
            c.familia_funcional, c.nivel, s.nombre, o.nombre_comercial
        ORDER BY c.id ASC
    ";

    $cargos = ejecutarSelectSoloLectura($sql, $params);
    return [
        'total'  => count($cargos),
        'cargos' => $cargos,
    ];
}

/**
 * Herramienta 2: Devuelve las afirmaciones de un cargo o persona (ID, 'C-<id>', 'P-<id>' o nombre/título).
 *
 * @return array<string, mixed>
 */
function ver_afirmaciones(string $codigoEntidad): array
{
    $codigo = trim($codigoEntidad);
    if ($codigo === '') {
        return [
            'codigo_entidad' => $codigoEntidad,
            'total'          => 0,
            'afirmaciones'   => [],
            'mensaje'        => 'Debe proporcionar un código o nombre de entidad.',
        ];
    }

    $entidades = [];
    $codigoUpper = strtoupper($codigo);

    if (ctype_digit($codigo)) {
        $entidadId = (int)$codigo;
        foreach (ejecutarSelectSoloLectura('SELECT id, titulo_literal AS nombre FROM cargo WHERE id = ?', [$entidadId]) as $c) {
            $entidades[] = ['cargo', (int)$c['id'], (string)$c['nombre']];
        }
        foreach (ejecutarSelectSoloLectura('SELECT id, nombre FROM persona WHERE id = ?', [$entidadId]) as $p) {
            $entidades[] = ['persona', (int)$p['id'], (string)$p['nombre']];
        }
    } elseif (str_starts_with($codigoUpper, 'C-') && ctype_digit(substr($codigo, 2))) {
        $entidadId = (int)substr($codigo, 2);
        foreach (ejecutarSelectSoloLectura('SELECT id, titulo_literal AS nombre FROM cargo WHERE id = ?', [$entidadId]) as $c) {
            $entidades[] = ['cargo', (int)$c['id'], (string)$c['nombre']];
        }
    } elseif (str_starts_with($codigoUpper, 'P-') && ctype_digit(substr($codigo, 2))) {
        $entidadId = (int)substr($codigo, 2);
        foreach (ejecutarSelectSoloLectura('SELECT id, nombre FROM persona WHERE id = ?', [$entidadId]) as $p) {
            $entidades[] = ['persona', (int)$p['id'], (string)$p['nombre']];
        }
    } else {
        $patron = '%' . $codigo . '%';
        foreach (ejecutarSelectSoloLectura('SELECT id, titulo_literal AS nombre FROM cargo WHERE titulo_literal LIKE ?', [$patron]) as $c) {
            $entidades[] = ['cargo', (int)$c['id'], (string)$c['nombre']];
        }
        foreach (ejecutarSelectSoloLectura('SELECT id, nombre FROM persona WHERE nombre LIKE ?', [$patron]) as $p) {
            $entidades[] = ['persona', (int)$p['id'], (string)$p['nombre']];
        }
    }

    if ($entidades === []) {
        return [
            'codigo_entidad' => $codigoEntidad,
            'total'          => 0,
            'afirmaciones'   => [],
            'mensaje'        => 'No se encontró ningún cargo o persona que coincida con el código indicado.',
        ];
    }

    $afirmacionesResultado = [];
    $sqlAfirmaciones = '
        SELECT
            a.id AS afirmacion_id,
            a.sujeto_tipo,
            a.sujeto_id,
            ? AS entidad_nombre,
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
        WHERE a.sujeto_tipo = ?
          AND a.sujeto_id = ?
        ORDER BY a.es_historico ASC, a.version DESC, a.id DESC
    ';

    foreach ($entidades as [$sujetoTipo, $sujetoId, $nombreEntidad]) {
        $filas = ejecutarSelectSoloLectura($sqlAfirmaciones, [$nombreEntidad, $sujetoTipo, $sujetoId]);
        foreach ($filas as $fila) {
            $afirmacionesResultado[] = $fila;
        }
    }

    return [
        'codigo_entidad' => $codigoEntidad,
        'total'          => count($afirmacionesResultado),
        'afirmaciones'   => $afirmacionesResultado,
    ];
}

/**
 * Herramienta 3: Audita la matriz 3×3 llamando a `auditar_matriz` con conexión de solo lectura.
 *
 * @return array<string, mixed>
 */
function ver_vacios(): array
{
    return auditar_matriz(obtenerConexionSoloLectura());
}

/**
 * Herramienta 4: Devuelve la ficha del expediente del caso y las acciones R01 con su estado.
 *
 * @return array{expediente: ?array<string, mixed>, total_acciones: int, acciones_r01: array<int, array<string, mixed>>}
 */
function ver_expediente(): array
{
    $expedientes = ejecutarSelectSoloLectura(
        'SELECT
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
         LIMIT 1'
    );

    $expediente = $expedientes[0] ?? null;
    if ($expediente === null) {
        return [
            'expediente'     => null,
            'total_acciones' => 0,
            'acciones_r01'   => [],
        ];
    }

    $acciones = ejecutarSelectSoloLectura(
        'SELECT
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
         WHERE a.expediente_id = ?
         ORDER BY a.id ASC',
        [(int)$expediente['id']]
    );

    return [
        'expediente'     => $expediente,
        'total_acciones' => count($acciones),
        'acciones_r01'   => $acciones,
    ];
}
