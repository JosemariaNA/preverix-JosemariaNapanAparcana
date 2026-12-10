<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Motor Auditor determinista en PHP puro (SIN llamadas a Gemini ni IA).
 *
 * Contrasta las 9 celdas de `celda_matriz` contra `cargo` y `afirmacion`
 * y clasifica cada celda en uno de los 5 estados oficiales (D0 Sección F / R8).
 */

const AUDITOR_ESTADO_NO_APLICA = 'No aplica';
const AUDITOR_ESTADO_SIN_EVIDENCIA = 'Sin evidencia';
const AUDITOR_ESTADO_SOLO_SUGERIDA = 'Solo sugerida';
const AUDITOR_ESTADO_EVIDENCIA_PARCIAL = 'Evidencia parcial';
const AUDITOR_ESTADO_CON_EVIDENCIA_CLIENTE = 'Con evidencia del cliente';

const AUDITOR_MENSAJE_SIN_VACIOS = 'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos';

/**
 * Devuelve las consultas previstas en D0 (Sección F) para las 3 celdas críticas.
 *
 * @return ?array{codigo: string, es: string, en: string}
 */
function auditor_consultas_d0(string $familia, string $nivel): ?array
{
    $clave = $familia . '|' . $nivel;
    $mapa = [
        'Compras|Jefatura' => [
            'codigo' => 'Crítica 1',
            'es'     => '"Minera Las Bambas" superintendente OR jefe compras abastecimiento',
            'en'     => '"Minera Las Bambas" procurement OR purchasing superintendent OR head',
        ],
        'Contratos|Jefatura' => [
            'codigo' => 'Crítica 2',
            'es'     => '"Minera Las Bambas" superintendente OR jefe contratos proveedores',
            'en'     => '"Minera Las Bambas" contracts superintendent OR head vendor',
        ],
        'Compras|Operativo' => [
            'codigo' => 'Crítica 3',
            'es'     => '"Minera Las Bambas" comprador OR especialista abastecimiento homologación',
            'en'     => '"Minera Las Bambas" buyer OR procurement specialist supplier registration',
        ],
    ];

    return $mapa[$clave] ?? null;
}

/**
 * Construye el motivo y la tarea correctiva para una celda con vacío.
 *
 * @return array{motivo: string, tarea_correctiva: string, consultas_d0: ?array{codigo: string, es: string, en: string}}
 */
function auditor_detalle_vacio(string $familia, string $nivel, string $estado, int $totalCargos, int $totalAfirmaciones): array
{
    $consultasD0 = auditor_consultas_d0($familia, $nivel);

    if ($estado === AUDITOR_ESTADO_SIN_EVIDENCIA) {
        $motivo = $totalCargos === 0
            ? 'No existen cargos ni afirmaciones vigentes registradas para esta celda.'
            : sprintf('Existen %d cargo(s) registrado(s), pero ninguna afirmación vigente con evidencia apunta a esta celda.', $totalCargos);
    } elseif ($estado === AUDITOR_ESTADO_SOLO_SUGERIDA) {
        $motivo = sprintf(
            'Todas las afirmaciones vigentes (%d) están en estado «Sugerido por PREVERIX» o «Pendiente o en conflicto»; no cuentan como respaldo verificable.',
            $totalAfirmaciones
        );
    } else {
        $motivo = sprintf(
            'Existen afirmaciones externas («Reportado por tercero» o «Declarado por el profesional», %d en total), pero ninguna «Confirmado por el cliente» ni «Corroborado por fuentes independientes» con vigencia «vigente con evidencia».',
            $totalAfirmaciones
        );
    }

    if ($consultasD0 !== null) {
        $tarea = sprintf(
            'Ejecutar búsqueda documental (%s) con fuentes oficiales o independientes. Consulta ES: %s | Consulta EN: %s',
            $consultasD0['codigo'],
            $consultasD0['es'],
            $consultasD0['en']
        );
    } else {
        $tarea = sprintf(
            'Recopilar al menos una fuente oficial del cliente o dos fuentes independientes (dominios raíz distintos) para %s · %s y registrarlas en P4/P5.',
            $familia,
            $nivel
        );
    }

    return [
        'motivo'           => $motivo,
        'tarea_correctiva' => $tarea,
        'consultas_d0'     => $consultasD0,
    ];
}

