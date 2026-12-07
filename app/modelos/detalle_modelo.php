<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Modelo PDO para P3 (Detalle con evidencia atributo por atributo).
 * Cumple INV-1, INV-2, INV-3, INV-4, INV-5, INV-6 e INV-8 usando sentencias preparadas nativas.
 */
class DetalleModelo
{
    public const TIPOS_PERMITIDOS = ['cargo', 'persona', 'organizacion'];

    public const ESTADOS_HECHO = [
        'Confirmado por el cliente',
        'Declarado por el profesional',
        'Corroborado por fuentes independientes',
        'Reportado por tercero',
        'Validado por el usuario',
    ];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Valida parámetros de entrada de P3 (`tipo` e `id`).
     *
     * @param array<string, mixed> $query
     * @return array{valido: bool, errores: array<string, string>, tipo: string, id: int|null}
     */
    public static function validarParametros(array $query): array
    {
        $errores = [];
        $tipo = strtolower(trim((string)($query['tipo'] ?? 'cargo')));
        $idRaw = isset($query['id']) ? trim((string)$query['id']) : '';
        $id = null;

        if (!in_array($tipo, self::TIPOS_PERMITIDOS, true)) {
            $errores['tipo'] = 'El tipo de entidad debe ser «cargo», «persona» u «organizacion».';
        }

        if ($idRaw !== '') {
            if (!ctype_digit($idRaw) || (int)$idRaw <= 0) {
                $errores['id'] = 'El identificador debe ser un entero positivo.';
            } else {
                $id = (int)$idRaw;
            }
        }

        return [
            'valido'  => count($errores) === 0,
            'errores' => $errores,
            'tipo'    => $tipo,
            'id'      => $id,
        ];
    }

    /**
     * Obtiene el catálogo rápido de cargos y personas para navegación directa en P3.
     *
     * @return array{cargos: array<int, array<string, mixed>>, personas: array<int, array<string, mixed>>}
     */
    public function obtenerIndiceNavegacion(): array
    {
        $stmtCargos = $this->pdo->prepare(
            'SELECT c.id, c.titulo_literal, c.idioma_original, c.familia_funcional, c.nivel, s.nombre AS sede_nombre
             FROM cargo c
             INNER JOIN sede s ON s.id = c.sede_id
             ORDER BY c.id ASC'
        );
        $stmtCargos->execute();

        $stmtPersonas = $this->pdo->prepare(
            'SELECT p.id, p.nombre, p.es_simulado, v.cargo_id
             FROM persona p
             LEFT JOIN vinculo v ON v.persona_id = p.id
             ORDER BY p.id ASC'
        );
        $stmtPersonas->execute();

        return [
            'cargos'   => $stmtCargos->fetchAll(),
            'personas' => $stmtPersonas->fetchAll(),
        ];
    }

    /**
     * Obtiene el detalle completo de un cargo, persona u organización con sus atributos
     * estructurales separados y sus afirmaciones agrupadas por atributo con historial
     * completo de versiones y fuentes asociadas.
     *
     * @return array<string, mixed>|null
     */
    public function obtenerDetalle(string $tipo, ?int $id = null): ?array
    {
        if ($tipo === 'cargo') {
            return $this->obtenerDetalleCargo($id);
        }
        if ($tipo === 'persona') {
            return $this->obtenerDetallePersona($id);
        }
        if ($tipo === 'organizacion') {
            return $this->obtenerDetalleOrganizacion($id);
        }
        return null;
    }

