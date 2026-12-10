<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../app/auditor.php';

final class AuditorTest extends TestCase
{
    public function testCeldaSinAfirmacionesDevuelveSinEvidencia(): void
    {
        $estado = auditor_clasificar_celda(true, []);

        $this->assertSame(AUDITOR_ESTADO_SIN_EVIDENCIA, $estado);
        $this->assertSame('Sin evidencia', $estado);
    }

    public function testCeldaConSoloAfirmacionesSugeridasDevuelveSoloSugerida(): void
    {
        $afirmaciones = [
            [
                'estado_evidencia' => 'Sugerido por PREVERIX',
                'vigencia'         => 'vigente con evidencia',
            ],
            [
                'estado_evidencia' => 'Pendiente o en conflicto',
                'vigencia'         => 'vigencia pendiente',
            ],
        ];

        $estado = auditor_clasificar_celda(true, $afirmaciones);

        $this->assertSame(AUDITOR_ESTADO_SOLO_SUGERIDA, $estado);
        $this->assertSame('Solo sugerida', $estado);
    }

    public function testCeldaConAfirmacionConfirmadaPorElClienteVigenteDevuelveConEvidenciaDelCliente(): void
    {
        $afirmaciones = [
            [
                'estado_evidencia' => 'Confirmado por el cliente',
                'vigencia'         => 'vigente con evidencia',
            ],
        ];

        $estado = auditor_clasificar_celda(true, $afirmaciones);

        $this->assertSame(AUDITOR_ESTADO_CON_EVIDENCIA_CLIENTE, $estado);
        $this->assertSame('Con evidencia del cliente', $estado);
    }

    public function testTodasLasCeldasAplicablesCubiertasDevuelveFraseTextualObligatoria(): void
    {
        $filasCeldas = [
            [
                'id'                   => 1,
                'expediente_id'        => 1,
                'familia'              => 'Compras',
                'nivel'                => 'Gerencia',
                'aplica'               => 1,
                'prioridad'            => 'Alta',
                'estado_investigacion' => 'cerrada',
            ],
            [
                'id'                   => 2,
                'expediente_id'        => 1,
                'familia'              => 'Contratos',
                'nivel'                => 'Jefatura',
                'aplica'               => 1,
                'prioridad'            => 'Media',
                'estado_investigacion' => 'cerrada',
            ],
            [
                'id'                   => 3,
                'expediente_id'        => 1,
                'familia'              => 'Logistica',
                'nivel'                => 'Operativo',
                'aplica'               => 0,
                'prioridad'            => 'Baja',
                'estado_investigacion' => 'no_aplica',
            ],
        ];

        $filasCargos = [
            [
                'id'                => 10,
                'sede_id'           => 1,
                'titulo_literal'    => 'Gerente de Compras',
                'idioma_original'   => 'es',
                'traduccion_es'     => null,
                'familia_funcional' => 'Compras',
                'nivel'             => 'Gerencia',
                'sede_nombre'       => 'Las Bambas',
            ],
            [
                'id'                => 11,
                'sede_id'           => 1,
                'titulo_literal'    => 'Jefe de Contratos',
                'idioma_original'   => 'es',
                'traduccion_es'     => null,
                'familia_funcional' => 'Contratos',
                'nivel'             => 'Jefatura',
                'sede_nombre'       => 'Las Bambas',
            ],
        ];

        $filasPersonas = [];

        $filasAfirmaciones = [
            [
                'id'               => 100,
                'sujeto_id'        => 10,
                'atributo'         => 'titulo',
                'valor'            => 'Gerente de Compras',
                'estado_evidencia' => 'Confirmado por el cliente',
                'vigencia'         => 'vigente con evidencia',
            ],
            [
                'id'               => 101,
                'sujeto_id'        => 11,
                'atributo'         => 'titulo',
                'valor'            => 'Jefe de Contratos',
                'estado_evidencia' => 'Corroborado por fuentes independientes',
                'vigencia'         => 'vigente con evidencia',
            ],
        ];

        $resultado = auditar_matriz_desde_datos($filasCeldas, $filasCargos, $filasPersonas, $filasAfirmaciones);

        $this->assertSame(0, $resultado['total_vacios']);
        $this->assertSame([], $resultado['vacios']);
        $this->assertSame(
            'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos',
            $resultado['mensaje_cierre']
        );
    }
}
