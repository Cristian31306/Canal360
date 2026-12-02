<?php

namespace Tests\Feature;

use App\Models\AbonoCartera;
use App\Models\Aseguradora;
use App\Models\Cartera;
use App\Models\Poliza;
use App\Models\Ramo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CarteraAbonoTest extends TestCase
{
    use RefreshDatabase;

    private function createCartera(float $valor = 1000000): Cartera
    {
        $aseguradora = Aseguradora::create(['nombre' => 'Bolívar S.A.', 'nit' => '860002503-2']);
        $ramo = Ramo::create(['nombre' => 'Todo Riesgo']);
        $poliza = Poliza::create([
            'numero_poliza' => 'POL-CART-001',
            'aseguradora_id' => $aseguradora->id,
            'ramo_id' => $ramo->id,
            'expedicion_fecha' => '2026-03-01',
            'inicio_vigencia' => '2026-03-01',
            'fin_vigencia' => '2027-03-01',
            'valor_asegurado' => 40000000,
            'prima_antes_iva' => $valor,
            'iva' => 0,
            'prima_total' => $valor,
            'estado' => 'vigente',
        ]);

        return Cartera::create([
            'poliza_id' => $poliza->id,
            'valor_a_pagar' => $valor,
            'fecha_limite' => '2026-03-31',
            'estado' => Cartera::ESTADO_PENDIENTE,
        ]);
    }

    public function test_partial_and_full_payments_update_cartera_state_and_destroy_reverts(): void
    {
        $user = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $cartera = $this->createCartera(1000000);

        $this->actingAs($user)->post(route('cartera.abonos.store', $cartera->id), [
            'monto' => 400000,
            'fecha_pago' => '2026-03-05',
            'metodo_pago' => 'Transferencia',
            'referencia' => 'TRX-001',
        ])->assertSessionHas('success');

        $this->assertSame(Cartera::ESTADO_ACUERDO_PAGO, $cartera->fresh()->estado);

        $this->actingAs($user)->post(route('cartera.abonos.store', $cartera->id), [
            'monto' => 600000,
            'fecha_pago' => '2026-03-10',
            'metodo_pago' => 'Consignación',
            'referencia' => 'TRX-002',
        ])->assertSessionHas('success');

        $this->assertSame(Cartera::ESTADO_PAGADO, $cartera->fresh()->estado);
        $this->assertEquals(0.0, $cartera->fresh()->saldo_pendiente);

        $abono = AbonoCartera::where('referencia', 'TRX-002')->firstOrFail();
        $this->actingAs($user)->delete(route('cartera.abonos.destroy', $abono->id))
            ->assertSessionHas('success');

        $this->assertSame(Cartera::ESTADO_ACUERDO_PAGO, $cartera->fresh()->estado);
        $this->assertEquals(600000.0, $cartera->fresh()->saldo_pendiente);
    }

    public function test_rejects_payment_exceeding_pending_balance(): void
    {
        $user = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $cartera = $this->createCartera(500000);

        $response = $this->actingAs($user)->post(route('cartera.abonos.store', $cartera->id), [
            'monto' => 600000,
            'fecha_pago' => '2026-03-05',
            'metodo_pago' => 'Efectivo',
        ]);

        $response->assertSessionHasErrors(['monto']);
        $this->assertSame(Cartera::ESTADO_PENDIENTE, $cartera->fresh()->estado);
    }
}