    /**
     * Detalle de un cargo separando explícitamente `titulo_literal`, `idioma_original`
     * y `traduccion_es` (INV-2) y separando `cargo`, `vinculo` y `persona` (INV-3).
     *
     * @return array<string, mixed>|null
     */
    private function obtenerDetalleCargo(?int $id): ?array
    {
        if ($id === null) {
            // Por defecto, elegir primero un cargo con múltiples versiones (INV-6) o el primero disponible
            $stmtDef = $this->pdo->prepare(
                "SELECT c.id
                 FROM cargo c
                 LEFT JOIN afirmacion a ON a.sujeto_tipo = 'cargo' AND a.sujeto_id = c.id
                 GROUP BY c.id
                 ORDER BY MAX(COALESCE(a.version, 0)) DESC, c.id ASC
                 LIMIT 1"
            );
            $stmtDef->execute();
            $def = $stmtDef->fetch();
            if (!is_array($def)) {
                return null;
            }
            $id = (int)$def['id'];
        }

        $sql = <<<'SQL'
            SELECT
                c.id,
                c.titulo_literal,
                c.idioma_original,
                c.traduccion_es,
                c.familia_funcional,
                c.nivel,
                s.id AS sede_id,
                s.nombre AS sede_nombre,
                s.ciudad AS sede_ciudad,
                s.pais AS sede_pais,
                s.tipo AS sede_tipo,
                o.id AS organizacion_id,
                o.razon_social AS organizacion_nombre,
                e.id AS expediente_id
            FROM cargo c
            INNER JOIN sede s ON s.id = c.sede_id
            INNER JOIN organizacion o ON o.id = s.organizacion_id
            LEFT JOIN expediente e ON e.cliente_id = o.id
            WHERE c.id = :id
            LIMIT 1
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $cargo = $stmt->fetch();

        if (!is_array($cargo)) {
            return null;
        }

        // Vínculos asociados a este cargo (entidades separadas: INV-3)
        $stmtVinc = $this->pdo->prepare(
            'SELECT
                v.id AS vinculo_id,
                v.fecha_inicio,
                v.fecha_fin,
                v.es_vigente,
                p.id AS persona_id,
                p.nombre AS persona_nombre,
                p.es_simulado
             FROM vinculo v
             INNER JOIN persona p ON p.id = v.persona_id
             WHERE v.cargo_id = :cargo_id
             ORDER BY v.es_vigente DESC, v.id ASC'
        );
        $stmtVinc->execute([':cargo_id' => $id]);
        $vinculos = [];
        foreach ($stmtVinc->fetchAll() as $v) {
            $pNombre = (string)$v['persona_nombre'];
            $vinculos[] = [
                'vinculo_id'       => (int)$v['vinculo_id'],
                'persona_id'       => (int)$v['persona_id'],
                'persona_nombre'   => $pNombre,
                'es_simulado_demo' => ((int)$v['es_simulado'] === 1) || str_starts_with($pNombre, 'DEMO-'),
                'fecha_inicio'     => $v['fecha_inicio'] !== null ? (string)$v['fecha_inicio'] : null,
                'fecha_fin'        => $v['fecha_fin'] !== null ? (string)$v['fecha_fin'] : null,
                'es_vigente'       => (int)$v['es_vigente'] === 1,
            ];
        }

        $expedienteId = $cargo['expediente_id'] !== null ? (int)$cargo['expediente_id'] : null;
        $gruposAtributos = $this->obtenerAfirmacionesPorAtributo('cargo', $id, $expedienteId);

        $tituloLiteral = (string)$cargo['titulo_literal'];

        return [
            'tipo'              => 'cargo',
            'id'                => (int)$cargo['id'],
            'expediente_id'     => $expedienteId,
            'es_simulado_demo'  => str_starts_with($tituloLiteral, 'DEMO-'),
            'ficha_cargo_inv2'  => [
                'titulo_literal'  => $tituloLiteral,
                'idioma_original' => (string)$cargo['idioma_original'],
                'traduccion_es'   => $cargo['traduccion_es'] !== null ? (string)$cargo['traduccion_es'] : null,
            ],
            'atributos_entidad' => [
                'id'                  => (int)$cargo['id'],
                'organizacion_id'     => (int)$cargo['organizacion_id'],
                'organizacion_nombre' => (string)$cargo['organizacion_nombre'],
                'sede_nombre'         => (string)$cargo['sede_nombre'],
                'sede_ubicacion'      => (string)$cargo['sede_ciudad'] . ', ' . (string)$cargo['sede_pais'] . ' (' . (string)$cargo['sede_tipo'] . ')',
                'familia_funcional'   => (string)$cargo['familia_funcional'],
                'nivel'               => (string)$cargo['nivel'],
            ],
            'vinculos'          => $vinculos,
            'atributos_evidencia' => $gruposAtributos,
        ];
    }

