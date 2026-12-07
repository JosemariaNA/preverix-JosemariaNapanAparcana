<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Modelo PDO para P2 (Directorio de cargos y personas).
 * Cumple INV-1, INV-2, INV-3, INV-4, INV-5, INV-6 e INV-8 usando únicamente
 * sentencias preparadas nativas sobre PDO.
 */
class DirectorioModelo
{
    public const FAMILIAS_VALIDAS = ['Compras', 'Contratos', 'Tecnico', 'Logistica'];
    public const NIVELES_VALIDOS = ['Gerencia', 'Jefatura', 'Operativo'];

    public const ESTADOS_EVIDENCIA_VALIDOS = [
        'Confirmado por el cliente',
        'Declarado por el profesional',
        'Corroborado por fuentes independientes',
        'Reportado por tercero',
        'Sugerido por PREVERIX',
        'Pendiente o en conflicto',
        'Validado por el usuario',
    ];

    public const VIGENCIAS_VALIDAS = [
        'vigente con evidencia',
        'vigencia pendiente',
        'histórico',
    ];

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
     * Valida los filtros recibidos en P2 contra los catálogos cerrados (INV-5).
     *
     * @param array<string, mixed> $query
     * @return array{valido: bool, errores: array<string, string>, filtros: array<string, mixed>}
     */
    public static function validarFiltros(array $query): array
    {
        $errores = [];

        $expedienteId = isset($query['expediente_id']) && $query['expediente_id'] !== ''
            ? (int)$query['expediente_id']
            : null;
        $familia = trim((string)($query['familia'] ?? ''));
        $nivel = trim((string)($query['nivel'] ?? ''));
        $estadoEvidencia = trim((string)($query['estado_evidencia'] ?? ''));
        $vigencia = trim((string)($query['vigencia'] ?? ''));
        $ocultarSimulados = isset($query['ocultar_simulados']) && $query['ocultar_simulados'] === '1';

        if ($expedienteId !== null && $expedienteId <= 0) {
            $errores['expediente_id'] = 'El identificador de expediente no es válido.';
        }

        if ($familia !== '' && $familia !== 'SIN_CARGO' && !in_array($familia, self::FAMILIAS_VALIDAS, true)) {
            $errores['familia'] = 'La familia funcional no pertenece al catálogo permitido.';
        }

        if ($nivel !== '' && $nivel !== 'SIN_CARGO' && !in_array($nivel, self::NIVELES_VALIDOS, true)) {
            $errores['nivel'] = 'El nivel jerárquico no pertenece al catálogo permitido.';
        }

        if ($estadoEvidencia !== '' && !in_array($estadoEvidencia, self::ESTADOS_EVIDENCIA_VALIDOS, true)) {
            $errores['estado_evidencia'] = 'El estado de evidencia no pertenece a los 7 estados oficiales (INV-5).';
        }

        if ($vigencia !== '' && !in_array($vigencia, self::VIGENCIAS_VALIDAS, true)) {
            $errores['vigencia'] = 'La vigencia seleccionada no pertenece a las 3 vigencias oficiales (INV-5).';
        }

        return [
            'valido'  => count($errores) === 0,
            'errores' => $errores,
            'filtros' => [
                'expediente_id'     => $expedienteId,
                'familia'           => $familia,
                'nivel'             => $nivel,
                'estado_evidencia'  => $estadoEvidencia,
                'vigencia'          => $vigencia,
                'ocultar_simulados' => $ocultarSimulados,
            ],
        ];
    }

