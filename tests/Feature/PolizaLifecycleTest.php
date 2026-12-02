<?php

namespace Tests\Feature;

use App\Models\Aseguradora;
use App\Models\Cartera;
use App\Models\Cliente;
use App\Models\Poliza;
use App\Models\Ramo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PolizaLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function createAuthorizedUser(): User
    {
        return User::factory()->create([
            'is_admin' => true,
            'is_active' => true,
        ]);
    }

    /**
     * @return array{aseguradora: Aseguradora, ramo: Ramo, cliente: Cliente}
     */
    private function createMasterData(): array
    {
        return [
            'aseguradora' => Aseguradora::create(['nombre' => 'Allianz Seguros S.A.', 'nit' => '860026182-5']),
            'ramo' => Ramo::create(['nombre' => 'Responsabilidad Civil']),
            'cliente' => Cliente::create([
                'tipo_persona' => 'juridica',
                'tipo_documento' => 'NIT',
                'numero_documento' => '900123456-1',
                'nombre_razon_social' => 'Minería del Norte S.A.S.',
            ]),
        ];
    }

    public function test_store_poliza_creates_policy_client_pivot_cartera_and_audit(): void
    {
        $user = $this->createAuthorizedUser();
        $data = $this->createMasterData();

        $response = $this->actingAs($user)->post(route('polizas.store'), [
            'numero_poliza' => 'POL-2026-100',
            'aseguradora_id' => $data['aseguradora']->id,
            'ramo_id' => $data['ramo']->id,
            'expedicion_fecha' => '2026-05-01',
            'inicio_vigencia' => '2026-05-01',
            'fin_vigencia' => '2027-05-01',
            'valor_asegurado' => 100000000,
            'prima_antes_iva' => 2000000,
            'iva' => 380000,
            'prima_total' => 2380000,
            'tasa' => 2.0,
            'estado' => 'vigente',
            'clientes' => [
                ['id' => $data['cliente']->id, 'rol' => 'tomador'],
            ],
        ]);

        $response->assertRedirect(route('polizas.index'));

        $poliza = Poliza::where('numero_poliza', 'POL-2026-100')->first();
        $this->assertNotNull($poliza);
        $this->assertDatabaseHas('cliente_poliza', [
            'poliza_id' => $poliza->id,
            'cliente_id' => $data['cliente']->id,
            'rol' => 'tomador',
        ]);
        $this->assertDatabaseHas('carteras', [
            'poliza_id' => $poliza->id,
            'valor_a_pagar' => 2380000,
            'estado' => Cartera::ESTADO_PENDIENTE,
        ]);
        $this->assertDatabaseHas('auditorias', [
            'accion' => 'Crear Póliza',
            'entidad_afectada' => 'Póliza',
            'entidad_id' => $poliza->id,
        ]);
    }

    public function test_store_poliza_rejects_invalid_date_range(): void
    {
        $user = $this->createAuthorizedUser();
        $data = $this->createMasterData();

        $response = $this->actingAs($user)->post(route('polizas.store'), [
            'numero_poliza' => 'POL-2026-ERR',
            'aseguradora_id' => $data['aseguradora']->id,
            'ramo_id' => $data['ramo']->id,
            'expedicion_fecha' => '2026-05-01',
            'inicio_vigencia' => '2026-06-01',
            'fin_vigencia' => '2026-05-01',
            'valor_asegurado' => 1000000,
            'prima_antes_iva' => 100000,
            'iva' => 19000,
            'prima_total' => 119000,
            'estado' => 'vigente',
            'clientes' => [
                ['id' => $data['cliente']->id, 'rol' => 'tomador'],
            ],
        ]);

        $response->assertSessionHasErrors(['fin_vigencia']);
        $this->assertDatabaseMissing('polizas', ['numero_poliza' => 'POL-2026-ERR']);
    }

    public function test_full_renewal_workflow_liquidates_sends_and_finalizes_policy(): void
    {
        $user = $this->createAuthorizedUser();
        $data = $this->createMasterData();

        $original = Poliza::create([
            'numero_poliza' => 'POL-ORIG-500',
            'aseguradora_id' => $data['aseguradora']->id,
            'ramo_id' => $data['ramo']->id,
            'expedicion_fecha' => '2025-05-01',
            'inicio_vigencia' => '2025-05-01',
            'fin_vigencia' => '2026-05-01',
            'valor_asegurado' => 80000000,
            'prima_antes_iva' => 1500000,
            'iva' => 285000,
            'prima_total' => 1785000,
            'estado' => 'vigente',
        ]);
        $original->clientes()->attach($data['cliente']->id, ['rol' => 'tomador']);

        $this->actingAs($user)->post(route('polizas.liquidate', $original->id), [
            'liquidacion' => 'LIQ-2026-01',
        ])->assertSessionHas('success');

        $tramite = Poliza::where('poliza_anterior_id', $original->id)->first();
        $this->assertNotNull($tramite);
        $this->assertSame('liquidada', $tramite->estado);

        $this->actingAs($user)->post(route('polizas.send-to-insurance', $tramite->id))
            ->assertSessionHas('success');
        $this->assertSame('en_proceso', $tramite->fresh()->estado);

        $this->actingAs($user)->post(route('polizas.finalize-renewal', $tramite->id), [
            'numero_poliza' => 'POL-RENO-501',
            'anexo' => 1,
            'expedicion_fecha' => '2026-05-01',
            'inicio_vigencia' => '2026-05-01',
            'fin_vigencia' => '2027-05-01',
            'valor_asegurado' => 90000000,
            'prima_antes_iva' => 1600000,
            'iva' => 304000,
            'prima_total' => 1904000,
            'tasa' => 1.77,
        ])->assertSessionHas('success');

        $this->assertSame('vigente', $tramite->fresh()->estado);
        $this->assertSame('renovada', $original->fresh()->estado);
        $this->assertDatabaseHas('carteras', [
            'poliza_id' => $tramite->id,
            'valor_a_pagar' => 1904000,
            'estado' => Cartera::ESTADO_PENDIENTE,
        ]);
    }
}