    /**
     * Detalle de una persona sin columnas de correo ni teléfono (INV-8),
     * separada de `cargo` mediante `vinculo` donde `cargo_id` admite NULL (INV-3).
     *
     * @return array<string, mixed>|null
     */
    private function obtenerDetallePersona(?int $id): ?array
    {
        if ($id === null) {
            $stmtDef = $this->pdo->prepare('SELECT id FROM persona ORDER BY id ASC LIMIT 1');
            $stmtDef->execute();
            $def = $stmtDef->fetch();
            if (!is_array($def)) {
                return null;
            }
            $id = (int)$def['id'];
        }

        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.nombre, p.es_simulado
             FROM persona p
             WHERE p.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $persona = $stmt->fetch();

        if (!is_array($persona)) {
            return null;
        }

        $stmtVinc = $this->pdo->prepare(
            'SELECT
                v.id AS vinculo_id,
                v.organizacion_id,
                v.cargo_id,
                v.fecha_inicio,
                v.fecha_fin,
                v.es_vigente,
                o.razon_social AS organizacion_nombre,
                e.id AS expediente_id,
                c.titulo_literal AS cargo_titulo_literal,
                c.idioma_original AS cargo_idioma,
                c.traduccion_es AS cargo_traduccion_es,
                c.familia_funcional AS cargo_familia,
                c.nivel AS cargo_nivel,
                s.nombre AS sede_nombre
             FROM vinculo v
             INNER JOIN organizacion o ON o.id = v.organizacion_id
             LEFT JOIN expediente e ON e.cliente_id = o.id
             LEFT JOIN cargo c ON c.id = v.cargo_id
             LEFT JOIN sede s ON s.id = c.sede_id
             WHERE v.persona_id = :persona_id
             ORDER BY v.es_vigente DESC, v.id ASC'
        );
        $stmtVinc->execute([':persona_id' => $id]);

        $vinculos = [];
        $expedienteId = null;
        $idsVinculos = [];

        foreach ($stmtVinc->fetchAll() as $v) {
            if ($expedienteId === null && $v['expediente_id'] !== null) {
                $expedienteId = (int)$v['expediente_id'];
            }
            $vid = (int)$v['vinculo_id'];
            $idsVinculos[] = $vid;

            $vinculos[] = [
                'vinculo_id'          => $vid,
                'organizacion_id'     => (int)$v['organizacion_id'],
                'organizacion_nombre' => (string)$v['organizacion_nombre'],
                'cargo_id'            => $v['cargo_id'] !== null ? (int)$v['cargo_id'] : null,
                'cargo_titulo_literal'=> $v['cargo_titulo_literal'] !== null ? (string)$v['cargo_titulo_literal'] : null,
                'cargo_idioma'        => $v['cargo_idioma'] !== null ? (string)$v['cargo_idioma'] : null,
                'cargo_traduccion_es' => $v['cargo_traduccion_es'] !== null ? (string)$v['cargo_traduccion_es'] : null,
                'cargo_familia'       => $v['cargo_familia'] !== null ? (string)$v['cargo_familia'] : null,
                'cargo_nivel'         => $v['cargo_nivel'] !== null ? (string)$v['cargo_nivel'] : null,
                'sede_nombre'         => $v['sede_nombre'] !== null ? (string)$v['sede_nombre'] : null,
                'fecha_inicio'        => $v['fecha_inicio'] !== null ? (string)$v['fecha_inicio'] : null,
                'fecha_fin'           => $v['fecha_fin'] !== null ? (string)$v['fecha_fin'] : null,
                'es_vigente'          => (int)$v['es_vigente'] === 1,
            ];
        }

        $gruposPersona = $this->obtenerAfirmacionesPorAtributo('persona', $id, $expedienteId);
        foreach ($idsVinculos as $vid) {
            $gruposVinculo = $this->obtenerAfirmacionesPorAtributo('vinculo', $vid, $expedienteId);
            foreach ($gruposVinculo as $gv) {
                $gv['atributo'] = 'vínculo#' . $vid . ' · ' . $gv['atributo'];
                $gruposPersona[] = $gv;
            }
        }

        $nombre = (string)$persona['nombre'];
        $esSimulado = ((int)$persona['es_simulado'] === 1) || str_starts_with($nombre, 'DEMO-');

        return [
            'tipo'              => 'persona',
            'id'                => (int)$persona['id'],
            'expediente_id'     => $expedienteId,
            'es_simulado_demo'  => $esSimulado,
            'atributos_entidad' => [
                'id'             => (int)$persona['id'],
                'nombre'         => $nombre,
                'es_simulado'    => (int)$persona['es_simulado'] === 1,
                'proteccion_ley' => 'Sin columnas de correo ni teléfono en esquema (Ley N.° 29733 · INV-8)',
            ],
            'vinculos'            => $vinculos,
            'atributos_evidencia' => $gruposPersona,
        ];
    }