/**
 * Clasifica una celda aplicable según las afirmaciones vigentes de sus cargos.
 *
 * @param array<int, array<string, mixed>> $afirmacionesVigentes
 */
function auditor_clasificar_celda(bool $aplica, array $afirmacionesVigentes): string
{
    if (!$aplica) {
        return AUDITOR_ESTADO_NO_APLICA;
    }

    if (count($afirmacionesVigentes) === 0) {
        return AUDITOR_ESTADO_SIN_EVIDENCIA;
    }

    $tieneClienteOCorroborado = false;
    $tieneParcial = false;
    $todasSugeridasOConflicto = true;

    foreach ($afirmacionesVigentes as $af) {
        $estadoEv = (string)($af['estado_evidencia'] ?? '');
        $vigencia = (string)($af['vigencia'] ?? '');

        if (
            $vigencia === 'vigente con evidencia' &&
            in_array($estadoEv, ['Confirmado por el cliente', 'Corroborado por fuentes independientes'], true)
        ) {
            $tieneClienteOCorroborado = true;
        }

        if (in_array($estadoEv, ['Reportado por tercero', 'Declarado por el profesional'], true)) {
            $tieneParcial = true;
        }

        if (!in_array($estadoEv, ['Sugerido por PREVERIX', 'Pendiente o en conflicto'], true)) {
            $todasSugeridasOConflicto = false;
        }
    }

    if ($tieneClienteOCorroborado) {
        return AUDITOR_ESTADO_CON_EVIDENCIA_CLIENTE;
    }

    if ($tieneParcial) {
        return AUDITOR_ESTADO_EVIDENCIA_PARCIAL;
    }

    if ($todasSugeridasOConflicto) {
        return AUDITOR_ESTADO_SOLO_SUGERIDA;
    }

    return AUDITOR_ESTADO_EVIDENCIA_PARCIAL;
}

/**
 * Audita las 9 celdas de `celda_matriz` contra `cargo` y `afirmacion` en PHP puro.
 *
 * @return array{
 *     celdas: array<int, array<string, mixed>>,
 *     vacios: array<int, array<string, mixed>>,
 *     total_vacios: int,
 *     mensaje_cierre: string,
 *     resumen_estados: array<string, int>
 * }
 */
function auditar_matriz(PDO $pdo): array
{
    $stmtCeldas = $pdo->query(
        "SELECT id, expediente_id, familia, nivel, aplica, prioridad, estado_investigacion
         FROM celda_matriz
         ORDER BY
             FIELD(familia, 'Compras', 'Contratos', 'Tecnico', 'Logistica'),
             FIELD(nivel, 'Gerencia', 'Jefatura', 'Operativo')"
    );
    $filasCeldas = $stmtCeldas->fetchAll();

    $stmtCargos = $pdo->query(
        'SELECT c.id, c.sede_id, c.titulo_literal, c.idioma_original, c.traduccion_es, c.familia_funcional, c.nivel,
                s.nombre AS sede_nombre
         FROM cargo c
         INNER JOIN sede s ON s.id = c.sede_id
         ORDER BY c.id ASC'
    );
    $filasCargos = $stmtCargos->fetchAll();

    $stmtPersonas = $pdo->query(
        'SELECT v.cargo_id, p.id AS persona_id, p.nombre, p.es_simulado
         FROM vinculo v
         INNER JOIN persona p ON p.id = v.persona_id
         WHERE v.es_vigente = 1 AND v.cargo_id IS NOT NULL
         ORDER BY p.id ASC'
    );

    $stmtAfirmaciones = $pdo->query(
        "SELECT id, sujeto_id, atributo, valor, estado_evidencia, vigencia
         FROM afirmacion
         WHERE es_historico = 0
           AND sujeto_tipo = 'cargo'
           AND vigencia = 'vigente con evidencia'
         ORDER BY id ASC"
    );

    return auditar_matriz_desde_datos(
        $filasCeldas,
        $filasCargos,
        $stmtPersonas->fetchAll(),
        $stmtAfirmaciones->fetchAll()
    );
}

