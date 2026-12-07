<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Modelo PDO transaccional para P4 (Registrar o corregir afirmación).
 * Garantías principales:
 *   - INV-1: Verifica existencia física de `fuente_id` en `fuente` antes de insertar.
 *   - INV-5: Opera únicamente con los 7 estados de evidencia y las 3 vigencias oficiales.
 *   - INV-6: En corrección NUNCA ejecuta UPDATE sobre `valor`; marca la versión previa
 *            con `es_historico = 1` y `vigencia = 'histórico'` e inserta una nueva fila
 *            con `version = MAX(version) + 1` dentro de una única transacción PDO.
 */
class AfirmacionModelo
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Obtiene los catálogos necesarios para poblar los selectores de P4:
     * expedientes, fuentes disponibles, sujetos por tipo y afirmaciones vigentes corregibles.
     *
     * @return array<string, mixed>
     */
    public function obtenerContextoFormulario(?int $expedienteId = null): array
    {
        $stmtExp = $this->pdo->prepare(
            'SELECT e.id, e.cliente_id, o.razon_social AS cliente
             FROM expediente e
             INNER JOIN organizacion o ON o.id = e.cliente_id
             ORDER BY e.id ASC'
        );
        $stmtExp->execute();
        $expedientes = $stmtExp->fetchAll();

        $expActivo = $expedientes[0] ?? null;
        if ($expedienteId !== null) {
            foreach ($expedientes as $item) {
                if ((int)$item['id'] === $expedienteId) {
                    $expActivo = $item;
                    break;
                }
            }
        }

        $expId = is_array($expActivo) ? (int)$expActivo['id'] : 0;
        $orgId = is_array($expActivo) ? (int)$expActivo['cliente_id'] : 0;

        // Fuentes disponibles (INV-1, INV-4)
        $stmtFuentes = $this->pdo->prepare(
            'SELECT id, url, dominio_raiz, autor, seccion, fecha_consulta, fecha_dato
             FROM fuente
             ORDER BY id ASC'
        );
        $stmtFuentes->execute();
        $fuentes = [];
        foreach ($stmtFuentes->fetchAll() as $f) {
            $url = (string)$f['url'];
            $fuentes[] = [
                'id'               => (int)$f['id'],
                'url'              => $url,
                'dominio_raiz'     => (string)$f['dominio_raiz'],
                'autor'            => $f['autor'] !== null ? (string)$f['autor'] : null,
                'seccion'          => $f['seccion'] !== null ? (string)$f['seccion'] : null,
                'fecha_consulta'   => (string)$f['fecha_consulta'],
                'fecha_dato'       => $f['fecha_dato'] !== null ? (string)$f['fecha_dato'] : null,
                'es_fuente_demo'   => str_starts_with($url, 'DEMO-'),
            ];
        }

        // Sujetos seleccionables agrupados por sujeto_tipo
        $sujetos = $this->obtenerCatalogoSujetos($orgId);

        // Afirmaciones vigentes (es_historico = 0) disponibles para corregir (INV-6)
        $afirmacionesVigentes = $expId > 0 ? $this->listarAfirmacionesParaSelector($expId) : [];

        // Historial reciente de afirmaciones (incluyendo versiones vigentes e históricas)
        $recientes = $expId > 0 ? $this->listarRecientes($expId, 15) : [];

        return [
            'expediente_activo'     => $expActivo,
            'expedientes'           => $expedientes,
            'fuentes'               => $fuentes,
            'sujetos'               => $sujetos,
            'afirmaciones_vigentes' => $afirmacionesVigentes,
            'recientes'             => $recientes,
        ];
    }

    /**
     * Registra una nueva afirmación inicial (`version = 1`, `es_historico = 0`)
     * verificando obligatoriamente `fuente_id` en BD dentro de transacción PDO (INV-1).
     *
     * @param array<string, mixed> $datos Datos validados por AfirmacionValidador
     * @return array<string, mixed>
     */
    public function registrarNueva(array $datos): array
    {
        $this->pdo->beginTransaction();

        try {
            if (!$this->existeExpediente((int)$datos['expediente_id'])) {
                $this->pdo->rollBack();
                return [
                    'ok'     => false,
                    'http'   => 404,
                    'codigo' => 'EXPEDIENTE_NO_ENCONTRADO',
                    'error'  => 'El expediente indicado no existe en la base de datos.',
                ];
            }

            if (!$this->existeSujeto((string)$datos['sujeto_tipo'], (int)$datos['sujeto_id'])) {
                $this->pdo->rollBack();
                return [
                    'ok'     => false,
                    'http'   => 422,
                    'codigo' => 'SUJETO_NO_ENCONTRADO',
                    'error'  => 'La entidad sujeto seleccionada no existe en la tabla correspondiente.',
                ];
            }

            // Resolver fuente obligatoria (INV-1): crear fuente nueva o verificar fuente existente
            $fuenteId = $this->resolverFuenteIdEnTransaccion($datos);
            if ($fuenteId === null) {
                $this->pdo->rollBack();
                return [
                    'ok'      => false,
                    'http'    => 422,
                    'codigo'  => 'SIN_FUENTE',
                    'error'   => 'INV-1: La fuente indicada no existe en la tabla fuente. No se persistió la afirmación.',
                    'errores' => ['fuente_id' => 'INV-1: Seleccione una fuente existente válida en la base de datos.'],
                ];
            }

            // Verificar coherencia DEMO-: una afirmación sobre persona simulada debe apuntar a fuente DEMO-
            if (!$this->cumpleAislamientoFuentePersonaSimulada((string)$datos['sujeto_tipo'], (int)$datos['sujeto_id'], $fuenteId)) {
                $this->pdo->rollBack();
                return [
                    'ok'      => false,
                    'http'    => 422,
                    'codigo'  => 'FUENTE_SIMULADA_REQUERIDA',
                    'error'   => 'INV-8: Las afirmaciones sobre personas simuladas DEMO- deben respaldarse únicamente con fuentes simuladas DEMO-.',
                    'errores' => ['fuente_id' => 'Seleccione una fuente simulada (DEMO-FNT-*) para personas DEMO-.'],
                ];
            }

            // Comprobar si ya existe ese atributo para el mismo sujeto y expediente (evita sobrescritura y guía a INV-6)
            $stmtExiste = $this->pdo->prepare(
                'SELECT id, version
                 FROM afirmacion
                 WHERE expediente_id = :exp_id
                   AND sujeto_tipo = :sujeto_tipo
                   AND sujeto_id = :sujeto_id
                   AND atributo = :atributo
                 ORDER BY version DESC
                 LIMIT 1'
            );
            $stmtExiste->execute([
                ':exp_id'      => $datos['expediente_id'],
                ':sujeto_tipo' => $datos['sujeto_tipo'],
                ':sujeto_id'   => $datos['sujeto_id'],
                ':atributo'    => $datos['atributo'],
            ]);
            $previa = $stmtExiste->fetch();

            if (is_array($previa)) {
                $this->pdo->rollBack();
                return [
                    'ok'      => false,
                    'http'    => 409,
                    'codigo'  => 'ATRIBUTO_YA_REGISTRADO',
                    'error'   => sprintf(
                        'INV-6: El atributo «%s» ya existe para esta entidad (versión actual v%d). Use la pestaña «Corregir afirmación existente» para crear la versión v%d sin sobrescribir.',
                        (string)$datos['atributo'],
                        (int)$previa['version'],
                        (int)$previa['version'] + 1
                    ),
                    'errores' => ['atributo' => 'Este atributo ya existe; corríjalo creando una nueva versión (INV-6).'],
                ];
            }

            // Insertar versión inicial v1 activa (es_historico = 0)
            $stmtIns = $this->pdo->prepare(
                'INSERT INTO afirmacion (
                    expediente_id, sujeto_tipo, sujeto_id, atributo, valor,
                    fuente_id, estado_evidencia, vigencia, fecha_dato, fecha_consulta,
                    version, es_historico
                 ) VALUES (
                    :expediente_id, :sujeto_tipo, :sujeto_id, :atributo, :valor,
                    :fuente_id, :estado_evidencia, :vigencia, :fecha_dato, :fecha_consulta,
                    1, 0
                 )'
            );
            $stmtIns->execute([
                ':expediente_id'    => $datos['expediente_id'],
                ':sujeto_tipo'      => $datos['sujeto_tipo'],
                ':sujeto_id'        => $datos['sujeto_id'],
                ':atributo'         => $datos['atributo'],
                ':valor'            => $datos['valor'],
                ':fuente_id'        => $fuenteId,
                ':estado_evidencia' => $datos['estado_evidencia'],
                ':vigencia'         => $datos['vigencia'],
                ':fecha_dato'       => $datos['fecha_dato'],
                ':fecha_consulta'   => $datos['fecha_consulta'],
            ]);

            $nuevoId = (int)$this->pdo->lastInsertId();
            $this->pdo->commit();

            return [
                'ok'         => true,
                'http'       => 201,
                'mensaje'    => 'Afirmación registrada correctamente en versión v1 con fuente verificada.',
                'afirmacion' => $this->obtenerPorId($nuevoId),
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Corrige una afirmación existente cumpliendo estrictamente INV-1, INV-5 e INV-6:
     * 1) Abre una transacción PDO.
     * 2) Bloquea la fila origen y calcula `MAX(version) + 1` con `FOR UPDATE`.
     * 3) Verifica la existencia de la fuente de respaldo (`fuente_id` NOT NULL: INV-1).
     * 4) NUNCA ejecuta UPDATE sobre `valor`: únicamente marca las versiones activas
     *    previas con `es_historico = 1` y `vigencia = 'histórico'`.
     * 5) Inserta una fila nueva con `version = $nuevaVersion` y `es_historico = 0`.
     *
     * @param array<string, mixed> $datos Datos validados por AfirmacionValidador
     * @return array<string, mixed>
     */
    public function corregirConNuevaVersion(array $datos): array
    {
        $this->pdo->beginTransaction();

        try {
            // Localizar la afirmación base que se desea corregir
            $stmtOrigen = $this->pdo->prepare(
                'SELECT id, expediente_id, sujeto_tipo, sujeto_id, atributo, valor, version, es_historico
                 FROM afirmacion
                 WHERE id = :id
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmtOrigen->execute([':id' => $datos['afirmacion_origen_id']]);
            $origen = $stmtOrigen->fetch();

            if (!is_array($origen)) {
                $this->pdo->rollBack();
                return [
                    'ok'      => false,
                    'http'    => 404,
                    'codigo'  => 'AFIRMACION_NO_ENCONTRADA',
                    'error'   => 'La afirmación seleccionada para corrección no existe.',
                    'errores' => ['afirmacion_origen_id' => 'Afirmación origen inexistente.'],
                ];
            }

            $expedienteId = (int)$origen['expediente_id'];
            $sujetoTipo = (string)$origen['sujeto_tipo'];
            $sujetoId = (int)$origen['sujeto_id'];
            $atributo = (string)$origen['atributo'];

            // Resolver y verificar fuente obligatoria (INV-1)
            $fuenteId = $this->resolverFuenteIdEnTransaccion($datos);
            if ($fuenteId === null) {
                $this->pdo->rollBack();
                return [
                    'ok'      => false,
                    'http'    => 422,
                    'codigo'  => 'SIN_FUENTE',
                    'error'   => 'INV-1: La nueva versión exige obligatoriamente una fuente existente válida.',
                    'errores' => ['fuente_id' => 'INV-1: Fuente inexistente o faltante.'],
                ];
            }

            if (!$this->cumpleAislamientoFuentePersonaSimulada($sujetoTipo, $sujetoId, $fuenteId)) {
                $this->pdo->rollBack();
                return [
                    'ok'      => false,
                    'http'    => 422,
                    'codigo'  => 'FUENTE_SIMULADA_REQUERIDA',
                    'error'   => 'INV-8: Las afirmaciones sobre personas simuladas DEMO- deben apuntar solo a fuentes simuladas DEMO-.',
                    'errores' => ['fuente_id' => 'Seleccione una fuente simulada (DEMO-FNT-*) para personas DEMO-.'],
                ];
            }

            // Bloquear toda la serie de versiones de este sujeto+atributo y obtener MAX(version)
            $stmtMax = $this->pdo->prepare(
                'SELECT MAX(version) AS max_version
                 FROM afirmacion
                 WHERE expediente_id = :exp_id
                   AND sujeto_tipo = :sujeto_tipo
                   AND sujeto_id = :sujeto_id
                   AND atributo = :atributo
                 FOR UPDATE'
            );
            $stmtMax->execute([
                ':exp_id'      => $expedienteId,
                ':sujeto_tipo' => $sujetoTipo,
                ':sujeto_id'   => $sujetoId,
                ':atributo'    => $atributo,
            ]);
            $filaMax = $stmtMax->fetch();
            $versionAnteriorMax = is_array($filaMax) ? (int)$filaMax['max_version'] : (int)$origen['version'];
            $nuevaVersion = $versionAnteriorMax + 1;

            // INV-6 PASO 1: Marcar las versiones anteriores como históricas SIN tocar su `valor`, `fuente_id` ni `version`
            $stmtMarcarHistorico = $this->pdo->prepare(
                "UPDATE afirmacion
                 SET es_historico = 1,
                     vigencia = 'histórico'
                 WHERE expediente_id = :exp_id
                   AND sujeto_tipo = :sujeto_tipo
                   AND sujeto_id = :sujeto_id
                   AND atributo = :atributo
                   AND es_historico = 0"
            );
            $stmtMarcarHistorico->execute([
                ':exp_id'      => $expedienteId,
                ':sujeto_tipo' => $sujetoTipo,
                ':sujeto_id'   => $sujetoId,
                ':atributo'    => $atributo,
            ]);

            // INV-6 PASO 2: Insertar una fila NUEVA con `version = version + 1` y `es_historico = 0`
            $stmtInsertarNuevaVersion = $this->pdo->prepare(
                'INSERT INTO afirmacion (
                    expediente_id, sujeto_tipo, sujeto_id, atributo, valor,
                    fuente_id, estado_evidencia, vigencia, fecha_dato, fecha_consulta,
                    version, es_historico
                 ) VALUES (
                    :expediente_id, :sujeto_tipo, :sujeto_id, :atributo, :valor,
                    :fuente_id, :estado_evidencia, :vigencia, :fecha_dato, :fecha_consulta,
                    :version, 0
                 )'
            );
            $stmtInsertarNuevaVersion->execute([
                ':expediente_id'    => $expedienteId,
                ':sujeto_tipo'      => $sujetoTipo,
                ':sujeto_id'        => $sujetoId,
                ':atributo'         => $atributo,
                ':valor'            => $datos['valor'],
                ':fuente_id'        => $fuenteId,
                ':estado_evidencia' => $datos['estado_evidencia'],
                ':vigencia'         => $datos['vigencia'],
                ':fecha_dato'       => $datos['fecha_dato'],
                ':fecha_consulta'   => $datos['fecha_consulta'],
                ':version'          => $nuevaVersion,
            ]);

            $nuevoId = (int)$this->pdo->lastInsertId();
            $this->pdo->commit();

            return [
                'ok'               => true,
                'http'             => 201,
                'mensaje'          => sprintf(
                    'Corrección aplicada según INV-6: versión previa marcada como histórica y nueva versión v%d creada.',
                    $nuevaVersion
                ),
                'version_anterior' => $versionAnteriorMax,
                'version_nueva'    => $nuevaVersion,
                'afirmacion'       => $this->obtenerPorId($nuevoId),
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Obtiene una afirmación por ID junto a su fuente obligatoria (INV-1).
     *
     * @return array<string, mixed>|null
     */
    public function obtenerPorId(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                a.*,
                f.url AS fuente_url,
                f.dominio_raiz AS fuente_dominio
             FROM afirmacion a
             INNER JOIN fuente f ON f.id = a.fuente_id
             WHERE a.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $fila = $stmt->fetch();
        return is_array($fila) ? $fila : null;
    }

    /**
     * Resuelve el `fuente_id` dentro de la transacción activa:
     * - Si `modo_fuente = 'nueva'`, inserta primero en `fuente` y devuelve su PK.
     * - Si `modo_fuente = 'existente'`, comprueba en `fuente` que el ID exista realmente.
     *
     * @param array<string, mixed> $datos
     */
    private function resolverFuenteIdEnTransaccion(array $datos): ?int
    {
        if ($datos['modo_fuente'] === 'nueva' && is_array($datos['nueva_fuente'])) {
            $nf = $datos['nueva_fuente'];
            $stmtInsFuente = $this->pdo->prepare(
                'INSERT INTO fuente (url, dominio_raiz, autor, seccion, fecha_consulta, fecha_dato)
                 VALUES (:url, :dominio_raiz, :autor, :seccion, :fecha_consulta, :fecha_dato)'
            );
            $stmtInsFuente->execute([
                ':url'            => $nf['url'],
                ':dominio_raiz'   => $nf['dominio_raiz'],
                ':autor'          => $nf['autor'],
                ':seccion'        => $nf['seccion'],
                ':fecha_consulta' => $nf['fecha_consulta'],
                ':fecha_dato'     => $nf['fecha_dato'],
            ]);
            return (int)$this->pdo->lastInsertId();
        }

        $fuenteId = (int)($datos['fuente_id'] ?? 0);
        if ($fuenteId <= 0) {
            return null;
        }

        $stmtCheck = $this->pdo->prepare('SELECT id FROM fuente WHERE id = :id LIMIT 1');
        $stmtCheck->execute([':id' => $fuenteId]);
        return $stmtCheck->fetch() !== false ? $fuenteId : null;
    }

    private function existeExpediente(int $expedienteId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM expediente WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $expedienteId]);
        return $stmt->fetch() !== false;
    }

    private function existeSujeto(string $sujetoTipo, int $sujetoId): bool
    {
        if ($sujetoTipo === 'canal') {
            return $sujetoId > 0;
        }

        $mapaTablas = [
            'organizacion' => 'organizacion',
            'sede'         => 'sede',
            'cargo'        => 'cargo',
            'persona'      => 'persona',
            'vinculo'      => 'vinculo',
        ];

        if (!isset($mapaTablas[$sujetoTipo])) {
            return false;
        }

        $tabla = $mapaTablas[$sujetoTipo];
        $stmt = $this->pdo->prepare("SELECT id FROM {$tabla} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $sujetoId]);
        return $stmt->fetch() !== false;
    }

    /**
     * Garantiza que las afirmaciones sobre personas simuladas DEMO- apunten solo a fuentes DEMO-.
     */
    private function cumpleAislamientoFuentePersonaSimulada(string $sujetoTipo, int $sujetoId, int $fuenteId): bool
    {
        if ($sujetoTipo !== 'persona') {
            return true;
        }

        $stmtPer = $this->pdo->prepare('SELECT nombre, es_simulado FROM persona WHERE id = :id LIMIT 1');
        $stmtPer->execute([':id' => $sujetoId]);
        $per = $stmtPer->fetch();
        if (!is_array($per)) {
            return false;
        }

        $esPersonaDemo = ((int)$per['es_simulado'] === 1) || str_starts_with((string)$per['nombre'], 'DEMO-');
        if (!$esPersonaDemo) {
            return true;
        }

        $stmtFnt = $this->pdo->prepare('SELECT url FROM fuente WHERE id = :id LIMIT 1');
        $stmtFnt->execute([':id' => $fuenteId]);
        $fnt = $stmtFnt->fetch();
        if (!is_array($fnt)) {
            return false;
        }

        return str_starts_with((string)$fnt['url'], 'DEMO-');
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function obtenerCatalogoSujetos(int $organizacionId): array
    {
        $stmtOrg = $this->pdo->prepare('SELECT id, razon_social AS etiqueta FROM organizacion ORDER BY id ASC');
        $stmtOrg->execute();

        $stmtSede = $this->pdo->prepare(
            'SELECT id, CONCAT(nombre, \' (\', ciudad, \')\') AS etiqueta
             FROM sede
             WHERE :org_nulo = 0 OR organizacion_id = :org_id
             ORDER BY id ASC'
        );
        $stmtSede->execute([':org_nulo' => $organizacionId, ':org_id' => $organizacionId]);

        $stmtCargo = $this->pdo->prepare(
            'SELECT c.id, CONCAT(c.titulo_literal, \' [\', c.familia_funcional, \' · \', c.nivel, \']\') AS etiqueta
             FROM cargo c
             INNER JOIN sede s ON s.id = c.sede_id
             WHERE :org_nulo = 0 OR s.organizacion_id = :org_id
             ORDER BY c.id ASC'
        );
        $stmtCargo->execute([':org_nulo' => $organizacionId, ':org_id' => $organizacionId]);

        $stmtPersona = $this->pdo->prepare('SELECT id, nombre AS etiqueta, es_simulado FROM persona ORDER BY id ASC');
        $stmtPersona->execute();

        $stmtVinculo = $this->pdo->prepare(
            'SELECT v.id, CONCAT(\'Vínculo #\', v.id, \' · \', p.nombre, \' -> \', COALESCE(c.titulo_literal, \'Sin cargo\')) AS etiqueta
             FROM vinculo v
             INNER JOIN persona p ON p.id = v.persona_id
             LEFT JOIN cargo c ON c.id = v.cargo_id
             WHERE :org_nulo = 0 OR v.organizacion_id = :org_id
             ORDER BY v.id ASC'
        );
        $stmtVinculo->execute([':org_nulo' => $organizacionId, ':org_id' => $organizacionId]);

        return [
            'organizacion' => $stmtOrg->fetchAll(),
            'sede'         => $stmtSede->fetchAll(),
            'cargo'        => $stmtCargo->fetchAll(),
            'persona'      => $stmtPersona->fetchAll(),
            'vinculo'      => $stmtVinculo->fetchAll(),
            'canal'        => [
                ['id' => 1, 'etiqueta' => 'Canal oficial #1 · Portal de Proveedores'],
            ],
        ];
    }

    /**
     * Lista afirmaciones activas (`es_historico = 0`) para seleccionar cuál corregir en P4.
     *
     * @return array<int, array<string, mixed>>
     */
    private function listarAfirmacionesParaSelector(int $expedienteId): array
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
                f.url AS fuente_url
            FROM afirmacion a
            INNER JOIN fuente f ON f.id = a.fuente_id
            WHERE a.expediente_id = :exp_id
              AND a.es_historico = 0
            ORDER BY a.sujeto_tipo ASC, a.sujeto_id ASC, a.atributo ASC
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':exp_id' => $expedienteId]);
        return $stmt->fetchAll();
    }

    /**
     * Lista las últimas afirmaciones (vigentes e históricas) para visualizar el versionado en P4.
     *
     * @return array<int, array<string, mixed>>
     */
    private function listarRecientes(int $expedienteId, int $limite): array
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
                f.url AS fuente_url
            FROM afirmacion a
            INNER JOIN fuente f ON f.id = a.fuente_id
            WHERE a.expediente_id = :exp_id
            ORDER BY a.id DESC
            LIMIT :limite
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':exp_id', $expedienteId, PDO::PARAM_INT);
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
