<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Modelo PDO para P1 (Ficha de expediente).
 * Todas las consultas utilizan sentencias preparadas nativas (PDO prepare/execute).
 */
class ExpedienteModelo
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Lista todos los expedientes registrados con su cliente y país principal.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listar(): array
    {
        $sql = <<<'SQL'
            SELECT
                e.id,
                e.cliente_id,
                o.razon_social AS cliente,
                o.nombre_comercial,
                COALESCE(
                    (SELECT s.pais FROM sede s WHERE s.organizacion_id = o.id ORDER BY FIELD(s.tipo, 'corporativo', 'operaciones', 'planta', 'almacen', 'otro'), s.id ASC LIMIT 1),
                    ''
                ) AS pais,
                e.ruta,
                e.sector,
                e.profundidad,
                e.idiomas,
                e.estado_hito
            FROM expediente e
            INNER JOIN organizacion o ON o.id = e.cliente_id
            ORDER BY e.id ASC
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Obtiene un expediente completo por ID (o el primero activo si $id es null),
     * incluyendo datos de organización, sede principal (país) y resumen de evidencias.
     *
     * @return array<string, mixed>|null
     */
    public function obtener(?int $id = null): ?array
    {
        if ($id !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT e.*, o.razon_social AS cliente, o.nombre_comercial, o.alias_es, o.alias_en, o.dominio_oficial
                 FROM expediente e
                 INNER JOIN organizacion o ON o.id = e.cliente_id
                 WHERE e.id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT e.*, o.razon_social AS cliente, o.nombre_comercial, o.alias_es, o.alias_en, o.dominio_oficial
                 FROM expediente e
                 INNER JOIN organizacion o ON o.id = e.cliente_id
                 ORDER BY e.id ASC
                 LIMIT 1'
            );
            $stmt->execute();
        }

        $fila = $stmt->fetch();
        if (!is_array($fila)) {
            return null;
        }

        $expedienteId = (int)$fila['id'];
        $clienteId = (int)$fila['cliente_id'];

        // Sedes asociadas a la organización cliente (de donde proviene el campo `pais`)
        $stmtSedes = $this->pdo->prepare(
            "SELECT id, nombre, ciudad, pais, tipo
             FROM sede
             WHERE organizacion_id = :org_id
             ORDER BY FIELD(tipo, 'corporativo', 'operaciones', 'planta', 'almacen', 'otro'), id ASC"
        );
        $stmtSedes->execute([':org_id' => $clienteId]);
        $sedes = $stmtSedes->fetchAll();

        $sedePrincipal = $sedes[0] ?? null;
        $fila['pais'] = is_array($sedePrincipal) ? (string)$sedePrincipal['pais'] : '';
        $fila['ciudad_sede'] = is_array($sedePrincipal) ? (string)$sedePrincipal['ciudad'] : '';
        $fila['nombre_sede'] = is_array($sedePrincipal) ? (string)$sedePrincipal['nombre'] : '';
        $fila['sedes'] = $sedes;
        $fila['metricas'] = $this->obtenerMetricas($expedienteId, $clienteId);

        return $fila;
    }

    /**
     * Crea un nuevo expediente en transacción PDO:
     * 1) Crea o localiza `organizacion` (separada de cargo/persona: INV-3).
     * 2) Verifica unicidad de expediente por `cliente_id` (HTTP 409 EXPEDIENTE_YA_EXISTE).
     * 3) Registra/actualiza `sede` corporativa con el `pais` obligatorio.
     * 4) Inserta `expediente` y sus 9 celdas base en `celda_matriz` (Sección F del D0).
     *
     * @param array<string, mixed> $datos Datos ya validados por ExpedienteValidador
     * @return array<string, mixed>
     */
    public function crear(array $datos): array
    {
        $this->pdo->beginTransaction();

        try {
            // Buscar si la organización ya existe por razón social exacta
            $stmtOrgBuscar = $this->pdo->prepare(
                'SELECT id FROM organizacion WHERE razon_social = :razon_social LIMIT 1'
            );
            $stmtOrgBuscar->execute([':razon_social' => $datos['cliente']]);
            $orgExistente = $stmtOrgBuscar->fetch();

            if (is_array($orgExistente)) {
                $clienteId = (int)$orgExistente['id'];

                // Verificar unicidad de expediente por cliente (R-09.1)
                $stmtExpExiste = $this->pdo->prepare(
                    'SELECT id FROM expediente WHERE cliente_id = :cliente_id LIMIT 1'
                );
                $stmtExpExiste->execute([':cliente_id' => $clienteId]);
                if ($stmtExpExiste->fetch() !== false) {
                    $this->pdo->rollBack();
                    return [
                        'ok'     => false,
                        'codigo' => 'EXPEDIENTE_YA_EXISTE',
                        'http'   => 409,
                        'error'  => 'Ya existe un expediente registrado para este cliente. Edite el expediente existente.',
                    ];
                }

                $stmtOrgUpdate = $this->pdo->prepare(
                    'UPDATE organizacion
                     SET nombre_comercial = :nombre_comercial,
                         alias_es = :alias_es,
                         alias_en = :alias_en,
                         dominio_oficial = :dominio_oficial
                     WHERE id = :id'
                );
                $stmtOrgUpdate->execute([
                    ':nombre_comercial' => $datos['nombre_comercial'],
                    ':alias_es'         => $datos['alias_es'],
                    ':alias_en'         => $datos['alias_en'],
                    ':dominio_oficial'  => $datos['dominio_oficial'],
                    ':id'               => $clienteId,
                ]);
            } else {
                $stmtOrgInsert = $this->pdo->prepare(
                    'INSERT INTO organizacion (razon_social, nombre_comercial, alias_es, alias_en, dominio_oficial)
                     VALUES (:razon_social, :nombre_comercial, :alias_es, :alias_en, :dominio_oficial)'
                );
                $stmtOrgInsert->execute([
                    ':razon_social'     => $datos['cliente'],
                    ':nombre_comercial' => $datos['nombre_comercial'],
                    ':alias_es'         => $datos['alias_es'],
                    ':alias_en'         => $datos['alias_en'],
                    ':dominio_oficial'  => $datos['dominio_oficial'],
                ]);
                $clienteId = (int)$this->pdo->lastInsertId();
            }

            // Asegurar sede principal con el campo obligatorio `pais`
            $this->guardarPaisEnSedePrincipal(
                $clienteId,
                (string)$datos['pais'],
                (string)$datos['ciudad_sede'],
                (string)$datos['nombre_sede']
            );

            // Insertar expediente
            $stmtExpInsert = $this->pdo->prepare(
                'INSERT INTO expediente (cliente_id, oferta, ruta, objetivo, sector, profundidad, idiomas, estado_hito)
                 VALUES (:cliente_id, :oferta, :ruta, :objetivo, :sector, :profundidad, :idiomas, :estado_hito)'
            );
            $stmtExpInsert->execute([
                ':cliente_id'  => $clienteId,
                ':oferta'      => $datos['oferta'],
                ':ruta'        => $datos['ruta'],
                ':objetivo'    => $datos['objetivo'],
                ':sector'      => $datos['sector'],
                ':profundidad' => $datos['profundidad'],
                ':idiomas'     => $datos['idiomas'],
                ':estado_hito' => $datos['estado_hito'],
            ]);
            $nuevoExpedienteId = (int)$this->pdo->lastInsertId();

            // Inicializar las 9 celdas base de la matriz 3×3 (Sección F de D0.pdf)
            $this->inicializarCeldasMatrizD0($nuevoExpedienteId);

            $this->pdo->commit();

            return [
                'ok'         => true,
                'http'       => 201,
                'expediente' => $this->obtener($nuevoExpedienteId),
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Actualiza un expediente existente y los datos de su organización y sede (país)
     * en transacción PDO, sin tocar ni sobrescribir valores en `afirmacion` (INV-6).
     *
     * @param array<string, mixed> $datos Datos ya validados por ExpedienteValidador
     * @return array<string, mixed>
     */
    public function actualizar(int $id, array $datos): array
    {
        $stmtActual = $this->pdo->prepare('SELECT id, cliente_id FROM expediente WHERE id = :id LIMIT 1');
        $stmtActual->execute([':id' => $id]);
        $actual = $stmtActual->fetch();

        if (!is_array($actual)) {
            return [
                'ok'     => false,
                'codigo' => 'EXPEDIENTE_NO_ENCONTRADO',
                'http'   => 404,
                'error'  => 'El expediente solicitado no existe en la base de datos.',
            ];
        }

        $clienteId = (int)$actual['cliente_id'];

        $this->pdo->beginTransaction();

        try {
            $stmtOrg = $this->pdo->prepare(
                'UPDATE organizacion
                 SET razon_social = :razon_social,
                     nombre_comercial = :nombre_comercial,
                     alias_es = :alias_es,
                     alias_en = :alias_en,
                     dominio_oficial = :dominio_oficial
                 WHERE id = :id'
            );
            $stmtOrg->execute([
                ':razon_social'     => $datos['cliente'],
                ':nombre_comercial' => $datos['nombre_comercial'],
                ':alias_es'         => $datos['alias_es'],
                ':alias_en'         => $datos['alias_en'],
                ':dominio_oficial'  => $datos['dominio_oficial'],
                ':id'               => $clienteId,
            ]);

            $this->guardarPaisEnSedePrincipal(
                $clienteId,
                (string)$datos['pais'],
                (string)$datos['ciudad_sede'],
                (string)$datos['nombre_sede']
            );

            $stmtExp = $this->pdo->prepare(
                'UPDATE expediente
                 SET oferta = :oferta,
                     ruta = :ruta,
                     objetivo = :objetivo,
                     sector = :sector,
                     profundidad = :profundidad,
                     idiomas = :idiomas,
                     estado_hito = :estado_hito
                 WHERE id = :id'
            );
            $stmtExp->execute([
                ':oferta'      => $datos['oferta'],
                ':ruta'        => $datos['ruta'],
                ':objetivo'    => $datos['objetivo'],
                ':sector'      => $datos['sector'],
                ':profundidad' => $datos['profundidad'],
                ':idiomas'     => $datos['idiomas'],
                ':estado_hito' => $datos['estado_hito'],
                ':id'          => $id,
            ]);

            $this->pdo->commit();

            return [
                'ok'         => true,
                'http'       => 200,
                'expediente' => $this->obtener($id),
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Inserta o actualiza el país en la sede corporativa principal de la organización.
     */
    private function guardarPaisEnSedePrincipal(
        int $organizacionId,
        string $pais,
        string $ciudadSede,
        string $nombreSede
    ): void {
        $stmtBuscar = $this->pdo->prepare(
            "SELECT id FROM sede
             WHERE organizacion_id = :org_id
             ORDER BY FIELD(tipo, 'corporativo', 'operaciones', 'planta', 'almacen', 'otro'), id ASC
             LIMIT 1"
        );
        $stmtBuscar->execute([':org_id' => $organizacionId]);
        $sede = $stmtBuscar->fetch();

        if (is_array($sede)) {
            // Actualizar el país en todas las sedes de la organización cuando la sede es nacional
            // y los detalles de ciudad/nombre en la sede principal
            $stmtUpdPrincipal = $this->pdo->prepare(
                'UPDATE sede
                 SET pais = :pais,
                     ciudad = :ciudad,
                     nombre = :nombre
                 WHERE id = :id'
            );
            $stmtUpdPrincipal->execute([
                ':pais'   => $pais,
                ':ciudad' => $ciudadSede,
                ':nombre' => $nombreSede,
                ':id'     => (int)$sede['id'],
            ]);

            $stmtUpdPaisResto = $this->pdo->prepare(
                'UPDATE sede SET pais = :pais WHERE organizacion_id = :org_id'
            );
            $stmtUpdPaisResto->execute([
                ':pais'   => $pais,
                ':org_id' => $organizacionId,
            ]);
        } else {
            $stmtIns = $this->pdo->prepare(
                "INSERT INTO sede (organizacion_id, nombre, ciudad, pais, tipo)
                 VALUES (:org_id, :nombre, :ciudad, :pais, 'corporativo')"
            );
            $stmtIns->execute([
                ':org_id' => $organizacionId,
                ':nombre' => $nombreSede,
                ':ciudad' => $ciudadSede,
                ':pais'   => $pais,
            ]);
        }
    }

    /**
     * Crea las 9 celdas estándar de la matriz 3×3 (Sección F de D0.pdf) para un expediente nuevo.
     */
    private function inicializarCeldasMatrizD0(int $expedienteId): void
    {
        $celdas = [
            ['Compras',   'Gerencia',  1, 'Media', 'Sin_iniciar'],
            ['Compras',   'Jefatura',  1, 'Alta',  'Sin_iniciar'],
            ['Compras',   'Operativo', 1, 'Alta',  'Sin_iniciar'],
            ['Contratos', 'Gerencia',  1, 'Media', 'Sin_iniciar'],
            ['Contratos', 'Jefatura',  1, 'Alta',  'Sin_iniciar'],
            ['Contratos', 'Operativo', 1, 'Media', 'Sin_iniciar'],
            ['Tecnico',   'Gerencia',  1, 'Baja',  'Sin_iniciar'],
            ['Tecnico',   'Jefatura',  1, 'Media', 'Sin_iniciar'],
            ['Tecnico',   'Operativo', 0, 'Baja',  'Vacia_declarada'],
        ];

        $stmt = $this->pdo->prepare(
            'INSERT INTO celda_matriz (expediente_id, familia, nivel, aplica, prioridad, estado_investigacion)
             VALUES (:expediente_id, :familia, :nivel, :aplica, :prioridad, :estado_investigacion)'
        );

        foreach ($celdas as [$familia, $nivel, $aplica, $prioridad, $estadoInv]) {
            $stmt->execute([
                ':expediente_id'        => $expedienteId,
                ':familia'              => $familia,
                ':nivel'                => $nivel,
                ':aplica'               => $aplica,
                ':prioridad'            => $prioridad,
                ':estado_investigacion' => $estadoInv,
            ]);
        }
    }

    /**
     * Obtiene indicadores en tiempo real del expediente respetando:
     * - INV-1: INNER JOIN con `fuente` obligatoria (`a.fuente_id = f.id`).
     * - INV-2 / INV-3: Conteo independiente sobre `cargo` y `persona` / `vinculo`.
     * - INV-4: Manejo de `fecha_dato` anulable con `COALESCE(f.fecha_dato, f.fecha_consulta)`.
     * - INV-5: Filtrado por estados verificables y vigencias del catálogo cerrado.
     * - INV-6: Separación entre afirmaciones vigentes (`es_historico = 0`) e históricas (`es_historico = 1`).
     * - INV-8: Exclusión de registros simulados `DEMO-` de los indicadores principales.
     *
     * @return array<string, int>
     */
    private function obtenerMetricas(int $expedienteId, int $clienteId): array
    {
        // Afirmaciones activas verificables (excluye históricas INV-6, excluye Sugerido/conflicto INV-5 y fuentes DEMO- INV-8)
        $stmtAfirm = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_afirmaciones,
                SUM(CASE WHEN a.es_historico = 0 THEN 1 ELSE 0 END) AS afirmaciones_activas,
                SUM(CASE WHEN a.es_historico = 1 OR a.vigencia = 'histórico' THEN 1 ELSE 0 END) AS afirmaciones_historicas,
                SUM(CASE
                    WHEN a.es_historico = 0
                     AND a.vigencia = 'vigente con evidencia'
                     AND a.estado_evidencia IN (
                         'Confirmado por el cliente',
                         'Declarado por el profesional',
                         'Corroborado por fuentes independientes',
                         'Reportado por tercero',
                         'Validado por el usuario'
                     )
                     AND LEFT(f.url, 5) COLLATE utf8mb4_bin <> 'DEMO-'
                    THEN 1 ELSE 0
                END) AS evidencias_oficiales_vigentes,
                SUM(CASE WHEN a.es_historico = 0 AND a.vigencia = 'vigencia pendiente' THEN 1 ELSE 0 END) AS vigencias_pendientes
             FROM afirmacion a
             INNER JOIN fuente f ON f.id = a.fuente_id
             WHERE a.expediente_id = :exp_id"
        );
        $stmtAfirm->execute([':exp_id' => $expedienteId]);
        $resAfirm = $stmtAfirm->fetch() ?: [];

        // Cargos mapeados en sedes de la organización (INV-2, INV-3)
        $stmtCargos = $this->pdo->prepare(
            'SELECT
                COUNT(*) AS total_cargos,
                SUM(CASE WHEN c.idioma_original = \'en\' AND c.traduccion_es IS NOT NULL THEN 1 ELSE 0 END) AS cargos_bilingues
             FROM cargo c
             INNER JOIN sede s ON s.id = c.sede_id
             WHERE s.organizacion_id = :org_id'
        );
        $stmtCargos->execute([':org_id' => $clienteId]);
        $resCargos = $stmtCargos->fetch() ?: [];

        // Personas oficiales vs simuladas DEMO- vinculadas al cliente (INV-3, INV-8)
        $stmtPersonas = $this->pdo->prepare(
            "SELECT
                SUM(CASE WHEN p.es_simulado = 0 AND LEFT(p.nombre, 5) COLLATE utf8mb4_bin <> 'DEMO-' THEN 1 ELSE 0 END) AS personas_oficiales,
                SUM(CASE WHEN p.es_simulado = 1 AND LEFT(p.nombre, 5) COLLATE utf8mb4_bin = 'DEMO-' THEN 1 ELSE 0 END) AS personas_demo
             FROM vinculo v
             INNER JOIN persona p ON p.id = v.persona_id
             WHERE v.organizacion_id = :org_id"
        );
        $stmtPersonas->execute([':org_id' => $clienteId]);
        $resPersonas = $stmtPersonas->fetch() ?: [];

        // Fuentes con fecha_consulta obligatoria y fecha_dato opcional (INV-4)
        $stmtFuentes = $this->pdo->prepare(
            "SELECT
                SUM(CASE WHEN LEFT(f.url, 5) COLLATE utf8mb4_bin <> 'DEMO-' AND f.fecha_consulta IS NOT NULL THEN 1 ELSE 0 END) AS fuentes_oficiales,
                SUM(CASE WHEN LEFT(f.url, 5) COLLATE utf8mb4_bin = 'DEMO-' THEN 1 ELSE 0 END) AS fuentes_demo,
                SUM(CASE WHEN DATEDIFF(CURDATE(), COALESCE(f.fecha_dato, f.fecha_consulta)) <= 365 THEN 1 ELSE 0 END) AS fuentes_en_umbral
             FROM fuente f
             WHERE f.id IN (SELECT DISTINCT a.fuente_id FROM afirmacion a WHERE a.expediente_id = :exp_id)"
        );
        $stmtFuentes->execute([':exp_id' => $expedienteId]);
        $resFuentes = $stmtFuentes->fetch() ?: [];

        // Celdas de matriz y acciones R01
        $stmtMatriz = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS celdas_totales,
                SUM(CASE WHEN aplica = 1 AND prioridad = 'Alta' THEN 1 ELSE 0 END) AS celdas_criticas,
                SUM(CASE WHEN estado_investigacion = 'Cubierta' THEN 1 ELSE 0 END) AS celdas_cubiertas
             FROM celda_matriz
             WHERE expediente_id = :exp_id"
        );
        $stmtMatriz->execute([':exp_id' => $expedienteId]);
        $resMatriz = $stmtMatriz->fetch() ?: [];

        $stmtAcciones = $this->pdo->prepare(
            'SELECT COUNT(*) AS acciones_totales FROM accion WHERE expediente_id = :exp_id'
        );
        $stmtAcciones->execute([':exp_id' => $expedienteId]);
        $resAcciones = $stmtAcciones->fetch() ?: [];

        return [
            'total_afirmaciones'            => (int)($resAfirm['total_afirmaciones'] ?? 0),
            'afirmaciones_activas'          => (int)($resAfirm['afirmaciones_activas'] ?? 0),
            'afirmaciones_historicas'       => (int)($resAfirm['afirmaciones_historicas'] ?? 0),
            'evidencias_oficiales_vigentes' => (int)($resAfirm['evidencias_oficiales_vigentes'] ?? 0),
            'vigencias_pendientes'          => (int)($resAfirm['vigencias_pendientes'] ?? 0),
            'total_cargos'                  => (int)($resCargos['total_cargos'] ?? 0),
            'cargos_bilingues'              => (int)($resCargos['cargos_bilingues'] ?? 0),
            'personas_oficiales'            => (int)($resPersonas['personas_oficiales'] ?? 0),
            'personas_demo'                 => (int)($resPersonas['personas_demo'] ?? 0),
            'fuentes_oficiales'             => (int)($resFuentes['fuentes_oficiales'] ?? 0),
            'fuentes_demo'                  => (int)($resFuentes['fuentes_demo'] ?? 0),
            'fuentes_en_umbral'             => (int)($resFuentes['fuentes_en_umbral'] ?? 0),
            'celdas_totales'                => (int)($resMatriz['celdas_totales'] ?? 0),
            'celdas_criticas'               => (int)($resMatriz['celdas_criticas'] ?? 0),
            'celdas_cubiertas'              => (int)($resMatriz['celdas_cubiertas'] ?? 0),
            'acciones_totales'              => (int)($resAcciones['acciones_totales'] ?? 0),
        ];
    }
}