/**
 * Lógica pura de auditoría de las celdas de `celda_matriz` sin dependencia de PDO.
 *
 * @param array<int, array<string, mixed>> $filasCeldas
 * @param array<int, array<string, mixed>> $filasCargos
 * @param array<int, array<string, mixed>> $filasPersonas
 * @param array<int, array<string, mixed>> $filasAfirmaciones
 * @return array{
 *     celdas: array<int, array<string, mixed>>,
 *     vacios: array<int, array<string, mixed>>,
 *     total_vacios: int,
 *     mensaje_cierre: string,
 *     resumen_estados: array<string, int>
 * }
 */
function auditar_matriz_desde_datos(
    array $filasCeldas,
    array $filasCargos,
    array $filasPersonas,
    array $filasAfirmaciones
): array {
    $personasPorCargo = [];
    foreach ($filasPersonas as $rowP) {
        $cid = (int)$rowP['cargo_id'];
        $nombre = (string)$rowP['nombre'];
        $esSim = ((int)($rowP['es_simulado'] ?? 0) === 1) || str_starts_with($nombre, 'DEMO-');
        $personasPorCargo[$cid][] = [
            'id'          => (int)$rowP['persona_id'],
            'nombre'      => $nombre,
            'es_simulado' => $esSim,
        ];
    }

    $afirmacionesPorCargo = [];
    foreach ($filasAfirmaciones as $rowA) {
        $cid = (int)$rowA['sujeto_id'];
        $afirmacionesPorCargo[$cid][] = $rowA;
    }

    $cargosPorCelda = [];
    foreach ($filasCargos as $rowC) {
        $cid = (int)$rowC['id'];
        $clave = $rowC['familia_funcional'] . '|' . $rowC['nivel'];
        $afs = $afirmacionesPorCargo[$cid] ?? [];
        $personas = $personasPorCargo[$cid] ?? [];

        $esSimulado = false;
        foreach ($personas as $p) {
            if ($p['es_simulado']) {
                $esSimulado = true;
                break;
            }
        }
        if (!$esSimulado) {
            foreach ($afs as $af) {
                $val = (string)($af['valor'] ?? '');
                if (str_starts_with($val, 'DEMO-') || str_starts_with($val, 'DEMO:')) {
                    $esSimulado = true;
                    break;
                }
            }
        }

        $cargosPorCelda[$clave][] = [
            'id'                 => $cid,
            'titulo_literal'     => (string)$rowC['titulo_literal'],
            'idioma_original'    => (string)$rowC['idioma_original'],
            'traduccion_es'      => $rowC['traduccion_es'],
            'sede_nombre'        => (string)$rowC['sede_nombre'],
            'total_afirmaciones' => count($afs),
            'afirmaciones'       => $afs,
            'personas'           => $personas,
            'es_simulado'        => $esSimulado,
        ];
    }

    $resumenEstados = [
        AUDITOR_ESTADO_NO_APLICA             => 0,
        AUDITOR_ESTADO_SIN_EVIDENCIA         => 0,
        AUDITOR_ESTADO_SOLO_SUGERIDA         => 0,
        AUDITOR_ESTADO_EVIDENCIA_PARCIAL     => 0,
        AUDITOR_ESTADO_CON_EVIDENCIA_CLIENTE => 0,
    ];

    $celdas = [];
    $vacios = [];

    foreach ($filasCeldas as $fila) {
        $familia = (string)$fila['familia'];
        $nivel = (string)$fila['nivel'];
        $aplica = (int)$fila['aplica'] === 1;
        $prioridad = (string)$fila['prioridad'];
        $clave = $familia . '|' . $nivel;

        $cargosCelda = $cargosPorCelda[$clave] ?? [];
        $afirmacionesCelda = [];
        foreach ($cargosCelda as $c) {
            foreach ($c['afirmaciones'] as $af) {
                $afirmacionesCelda[] = $af;
            }
        }

        $estado = auditor_clasificar_celda($aplica, $afirmacionesCelda);
        $resumenEstados[$estado] = ($resumenEstados[$estado] ?? 0) + 1;

        $esVacio = in_array(
            $estado,
            [
                AUDITOR_ESTADO_SIN_EVIDENCIA,
                AUDITOR_ESTADO_SOLO_SUGERIDA,
                AUDITOR_ESTADO_EVIDENCIA_PARCIAL,
            ],
            true
        );

        $celdaData = [
            'id'                   => (int)$fila['id'],
            'expediente_id'        => (int)$fila['expediente_id'],
            'familia'              => $familia,
            'nivel'                => $nivel,
            'celda'                => $familia . ' · ' . $nivel,
            'aplica'               => $aplica,
            'prioridad'            => $prioridad,
            'estado_investigacion' => (string)$fila['estado_investigacion'],
            'estado'               => $estado,
            'es_vacio'             => $esVacio,
            'total_cargos'         => count($cargosCelda),
            'total_afirmaciones'   => count($afirmacionesCelda),
            'cargos'               => $cargosCelda,
        ];

        $celdas[] = $celdaData;

        if ($esVacio) {
            $detalle = auditor_detalle_vacio(
                $familia,
                $nivel,
                $estado,
                count($cargosCelda),
                count($afirmacionesCelda)
            );
            $vacios[] = [
                'celda'            => $celdaData['celda'],
                'familia'          => $familia,
                'nivel'            => $nivel,
                'prioridad'        => $prioridad,
                'estado'           => $estado,
                'motivo'           => $detalle['motivo'],
                'tarea_correctiva' => $detalle['tarea_correctiva'],
                'consultas_d0'     => $detalle['consultas_d0'],
            ];
        }
    }

    // Desempate fijo hacia R01 (D0 Sección D #6): Prioridad Alta > Media > Baja; Compras > Contratos > Tecnico > Logistica; Gerencia > Jefatura > Operativo
    $pesoPrioridad = ['Alta' => 1, 'Media' => 2, 'Baja' => 3];
    $pesoFamilia = ['Compras' => 1, 'Contratos' => 2, 'Tecnico' => 3, 'Logistica' => 4];
    $pesoNivel = ['Gerencia' => 1, 'Jefatura' => 2, 'Operativo' => 3];

    usort($vacios, static function (array $a, array $b) use ($pesoPrioridad, $pesoFamilia, $pesoNivel): int {
        $pa = $pesoPrioridad[$a['prioridad']] ?? 9;
        $pb = $pesoPrioridad[$b['prioridad']] ?? 9;
        if ($pa !== $pb) {
            return $pa <=> $pb;
        }
        $fa = $pesoFamilia[$a['familia']] ?? 9;
        $fb = $pesoFamilia[$b['familia']] ?? 9;
        if ($fa !== $fb) {
            return $fa <=> $fb;
        }
        $na = $pesoNivel[$a['nivel']] ?? 9;
        $nb = $pesoNivel[$b['nivel']] ?? 9;
        return $na <=> $nb;
    });

    $totalVacios = count($vacios);
    $mensajeCierre = $totalVacios === 0
        ? AUDITOR_MENSAJE_SIN_VACIOS
        : sprintf(
            'Vacíos declarados: %d celda(s) requieren evidencia confirmada por el cliente o corroborada por fuentes independientes. Ninguna fuente registrada prueba cobertura total.',
            $totalVacios
        );

    return [
        'celdas'          => $celdas,
        'vacios'          => $vacios,
        'total_vacios'    => $totalVacios,
        'mensaje_cierre'  => $mensajeCierre,
        'resumen_estados' => $resumenEstados,
    ];
}
