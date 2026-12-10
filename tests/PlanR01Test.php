<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../app/validador_plan.php';

final class PlanR01Test extends TestCase
{
    private function crearPasoValido(int $numero, array $sobreescrituras = []): array
    {
        return array_merge([
            'paso'                 => $numero,
            'accion'               => "Contactar al área responsable en paso {$numero}.",
            'cargo_o_canal'        => 'Superintendente de Compras',
            'pertinencia'          => 'alta',
            'confianza'            => 'Confirmado por el cliente',
            'afirmaciones_citadas' => ["afirmacion:{$numero}"],
            'es_verificacion'      => false,
            'simulado'             => false,
        ], $sobreescrituras);
    }

    private function crearPlanValidoBase(array $pasosPersonalizados = []): array
    {
        $pasos = $pasosPersonalizados !== [] ? $pasosPersonalizados : [
            $this->crearPasoValido(1),
            $this->crearPasoValido(2),
            $this->crearPasoValido(3),
            $this->crearPasoValido(4),
            $this->crearPasoValido(5),
        ];

        return [
            'plan_r01'                  => $pasos,
            'vacios_que_limitan_el_plan' => ['Logística · Operativo sin fuente oficial del cliente.'],
            'advertencia'               => 'Los cargos DEMO- o sugeridos requieren validación en fuente real.',
        ];
    }

    public function testPlanValidoConCincoAOchoPasosCitasYPertinenciaConfianzaSeparadasEsAceptado(): void
    {
        $plan = $this->crearPlanValidoBase([
            $this->crearPasoValido(1, ['pertinencia' => 'alta', 'confianza' => 'Confirmado por el cliente']),
            $this->crearPasoValido(2, ['pertinencia' => 'media', 'confianza' => 'Declarado por el profesional']),
            $this->crearPasoValido(3, ['pertinencia' => 'baja', 'confianza' => 'Reportado por tercero']),
            $this->crearPasoValido(4, ['pertinencia' => 'alta', 'confianza' => 'Sugerido por PREVERIX', 'es_verificacion' => true]),
            $this->crearPasoValido(5, ['pertinencia' => 'media', 'confianza' => 'Corroborado por fuentes independientes']),
        ]);

        $resultado = validar_plan_r01($plan);

        $this->assertTrue($resultado['valido']);
        $this->assertSame('', $resultado['motivo']);
        $this->assertIsArray($resultado['datos']);
    }

    public function testPlanConPasoSinAfirmacionesCitadasEsRechazado(): void
    {
        $plan = $this->crearPlanValidoBase([
            $this->crearPasoValido(1),
            $this->crearPasoValido(2),
            $this->crearPasoValido(3, ['afirmaciones_citadas' => []]),
            $this->crearPasoValido(4),
            $this->crearPasoValido(5),
        ]);

        $resultado = validar_plan_r01($plan);

        $this->assertFalse($resultado['valido']);
        $this->assertStringContainsString('afirmaciones_citadas', $resultado['motivo']);
    }

    public function testPlanQueMezclaPertinenciaYConfianzaOUsoValorInvalidoEsRechazado(): void
    {
        $planMezclado = $this->crearPlanValidoBase([
            $this->crearPasoValido(1),
            $this->crearPasoValido(2, ['confianza' => 'alta']),
            $this->crearPasoValido(3),
            $this->crearPasoValido(4),
            $this->crearPasoValido(5),
        ]);

        $resMezclado = validar_plan_r01($planMezclado);
        $this->assertFalse($resMezclado['valido']);
        $this->assertStringContainsString('mezcla', $resMezclado['motivo']);

        $planValorInvalido = $this->crearPlanValidoBase([
            $this->crearPasoValido(1, ['pertinencia' => 'extrema']),
            $this->crearPasoValido(2),
            $this->crearPasoValido(3),
            $this->crearPasoValido(4),
            $this->crearPasoValido(5),
        ]);

        $resInvalido = validar_plan_r01($planValorInvalido);
        $this->assertFalse($resInvalido['valido']);
        $this->assertStringContainsString('pertinencia', $resInvalido['motivo']);
    }
}
