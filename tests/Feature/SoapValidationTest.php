<?php

namespace Tests\Feature;

use App\Contracts\PolicyValidatorInterface;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SoapValidationTest extends TestCase
{
    use RefreshDatabase;

    private function seedClient(): array
    {
        $user = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $cliente = Cliente::create([
            'tipo_persona' => 'natural',
            'tipo_documento' => 'CC',
            'numero_documento' => '1090456789',
            'nombre_razon_social' => 'Carlos Mendoza',
        ]);

        return [$user, $cliente];
    }

    public function test_returns_approved_response_from_external_policy_validator(): void
    {
        [$user, $cliente] = $this->seedClient();

        $this->mock(PolicyValidatorInterface::class, function ($mock) {
            $mock->shouldReceive('validate')
                ->once()
                ->with('1090456789', 50000000.0)
                ->andReturn([
                    'status' => 'approved',
                    'message' => 'Aprobado por sistema central.',
                ]);
        });

        $response = $this->actingAs($user)->postJson(route('polizas.cotizar'), [
            'cliente_id' => $cliente->id,
            'valor_asegurado' => 50000000,
        ]);

        $response->assertOk()->assertJson([
            'status' => 'approved',
            'message' => 'Aprobado por sistema central.',
        ]);
    }

    public function test_returns_503_when_soap_service_throws_soap_fault(): void
    {
        [$user, $cliente] = $this->seedClient();

        $this->mock(PolicyValidatorInterface::class, function ($mock) {
            $mock->shouldReceive('validate')
                ->once()
                ->andThrow(new \SoapFault('HTTP', 'Could not connect to host'));
        });

        $response = $this->actingAs($user)->postJson(route('polizas.cotizar'), [
            'cliente_id' => $cliente->id,
            'valor_asegurado' => 50000000,
        ]);

        $response->assertStatus(503)->assertJson([
            'status' => 'offline',
        ]);
    }
}