    /**
     * Detalle opcional de la organización cliente para inspeccionar también sus afirmaciones versionadas.
     *
     * @return array<string, mixed>|null
     */
    private function obtenerDetalleOrganizacion(?int $id): ?array
    {
        if ($id === null) {
            $id = 1;
        }

        $stmt = $this->pdo->prepare(
            'SELECT o.*, e.id AS expediente_id
             FROM organizacion o
             LEFT JOIN expediente e ON e.cliente_id = o.id
             WHERE o.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $org = $stmt->fetch();

        if (!is_array($org)) {
            return null;
        }

        $expedienteId = $org['expediente_id'] !== null ? (int)$org['expediente_id'] : null;
        $razon = (string)$org['razon_social'];

        return [
            'tipo'              => 'organizacion',
            'id'                => (int)$org['id'],
            'expediente_id'     => $expedienteId,
            'es_simulado_demo'  => str_starts_with($razon, 'DEMO-'),
            'atributos_entidad' => [
                'id'               => (int)$org['id'],
                'razon_social'     => $razon,
                'nombre_comercial' => (string)$org['nombre_comercial'],
                'alias_es'         => $org['alias_es'] !== null ? (string)$org['alias_es'] : null,
                'alias_en'         => $org['alias_en'] !== null ? (string)$org['alias_en'] : null,
                'dominio_oficial'  => $org['dominio_oficial'] !== null ? (string)$org['dominio_oficial'] : null,
            ],
            'vinculos'            => [],
            'atributos_evidencia' => $this->obtenerAfirmacionesPorAtributo('organizacion', (int)$org['id'], $expedienteId),
        ];
    }

    /**
     * Obtiene todas las afirmaciones de un sujeto agrupadas por `atributo`,
     * con INNER JOIN obligatorio a `fuente` (INV-1), fechas `fecha_dato` anulable
     * y `fecha_consulta` obligatoria (INV-4), estados/vigencias (INV-5) y el
     * historial completo de versiones separando la vigente de las históricas (INV-6).
     *
     * @return array<int, array<string, mixed>>
     */
    private function obtenerAfirmacionesPorAtributo(
        string $sujetoTipo,
        int $sujetoId,
        ?int $expedienteId
    ): array {
        $sql = <<<'SQL'
            SELECT
                a.id,
                a.atributo,
                a.valor,
                a.fuente_id,
                a.estado_evidencia,
                a.vigencia,
                a.fecha_dato AS afirmacion_fecha_dato,
                a.fecha_consulta AS afirmacion_fecha_consulta,
                a.version,
                a.es_historico,
                f.url AS fuente_url,
                f.dominio_raiz AS fuente_dominio,
                f.autor AS fuente_autor,
                f.seccion AS fuente_seccion,
                f.fecha_dato AS fuente_fecha_dato,
                f.fecha_consulta AS fuente_fecha_consulta
            FROM afirmacion a
            INNER JOIN fuente f ON f.id = a.fuente_id
            WHERE a.sujeto_tipo = :sujeto_tipo
              AND a.sujeto_id = :sujeto_id
              AND (:exp_id_nulo IS NULL OR a.expediente_id = :exp_id)
            ORDER BY a.atributo ASC, a.es_historico ASC, a.version DESC, a.id DESC
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':sujeto_tipo'  => $sujetoTipo,
            ':sujeto_id'    => $sujetoId,
            ':exp_id_nulo'  => $expedienteId,
            ':exp_id'       => $expedienteId,
        ]);