    /**
     * Obtiene el directorio completo (cargos + personas + afirmaciones con fuente)
     * aplicando los filtros solicitados.
     *
     * @param array<string, mixed> $filtros Filtros validados por validarFiltros()
     * @return array<string, mixed>
     */
    public function consultarDirectorio(array $filtros): array
    {
        $expediente = $this->resolverExpediente($filtros['expediente_id'] ?? null);
        if ($expediente === null) {
            return [
                'expediente'                => null,
                'evidencias_institucionales' => [],
                'cargos'                    => [],
                'personas'                  => [],
                'resumen'                   => [
                    'cargos_mostrados'        => 0,
                    'cargos_sin_titular'      => 0,
                    'personas_mostradas'      => 0,
                    'personas_sin_cargo'      => 0,
                    'institucionales_mostradas' => 0,
                    'afirmaciones_sugeridas'  => 0,
                    'registros_simulados'     => 0,
                ],
            ];
        }

        $expedienteId = (int)$expediente['id'];
        $organizacionId = (int)$expediente['cliente_id'];

        // 1. Cargar todas las afirmaciones del expediente con su fuente obligatoria (INV-1, INV-4, INV-5, INV-6, INV-8)
        $afirmacionesPorSujeto = $this->obtenerAfirmacionesIndexadas($expedienteId);

        // 2. Cargar evidencias institucionales (organizacion, sede, canal) para mostrar hechos reales del cliente
        $institucionalesBase = $this->obtenerEvidenciasInstitucionales($organizacionId, (string)$expediente['cliente'], $afirmacionesPorSujeto);

        // 3. Cargar todos los cargos de la organización con sus vínculos y personas opcionales (INV-2, INV-3)
        $todosCargos = $this->obtenerCargosBase($organizacionId, $afirmacionesPorSujeto);

        // 4. Cargar todas las personas vinculadas a la organización, incluyendo cargo_id IS NULL (INV-3, INV-8)
        $todasPersonas = $this->obtenerPersonasBase($organizacionId, $afirmacionesPorSujeto);

        // 5. Aplicar filtros funcionales (familia, nivel, estado_evidencia, vigencia, ocultar_simulados)
        $institucionalesFiltradas = $this->filtrarEvidenciasInstitucionales($institucionalesBase, $filtros);

        $cargosFiltrados = [];
        foreach ($todosCargos as $cargo) {
            if ($this->cargoCumpleFiltros($cargo, $filtros)) {
                $cargosFiltrados[] = $this->filtrarAfirmacionesDeEntidad($cargo, $filtros);
            }
        }

        $personasFiltradas = [];
        foreach ($todasPersonas as $persona) {
            if ($this->personaCumpleFiltros($persona, $filtros)) {
                $personasFiltradas[] = $this->filtrarAfirmacionesDeEntidad($persona, $filtros);
            }
        }

        // 6. Calcular contadores de resumen sobre los resultados visibles
        $cargosSinTitular = 0;
        $afirmacionesSugeridas = 0;
        $registrosSimulados = 0;

        foreach ($institucionalesFiltradas as $afInst) {
            if ($afInst['es_sugerido_preverix']) {
                $afirmacionesSugeridas++;
            }
            if (!empty($afInst['es_simulado_demo'])) {
                $registrosSimulados++;
            }
        }

        foreach ($cargosFiltrados as $c) {
            if (empty($c['titulares'])) {
                $cargosSinTitular++;
            }
            if (!empty($c['tiene_codigo_demo'])) {
                $registrosSimulados++;
            }
            foreach ($c['afirmaciones'] as $af) {
                if ($af['es_sugerido_preverix']) {
                    $afirmacionesSugeridas++;
                }
            }
        }

        $personasSinCargo = 0;
        foreach ($personasFiltradas as $p) {
            if ($p['cargo_id'] === null) {
                $personasSinCargo++;
            }
            if (!empty($p['es_simulado_demo'])) {
                $registrosSimulados++;
            }
            foreach ($p['afirmaciones'] as $af) {
                if ($af['es_sugerido_preverix']) {
                    $afirmacionesSugeridas++;
                }
            }
        }

        return [
            'expediente'                 => $expediente,
            'evidencias_institucionales' => $institucionalesFiltradas,
            'cargos'                     => $cargosFiltrados,
            'personas'                   => $personasFiltradas,
            'resumen'                    => [
                'cargos_mostrados'          => count($cargosFiltrados),
                'cargos_sin_titular'        => $cargosSinTitular,
                'personas_mostradas'        => count($personasFiltradas),
                'personas_sin_cargo'        => $personasSinCargo,
                'institucionales_mostradas' => count($institucionalesFiltradas),
                'afirmaciones_sugeridas'    => $afirmacionesSugeridas,
                'registros_simulados'       => $registrosSimulados,
            ],
        ];
    }

