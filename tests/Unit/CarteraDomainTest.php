<?php

namespace Tests\Unit;

use App\Models\AbonoCartera;
use App\Models\Aseguradora;
use App\Models\Cartera;
use App\Models\Poliza;
use App\Models\Ramo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CarteraDomainTest extends TestCase
{
    use RefreshDatabase;

    public function test_calculates_balances_and_recalculates_financial_states(): void
    {
        $aseguradora = Aseguradora::create(['nombre' => 'Sura', 'nit' => '890903407-9']);
        $ramo = Ramo::create(['nombre' => 'Cumplimiento']);
        $poliza = Poliza::create([
            'numero_poliza' => 'POL-UNIT-001',
            'aseguradora_id' => $aseguradora->id,
            'ramo_id' => $ramo->id,
            'expedicion_fecha' => '2026-01-01',
            'inicio_vigencia' => '2026-01-01',
            'fin_vigencia' => '2027-01-01',
            'valor_asegurado' => 50000000,
            'prima_antes_iva' => 1000000,
            'iva' => 190000,
            'prima_total' => 1190000,
            'estado' => 'vigente',
        ]);

        $cartera = Cartera::create([
            'poliza_id' => $poliza->id,
            'valor_a_pagar' => 1190000,
            'fecha_limite' => '2026-01-31',
            'estado' => Cartera::ESTADO_PENDIENTE,
        ]);

        $this->assertEquals(0.0, $cartera->total_abonado);
        $this->assertEquals(1190000.0, $cartera->saldo_pendiente);

        $abonoParcial = AbonoCartera::create([
            'cartera_id' => $cartera->id,
            'monto' => 500000,
            'fecha_pago' => '2026-01-10',
            'metodo_pago' => 'Transferencia',
        ]);
        $cartera->recalcularEstado();

        $this->assertSame(Cartera::ESTADO_ACUERDO_PAGO, $cartera->fresh()->estado);
        $this->assertEquals(690000.0, $cartera->fresh()->saldo_pendiente);

        AbonoCartera::create([
            'cartera_id' => $cartera->id,
            'monto' => 690000,
            'fecha_pago' => '2026-01-20',
            'metodo_pago' => 'Consignación',
        ]);
        $cartera->recalcularEstado();

        $this->assertSame(Cartera::ESTADO_PAGADO, $cartera->fresh()->estado);
        $this->assertEquals(0.0, $cartera->fresh()->saldo_pendiente);

        $abonoParcial->delete();
        $cartera->recalcularEstado();

        $this->assertSame(Cartera::ESTADO_ACUERDO_PAGO, $cartera->fresh()->estado);
    }
}
