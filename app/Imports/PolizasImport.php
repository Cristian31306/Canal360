<?php

namespace App\Imports;

use App\Models\AbonoCartera;
use App\Models\Aseguradora;
use App\Models\Cartera;
use App\Models\Cliente;
use App\Models\Poliza;
use App\Models\Ramo;
use App\Models\Riesgo;
use App\Services\AseguradoraNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class PolizasImport implements ToModel, WithCalculatedFormulas, WithChunkReading, WithHeadingRow
{
    private int $rowCount = 0;

    /**
     * @var array<string, int>
     */
    private array $cacheAseguradoras = [];

    /**
     * @var array<string, int>
     */
    private array $cacheClientes = [];

    /**
     * @var array<string, int>
     */
    private array $cacheRamos = [];

    /**
     * @var array<string, int>
     */
    private array $cacheRiesgos = [];

    public function __construct(
        private readonly AseguradoraNormalizer $normalizer = new AseguradoraNormalizer,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     */
    public function model(array $row): ?Model
    {
        $this->rowCount++;
        if ($this->rowCount % 50 === 0) {
            Log::info("Importando fila {$this->rowCount}...");
        }

        $clienteId = $this->resolveClienteId($row);
        $aseguradoraId = $this->resolveAseguradoraId((string) ($row['aseguradora'] ?? ''));
        $ramoId = $this->resolveRamoId((string) ($row['ramo'] ?? ''));
        $riesgoId = $this->resolveRiesgoId((string) ($row['referencia'] ?? ''), $clienteId);

        if (! $aseguradoraId || ! $ramoId) {
            return null;
        }

        $expedicionFecha = $this->normalizer->parseExcelDate($row['f_expedicion'] ?? null);
        $inicioVigencia = $this->normalizer->parseExcelDate($row['vigencia_desde'] ?? null);
        $finVigencia = $this->normalizer->parseExcelDate(
            $row['vigencia_hasta'] ?? null,
            now()->addYear()->format('Y-m-d')
        );

        $prima = $this->parseNumber($row['prima'] ?? 0);
        $primaTotal = $this->parseNumber($row['valor_iva_incluido'] ?? 0);
        $iva = max(0, $primaTotal - $prima);
        $numeroPoliza = trim((string) ($row['numero_poliza'] ?? '')) ?: 'PENDIENTE-'.Str::random(8);

        $poliza = Poliza::create([
            'numero_poliza' => $numeroPoliza,
            'aseguradora_id' => $aseguradoraId,
            'ramo_id' => $ramoId,
            'riesgo_id' => $riesgoId,
            'expedicion_fecha' => $expedicionFecha,
            'inicio_vigencia' => $inicioVigencia,
            'fin_vigencia' => $finVigencia,
            'valor_asegurado' => $this->parseNumber($row['valor_asegurado'] ?? 0),
            'prima_antes_iva' => $prima,
            'iva' => $iva,
            'prima_total' => $primaTotal,
            'tasa' => $this->parseNumber($row['tasa'] ?? null),
            'estado' => 'vigente',
        ]);

        if ($clienteId) {
            $poliza->clientes()->attach($clienteId, ['rol' => 'tomador']);
        }

        $this->createCarteraAndAbonos($poliza, $row, $primaTotal, $inicioVigencia);

        return $poliza;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function resolveClienteId(array $row): ?int
    {
        $nombre = trim((string) ($row['cliente'] ?? ''));
        if ($nombre === '') {
            return null;
        }

        $key = strtolower($nombre);
        if (! isset($this->cacheClientes[$key])) {
            $cliente = Cliente::firstOrCreate(
                ['nombre_razon_social' => $nombre],
                [
                    'tipo_persona' => 'juridica',
                    'email' => $row['correo'] ?? 'importado@algorah.bond',
                    'telefono' => $row['telefono'] ?? '0000000',
                    'tipo_documento' => 'NIT',
                    'numero_documento' => 'IMP-'.mt_rand(100000, 999999).'-'.mt_rand(1000, 9999),
                ]
            );
            $this->cacheClientes[$key] = $cliente->id;
        }

        return $this->cacheClientes[$key];
    }

    private function resolveAseguradoraId(string $rawName): int
    {
        $nombre = $this->normalizer->normalizeName($rawName);
        $key = strtolower($nombre);

        if (! isset($this->cacheAseguradoras[$key])) {
            $aseguradora = Aseguradora::firstOrCreate(
                ['nombre' => $nombre],
                [
                    'nit' => 'IMP-'.mt_rand(100000, 999999),
                    'contacto_nombre' => 'Importado',
                    'telefono' => '0000000',
                    'email' => 'importado@aseguradora.com',
                ]
            );
            $this->cacheAseguradoras[$key] = $aseguradora->id;
        }

        return $this->cacheAseguradoras[$key];
    }

    private function resolveRamoId(string $rawName): int
    {
        $nombre = trim($rawName) !== '' ? trim($rawName) : 'No Definido';
        $key = strtolower($nombre);

        if (! isset($this->cacheRamos[$key])) {
            $ramo = Ramo::firstOrCreate(['nombre' => $nombre]);
            $this->cacheRamos[$key] = $ramo->id;
        }

        return $this->cacheRamos[$key];
    }

    private function resolveRiesgoId(string $referencia, ?int $clienteId): ?int
    {
        $ref = trim($referencia);
        if ($ref === '' || ! $clienteId) {
            return null;
        }

        $key = strtolower($ref);
        if (! isset($this->cacheRiesgos[$key])) {
            $riesgo = Riesgo::firstOrCreate(
                ['identificador' => $ref],
                ['tipo_riesgo' => 'Importado', 'descripcion' => 'Importado desde Excel']
            );
            $this->cacheRiesgos[$key] = $riesgo->id;

            if (! $riesgo->clientes()->where('cliente_id', $clienteId)->exists()) {
                $riesgo->clientes()->attach($clienteId);
            }
        }

        return $this->cacheRiesgos[$key];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function createCarteraAndAbonos(Poliza $poliza, array $row, float $primaTotal, string $inicioVigencia): void
    {
        $saldoPendiente = $this->parseNumber($row['saldo_pendiente'] ?? 0);
        $cartera = Cartera::create([
            'poliza_id' => $poliza->id,
            'valor_a_pagar' => $primaTotal,
            'fecha_limite' => $inicioVigencia,
            'estado' => $saldoPendiente > 0 ? Cartera::ESTADO_PENDIENTE : Cartera::ESTADO_PAGADO,
        ]);

        for ($i = 1; $i <= 4; $i++) {
            $monto = $this->parseNumber($row["pago_{$i}"] ?? null);
            if ($monto > 0) {
                AbonoCartera::create([
                    'cartera_id' => $cartera->id,
                    'monto' => $monto,
                    'fecha_pago' => $this->normalizer->parseExcelDate($row["f_{$i}_cuota"] ?? null),
                    'metodo_pago' => 'Transferencia',
                    'referencia' => 'Importado',
                    'observaciones' => 'Abono desde Excel',
                ]);
            }
        }
    }

    private function parseNumber(mixed $value): float
    {
        if (empty($value) || $value === '-' || $value === ' ') {
            return 0.0;
        }

        $clean = (string) preg_replace('/[^0-9.\-]/', '', (string) $value);

        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    public function chunkSize(): int
    {
        return 500;
    }
}