    /**
     * Resuelve el expediente solicitado o el primero activo.
     *
     * @return array<string, mixed>|null
     */
    private function resolverExpediente(?int $expedienteId): ?array
    {
        if ($expedienteId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT e.id, e.cliente_id, e.ruta, e.estado_hito, o.razon_social AS cliente, o.nombre_comercial
                 FROM expediente e
                 INNER JOIN organizacion o ON o.id = e.cliente_id
                 WHERE e.id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $expedienteId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT e.id, e.cliente_id, e.ruta, e.estado_hito, o.razon_social AS cliente, o.nombre_comercial
                 FROM expediente e
                 INNER JOIN organizacion o ON o.id = e.cliente_id
                 ORDER BY e.id ASC
                 LIMIT 1'
            );
            $stmt->execute();
        }

        $fila = $stmt->fetch();
        return is_array($fila) ? $fila : null;
    }

    /**
     * Consulta afirmaciones con INNER JOIN obligatorio a `fuente` (INV-1),
     * fechas con `fecha_dato` anulable (INV-4), estados/vigencias (INV-5),
     * versión e indicador histórico (INV-6) y detección de código `DEMO-` (INV-8).
     *
     * @return array<string, array<int, array<int, array<string, mixed>>>>
     */
    private function obtenerAfirmacionesIndexadas(int $expedienteId): array
    {
        $sql = <<<'SQL'
            SELECT
                a.id,
                a.sujeto_tipo,
                a.sujeto_id,
                a.atributo,
                a.valor,
                a.fuente_id,
                a.estado_evidencia,
                a.vigencia,
                a.fecha_dato,
                a.fecha_consulta,
                a.version,
                a.es_historico,
                f.url AS fuente_url,
                f.dominio_raiz AS fuente_dominio,
                f.seccion AS fuente_seccion,
                f.fecha_consulta AS fuente_fecha_consulta,
                f.fecha_dato AS fuente_fecha_dato
            FROM afirmacion a
            INNER JOIN fuente f ON f.id = a.fuente_id
            WHERE a.expediente_id = :exp_id
            ORDER BY a.es_historico ASC, a.version DESC, a.id DESC
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':exp_id' => $expedienteId]);
        $filas = $stmt->fetchAll();

        $indexadas = [];
        foreach ($filas as $f) {
            $tipo = (string)$f['sujeto_tipo'];
            $sujetoId = (int)$f['sujeto_id'];
            $estado = (string)$f['estado_evidencia'];
            $fuenteUrl = (string)$f['fuente_url'];
            $valor = (string)$f['valor'];

            $esDemo = str_starts_with($fuenteUrl, 'DEMO-')
                || str_starts_with($valor, 'DEMO-')
                || str_starts_with($valor, 'DEMO:');

            $indexadas[$tipo][$sujetoId][] = [
                'id'                    => (int)$f['id'],
                'atributo'              => (string)$f['atributo'],
                'valor'                 => $valor,
                'fuente_id'             => (int)$f['fuente_id'],
                'fuente_url'            => $fuenteUrl,
                'fuente_dominio'        => (string)$f['fuente_dominio'],
                'fuente_seccion'        => $f['fuente_seccion'] !== null ? (string)$f['fuente_seccion'] : null,
                'fecha_dato'            => $f['fecha_dato'] !== null ? (string)$f['fecha_dato'] : null,
                'fecha_consulta'        => (string)$f['fecha_consulta'],
                'fuente_fecha_dato'     => $f['fuente_fecha_dato'] !== null ? (string)$f['fuente_fecha_dato'] : null,
                'fuente_fecha_consulta' => (string)$f['fuente_fecha_consulta'],
                'estado_evidencia'      => $estado,
                'vigencia'              => (string)$f['vigencia'],
                'version'               => (int)$f['version'],
                'es_historico'          => (int)$f['es_historico'] === 1,
                'es_sugerido_preverix'  => $estado === 'Sugerido por PREVERIX',
                'es_hecho_verificable'  => in_array($estado, self::ESTADOS_HECHO, true),
                'es_simulado_demo'      => $esDemo,
            ];
        }

        return $indexadas;
    }

    /**
     * Recopila las afirmaciones sobre la organización, sus sedes y canales oficiales
     * para mostrar hechos verificados del cliente junto al directorio de cargos y personas.
     *
     * @param array<string, array<int, array<int, array<string, mixed>>>> $afirmacionesPorSujeto
     * @return array<int, array<string, mixed>>
     */
    private function obtenerEvidenciasInstitucionales(
        int $organizacionId,
        string $nombreCliente,
        array $afirmacionesPorSujeto
    ): array {
        $stmtSedes = $this->pdo->prepare('SELECT id, nombre FROM sede WHERE organizacion_id = :org_id');
        $stmtSedes->execute([':org_id' => $organizacionId]);
        $mapaSedes = [];
        foreach ($stmtSedes->fetchAll() as $s) {
            $mapaSedes[(int)$s['id']] = (string)$s['nombre'];
        }

        $lista = [];
        foreach ($afirmacionesPorSujeto['organizacion'][$organizacionId] ?? [] as $af) {
            $af['sujeto_etiqueta'] = 'Organización · ' . $nombreCliente;
            $lista[] = $af;
        }
        foreach ($afirmacionesPorSujeto['sede'] ?? [] as $sedeId => $afirms) {
            if (!isset($mapaSedes[(int)$sedeId])) {
                continue;
            }
            foreach ($afirms as $af) {
                $af['sujeto_etiqueta'] = 'Sede · ' . $mapaSedes[(int)$sedeId];
                $lista[] = $af;
            }
        }
        foreach ($afirmacionesPorSujeto['canal'] ?? [] as $canalId => $afirms) {
            foreach ($afirms as $af) {
                $af['sujeto_etiqueta'] = 'Canal oficial #' . (int)$canalId;
                $lista[] = $af;
            }
        }

        return $lista;
    }

    /**
     * @param array<int, array<string, mixed>> $institucionales
     * @param array<string, mixed> $filtros
     * @return array<int, array<string, mixed>>
     */
    private function filtrarEvidenciasInstitucionales(array $institucionales, array $filtros): array
    {
        if ($filtros['familia'] !== '' || $filtros['nivel'] !== '') {
            return [];
        }

        $estadoFiltro = (string)$filtros['estado_evidencia'];
        $vigenciaFiltro = (string)$filtros['vigencia'];
        $ocultarSimulados = (bool)$filtros['ocultar_simulados'];

        $salida = [];
        foreach ($institucionales as $af) {
            if ($ocultarSimulados && !empty($af['es_simulado_demo'])) {
                continue;
            }
            if ($estadoFiltro !== '' && $af['estado_evidencia'] !== $estadoFiltro) {
                continue;
            }
            if ($vigenciaFiltro !== '' && $af['vigencia'] !== $vigenciaFiltro) {
                continue;
            }
            $salida[] = $af;
        }

        return $salida;
    }

    /**
     * Consulta todos los cargos de las sedes del cliente, preservando `titulo_literal`,
     * `idioma_original` y `traduccion_es` (INV-2) e incluyendo cargos sin titular
     * mediante LEFT JOIN con `vinculo` y `persona` (INV-3).
     *
     * @param array<string, array<int, array<int, array<string, mixed>>>> $afirmacionesPorSujeto
     * @return array<int, array<string, mixed>>
     */
    private function obtenerCargosBase(int $organizacionId, array $afirmacionesPorSujeto): array
    {
        $sql = <<<'SQL'
            SELECT
                c.id AS cargo_id,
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
                v.id AS vinculo_id,
                v.es_vigente AS vinculo_vigente,
                v.fecha_inicio AS vinculo_inicio,
                p.id AS persona_id,
                p.nombre AS persona_nombre,
                p.es_simulado AS persona_es_simulado
            FROM cargo c
            INNER JOIN sede s ON s.id = c.sede_id
            LEFT JOIN vinculo v ON v.cargo_id = c.id AND v.organizacion_id = s.organizacion_id
            LEFT JOIN persona p ON p.id = v.persona_id
            WHERE s.organizacion_id = :org_id
            ORDER BY
                s.id ASC,
                FIELD(c.familia_funcional, 'Compras', 'Contratos', 'Tecnico', 'Logistica'),
                FIELD(c.nivel, 'Gerencia', 'Jefatura', 'Operativo'),
                c.id ASC
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':org_id' => $organizacionId]);
        $filas = $stmt->fetchAll();

        $cargosMap = [];
        foreach ($filas as $f) {
            $cid = (int)$f['cargo_id'];
            if (!isset($cargosMap[$cid])) {
                $afirmCargo = $afirmacionesPorSujeto['cargo'][$cid] ?? [];
                $resumenEstado = $this->extraerEstadoPrincipal($afirmCargo);

                $cargosMap[$cid] = [
                    'id'                       => $cid,
                    'titulo_literal'           => (string)$f['titulo_literal'],
                    'idioma_original'          => (string)$f['idioma_original'],
                    'traduccion_es'            => $f['traduccion_es'] !== null ? (string)$f['traduccion_es'] : null,
                    'familia_funcional'        => (string)$f['familia_funcional'],
                    'nivel'                    => (string)$f['nivel'],
                    'sede_id'                  => (int)$f['sede_id'],
                    'sede_nombre'              => (string)$f['sede_nombre'],
                    'sede_ciudad'              => (string)$f['sede_ciudad'],
                    'sede_pais'                => (string)$f['sede_pais'],
                    'sede_tipo'                => (string)$f['sede_tipo'],
                    'tiene_codigo_demo'        => str_starts_with((string)$f['titulo_literal'], 'DEMO-'),
                    'titulares'                => [],
                    'afirmaciones'             => $afirmCargo,
                    'estado_evidencia_resumen' => $resumenEstado['estado_evidencia'],
                    'vigencia_resumen'         => $resumenEstado['vigencia'],
                ];
            }

            if ($f['persona_id'] !== null) {
                $pid = (int)$f['persona_id'];
                $pNombre = (string)$f['persona_nombre'];
                $esDemoPersona = ((int)$f['persona_es_simulado'] === 1) || str_starts_with($pNombre, 'DEMO-');

                $cargosMap[$cid]['titulares'][] = [
                    'persona_id'       => $pid,
                    'nombre'           => $pNombre,
                    'es_simulado_demo' => $esDemoPersona,
                    'vinculo_vigente'  => (int)$f['vinculo_vigente'] === 1,
                    'fecha_inicio'     => $f['vinculo_inicio'] !== null ? (string)$f['vinculo_inicio'] : null,
                ];

                if ($esDemoPersona) {
                    $cargosMap[$cid]['tiene_codigo_demo'] = true;
                }

                // Si el cargo no tiene afirmación directa pero su titular vinculado sí,
                // reflejar el respaldo del titular como resumen auxiliar sin mezclar entidades.
                if ($cargosMap[$cid]['estado_evidencia_resumen'] === null && !empty($afirmacionesPorSujeto['persona'][$pid])) {
                    $aux = $this->extraerEstadoPrincipal($afirmacionesPorSujeto['persona'][$pid]);
                    $cargosMap[$cid]['estado_evidencia_resumen'] = $aux['estado_evidencia'];
                    $cargosMap[$cid]['vigencia_resumen'] = $aux['vigencia'];
                }
            }
        }

        return array_values($cargosMap);
    }

    /**
     * Consulta todas las personas vinculadas a la organización (y cualquier persona registrada),
     * preservando sin errores los vínculos con `cargo_id IS NULL` (personas sin cargo, INV-3)
     * y sin exponer ni requerir correo ni teléfono (INV-8).
     *
     * @param array<string, array<int, array<int, array<string, mixed>>>> $afirmacionesPorSujeto
     * @return array<int, array<string, mixed>>
     */
    private function obtenerPersonasBase(int $organizacionId, array $afirmacionesPorSujeto): array
    {
        $sql = <<<'SQL'
            SELECT
                p.id AS persona_id,
                p.nombre AS persona_nombre,
                p.es_simulado,
                v.id AS vinculo_id,
                v.cargo_id,
                v.fecha_inicio,
                v.fecha_fin,
                v.es_vigente,
                c.titulo_literal AS cargo_titulo_literal,
                c.idioma_original AS cargo_idioma,
                c.traduccion_es AS cargo_traduccion_es,
                c.familia_funcional AS cargo_familia,
                c.nivel AS cargo_nivel,
                s.nombre AS sede_nombre
            FROM persona p
            LEFT JOIN vinculo v ON v.persona_id = p.id AND v.organizacion_id = :org_id
            LEFT JOIN cargo c ON c.id = v.cargo_id
            LEFT JOIN sede s ON s.id = c.sede_id
            WHERE v.organizacion_id = :org_id_filtro OR v.id IS NULL
            ORDER BY (v.cargo_id IS NULL) ASC, p.id ASC
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':org_id'        => $organizacionId,
            ':org_id_filtro' => $organizacionId,
        ]);
        $filas = $stmt->fetchAll();

        $personas = [];
        foreach ($filas as $f) {
            $pid = (int)$f['persona_id'];
            $nombre = (string)$f['persona_nombre'];
            $esDemo = ((int)$f['es_simulado'] === 1) || str_starts_with($nombre, 'DEMO-');

            $afirmPersona = $afirmacionesPorSujeto['persona'][$pid] ?? [];
            if ($f['vinculo_id'] !== null && !empty($afirmacionesPorSujeto['vinculo'][(int)$f['vinculo_id']])) {
                $afirmPersona = array_merge($afirmPersona, $afirmacionesPorSujeto['vinculo'][(int)$f['vinculo_id']]);
            }

            $resumenEstado = $this->extraerEstadoPrincipal($afirmPersona);

            $personas[] = [
                'id'                       => $pid,
                'nombre'                   => $nombre,
                'es_simulado_demo'         => $esDemo,
                'vinculo_id'               => $f['vinculo_id'] !== null ? (int)$f['vinculo_id'] : null,
                'cargo_id'                 => $f['cargo_id'] !== null ? (int)$f['cargo_id'] : null,
                'cargo_titulo_literal'     => $f['cargo_titulo_literal'] !== null ? (string)$f['cargo_titulo_literal'] : null,
                'cargo_idioma'             => $f['cargo_idioma'] !== null ? (string)$f['cargo_idioma'] : null,
                'cargo_traduccion_es'      => $f['cargo_traduccion_es'] !== null ? (string)$f['cargo_traduccion_es'] : null,
                'familia_funcional'        => $f['cargo_familia'] !== null ? (string)$f['cargo_familia'] : null,
                'nivel'                    => $f['cargo_nivel'] !== null ? (string)$f['cargo_nivel'] : null,
                'sede_nombre'              => $f['sede_nombre'] !== null ? (string)$f['sede_nombre'] : null,
                'fecha_inicio'             => $f['fecha_inicio'] !== null ? (string)$f['fecha_inicio'] : null,
                'es_vigente'               => $f['es_vigente'] !== null ? ((int)$f['es_vigente'] === 1) : false,
                'afirmaciones'             => $afirmPersona,
                'estado_evidencia_resumen' => $resumenEstado['estado_evidencia'],
                'vigencia_resumen'         => $resumenEstado['vigencia'],
            ];
        }

        return $personas;
    }

    /**
     * Obtiene el estado de evidencia y vigencia representativos (priorizando versiones activas, INV-6).
     *
     * @param array<int, array<string, mixed>> $afirmaciones
     * @return array{estado_evidencia: string|null, vigencia: string|null}
     */
    private function extraerEstadoPrincipal(array $afirmaciones): array
    {
        if (empty($afirmaciones)) {
            return ['estado_evidencia' => null, 'vigencia' => null];
        }

        foreach ($afirmaciones as $af) {
            if (empty($af['es_historico'])) {
                return [
                    'estado_evidencia' => (string)$af['estado_evidencia'],
                    'vigencia'         => (string)$af['vigencia'],
                ];
            }
        }

        return [
            'estado_evidencia' => (string)$afirmaciones[0]['estado_evidencia'],
            'vigencia'         => (string)$afirmaciones[0]['vigencia'],
        ];
    }

    /**
     * Evalúa si un cargo cumple los filtros activos.
     *
     * @param array<string, mixed> $cargo
     * @param array<string, mixed> $filtros
     */
    private function cargoCumpleFiltros(array $cargo, array $filtros): bool
    {
        if ($filtros['familia'] === 'SIN_CARGO' || $filtros['nivel'] === 'SIN_CARGO') {
            return false;
        }

        if ($filtros['familia'] !== '' && $cargo['familia_funcional'] !== $filtros['familia']) {
            return false;
        }

        if ($filtros['nivel'] !== '' && $cargo['nivel'] !== $filtros['nivel']) {
            return false;
        }

        if (!empty($filtros['ocultar_simulados']) && str_starts_with((string)$cargo['titulo_literal'], 'DEMO-')) {
            return false;
        }

        if ($filtros['estado_evidencia'] !== '' || $filtros['vigencia'] !== '') {
            return $this->tieneAfirmacionQueCumple(
                $cargo['afirmaciones'],
                (string)$filtros['estado_evidencia'],
                (string)$filtros['vigencia'],
                (bool)$filtros['ocultar_simulados']
            );
        }

        return true;
    }

    /**
     * Evalúa si una persona cumple los filtros activos (incluyendo personas con cargo_id NULL).
     *
     * @param array<string, mixed> $persona
     * @param array<string, mixed> $filtros
     */
    private function personaCumpleFiltros(array $persona, array $filtros): bool
    {
        if (!empty($filtros['ocultar_simulados']) && !empty($persona['es_simulado_demo'])) {
            return false;
        }

        if ($filtros['familia'] === 'SIN_CARGO') {
            if ($persona['cargo_id'] !== null) {
                return false;
            }
        } elseif ($filtros['familia'] !== '') {
            if ($persona['familia_funcional'] !== $filtros['familia']) {
                return false;
            }
        }

        if ($filtros['nivel'] === 'SIN_CARGO') {
            if ($persona['cargo_id'] !== null) {
                return false;
            }
        } elseif ($filtros['nivel'] !== '') {
            if ($persona['nivel'] !== $filtros['nivel']) {
                return false;
            }
        }

        if ($filtros['estado_evidencia'] !== '' || $filtros['vigencia'] !== '') {
            return $this->tieneAfirmacionQueCumple(
                $persona['afirmaciones'],
                (string)$filtros['estado_evidencia'],
                (string)$filtros['vigencia'],
                (bool)$filtros['ocultar_simulados']
            );
        }

        return true;
    }

    /**
     * @param array<int, array<string, mixed>> $afirmaciones
     */
    private function tieneAfirmacionQueCumple(
        array $afirmaciones,
        string $estadoEvidencia,
        string $vigencia,
        bool $ocultarSimulados
    ): bool {
        foreach ($afirmaciones as $af) {
            if ($ocultarSimulados && !empty($af['es_simulado_demo'])) {
                continue;
            }
            if ($estadoEvidencia !== '' && $af['estado_evidencia'] !== $estadoEvidencia) {
                continue;
            }
            if ($vigencia !== '' && $af['vigencia'] !== $vigencia) {
                continue;
            }
            return true;
        }

        return false;
    }

    /**
     * Filtra las afirmaciones internas de un cargo o persona cuando hay filtro activo
     * de estado_evidencia, vigencia u ocultar_simulados, y oculta titulares DEMO- si se pide.
     *
     * @param array<string, mixed> $entidad
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    private function filtrarAfirmacionesDeEntidad(array $entidad, array $filtros): array
    {
        $estadoFiltro = (string)$filtros['estado_evidencia'];
        $vigenciaFiltro = (string)$filtros['vigencia'];
        $ocultarSimulados = (bool)$filtros['ocultar_simulados'];

        if (isset($entidad['titulares']) && $ocultarSimulados) {
            $entidad['titulares'] = array_values(array_filter(
                $entidad['titulares'],
                static fn(array $t): bool => empty($t['es_simulado_demo'])
            ));
        }

        $afirmFiltradas = [];
        foreach ($entidad['afirmaciones'] as $af) {
            if ($ocultarSimulados && !empty($af['es_simulado_demo'])) {
                continue;
            }
            if ($estadoFiltro !== '' && $af['estado_evidencia'] !== $estadoFiltro) {
                continue;
            }
            if ($vigenciaFiltro !== '' && $af['vigencia'] !== $vigenciaFiltro) {
                continue;
            }
            $afirmFiltradas[] = $af;
        }

        $entidad['afirmaciones'] = $afirmFiltradas;
        if (!empty($afirmFiltradas)) {
            $resumen = $this->extraerEstadoPrincipal($afirmFiltradas);
            $entidad['estado_evidencia_resumen'] = $resumen['estado_evidencia'];
            $entidad['vigencia_resumen'] = $resumen['vigencia'];
        } elseif ($ocultarSimulados) {
            $entidad['estado_evidencia_resumen'] = null;
            $entidad['vigencia_resumen'] = null;
            $entidad['tiene_codigo_demo'] = false;
        }

        return $entidad;
    }
}