        $porAtributo = [];
        foreach ($stmt->fetchAll() as $f) {
            $attr = (string)$f['atributo'];
            $fuenteUrl = (string)$f['fuente_url'];
            $valor = (string)$f['valor'];
            $estado = (string)$f['estado_evidencia'];
            $esHistorico = ((int)$f['es_historico'] === 1) || ((string)$f['vigencia'] === 'histórico');

            $esFuenteDemo = str_starts_with($fuenteUrl, 'DEMO-');
            $esValorDemo = str_starts_with($valor, 'DEMO-') || str_starts_with($valor, 'DEMO:');

            $itemVersion = [
                'id'                    => (int)$f['id'],
                'version'               => (int)$f['version'],
                'es_historico'          => $esHistorico,
                'es_version_vigente'    => !$esHistorico,
                'valor'                 => $valor,
                'estado_evidencia'      => $estado,
                'vigencia'              => (string)$f['vigencia'],
                'es_sugerido_preverix'  => $estado === 'Sugerido por PREVERIX',
                'es_hecho_verificable'  => in_array($estado, self::ESTADOS_HECHO, true),
                'es_simulado_demo'      => $esFuenteDemo || $esValorDemo,
                'fecha_dato'            => $f['afirmacion_fecha_dato'] !== null ? (string)$f['afirmacion_fecha_dato'] : null,
                'fecha_consulta'        => (string)$f['afirmacion_fecha_consulta'],
                'fuente'                => [
                    'id'               => (int)$f['fuente_id'],
                    'url'              => $fuenteUrl,
                    'es_url_http'      => str_starts_with($fuenteUrl, 'http://') || str_starts_with($fuenteUrl, 'https://'),
                    'es_fuente_demo'   => $esFuenteDemo,
                    'dominio_raiz'     => (string)$f['fuente_dominio'],
                    'autor'            => $f['fuente_autor'] !== null ? (string)$f['fuente_autor'] : null,
                    'seccion'          => $f['fuente_seccion'] !== null ? (string)$f['fuente_seccion'] : null,
                    'fecha_dato'       => $f['fuente_fecha_dato'] !== null ? (string)$f['fuente_fecha_dato'] : null,
                    'fecha_consulta'   => (string)$f['fuente_fecha_consulta'],
                ],
            ];

            if (!isset($porAtributo[$attr])) {
                $porAtributo[$attr] = [
                    'atributo'           => $attr,
                    'total_versiones'    => 0,
                    'tiene_historial'    => false,
                    'versiones_vigentes' => [],
                    'versiones_historicas' => [],
                    'todas_las_versiones' => [],
                ];
            }

            $porAtributo[$attr]['total_versiones']++;
            $porAtributo[$attr]['todas_las_versiones'][] = $itemVersion;

            if ($esHistorico) {
                $porAtributo[$attr]['tiene_historial'] = true;
                $porAtributo[$attr]['versiones_historicas'][] = $itemVersion;
            } else {
                $porAtributo[$attr]['versiones_vigentes'][] = $itemVersion;
            }
        }

        return array_values($porAtributo);
    }
}
