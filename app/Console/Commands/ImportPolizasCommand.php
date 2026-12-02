<?php

namespace App\Console\Commands;

use App\Models\AbonoCartera;
use App\Models\Aseguradora;
use App\Models\Cartera;
use App\Models\Cliente;
use App\Models\Poliza;
use App\Models\Ramo;
use App\Models\Riesgo;
use App\Services\AseguradoraNormalizer;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ImportPolizasCommand extends Command
{
    protected $signature = 'canal360:import-polizas {--clear : Limpia las tablas de pólizas antes de importar}';

    protected $description = 'Importa las pólizas de forma optimizada desde Excel';

    /**
     * @var array<string, int>
     */
    private array $cacheClientes = [];

    /**
     * @var array<string, int>
     */
    private array $cacheAseguradoras = [];

    /**
     * @var array<string, int>
     */
    private array $cacheRamos = [];

    /**
     * @var array<string, Riesgo>
     */
    private array $cacheRiesgos = [];

    public function __construct(
        private readonly AseguradoraNormalizer $normalizer = new AseguradoraNormalizer,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if ($this->option('clear')) {
            $this->clearExistingData();
        }

        $this->info('Iniciando lectura de Excel...');
        $filePath = base_path('Documentación/polizas.xlsx');

        if (! file_exists($filePath)) {
            $this->error('El archivo polizas.xlsx no existe en Documentación/');

            return self::FAILURE;
        }

        try {
            $worksheet = IOFactory::load($filePath)->getActiveSheet();
            $highestRow = $worksheet->getHighestRow();
            $headers = $this->extractHeaders($worksheet);
            $colCount = count($headers);

            $this->info('Archivo cargado. Procesando '.max(0, $highestRow - 1).' registros...');
            $bar = $this->output->createProgressBar(max(0, $highestRow - 1));
            $bar->start();

            for ($row = 2; $row <= $highestRow; $row++) {
                $rowData = $this->readRow($worksheet, $row, $headers, $colCount);
                $this->importRow($rowData, $row);
                $bar->advance();
            }

            $bar->finish();
            $this->info("\n¡Importación completada exitosamente!");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Ocurrió un error: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    private function clearExistingData(): void
    {
        $this->warn('Limpiando datos previos de clientes, pólizas, carteras y riesgos...');
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        AbonoCartera::truncate();
        Cartera::truncate();
        DB::table('cliente_poliza')->truncate();
        Poliza::truncate();
        DB::table('cliente_riesgo')->truncate();
        Riesgo::truncate();
        Cliente::truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        $this->info('Tablas de seguros limpias (Clientes, Pólizas, Riesgos, Carteras).');
    }

    /**
     * @return array<int, string>
     */
    private function extractHeaders(Worksheet $worksheet): array
    {
        $highestColumnIndex = Coordinate::columnIndexFromString($worksheet->getHighestColumn());
        $headers = [];

        for ($col = 1; $col <= $highestColumnIndex; $col++) {
            $val = strtolower(trim((string) ($worksheet->getCellByColumnAndRow($col, 1)->getValue() ?? '')));
            $headers[$col] = str_replace(['ó', 'é', 'í', 'á', 'ú'], ['o', 'e', 'i', 'a', 'u'], $val);
        }

        return $headers;
    }

    /**
     * @param  array<int, string>  $headers
     * @return array<string, mixed>
     */
    private function readRow(Worksheet $worksheet, int $row, array $headers, int $colCount): array
    {
        $rowData = [];
        for ($col = 1; $col <= $colCount; $col++) {
            $cell = $worksheet->getCellByColumnAndRow($col, $row);
            try {
                $val = $cell->getCalculatedValue();
            } catch (\Throwable) {
                $val = $cell->getValue();
            }
            $rowData[$headers[$col]] = $val;
        }

        return $rowData;
    }

    /**
     * @param  array<string, mixed>  $rowData
     */
    private function importRow(array $rowData, int $rowNumber): void
    {
        $clienteNombre = trim((string) ($rowData['cliente'] ?? ''));
        $numeroPoliza = trim((string) ($rowData['numero poliza'] ?? ''));

        if ($clienteNombre === '' || $numeroPoliza === '') {
            return;
        }

        $clienteId = $this->resolveClienteId($clienteNombre);
        $aseguradoraId = $this->resolveAseguradoraId((string) ($rowData['aseguradora'] ?? ''));
        $ramoId = $this->resolveRamoId((string) ($rowData['ramo'] ?? ''));
        $riesgoId = $this->resolveRiesgoId((string) ($rowData['referencia'] ?? ''), $clienteId);

        $expedicion = $this->normalizer->parseExcelDate($rowData['f expedicion'] ?? null);
        $inicioVigencia = $this->normalizer->parseExcelDate($rowData['vigencia desde'] ?? null);
        $finVigenciaDefault = Carbon::parse($inicioVigencia)->addYear()->format('Y-m-d');
        $finVigencia = $this->normalizer->parseExcelDate($rowData['vigencia hasta'] ?? null, $finVigenciaDefault);

        $valAseg = $this->toFloat($rowData['valor asegurado'] ?? null);
        $prima = $this->toFloat($rowData['prima'] ?? null);
        $primaTotal = $this->toFloat($rowData['valor iva incluido'] ?? null);
        $tasa = $this->toFloat($rowData['tasa'] ?? null);
        $abono = $this->toFloat($rowData['abono'] ?? null);

        try {
            $poliza = Poliza::create([
                'numero_poliza' => $numeroPoliza,
                'aseguradora_id' => $aseguradoraId,
                'ramo_id' => $ramoId,
                'riesgo_id' => $riesgoId,
                'expedicion_fecha' => $expedicion,
                'inicio_vigencia' => $inicioVigencia,
                'fin_vigencia' => $finVigencia,
                'valor_asegurado' => $valAseg,
                'prima_antes_iva' => $prima,
                'iva' => max(0, $primaTotal - $prima),
                'prima_total' => $primaTotal,
                'tasa' => $tasa,
                'estado' => 'vigente',
            ]);

            $poliza->clientes()->attach($clienteId, ['rol' => 'tomador']);

            $cartera = Cartera::create([
                'poliza_id' => $poliza->id,
                'valor_a_pagar' => $primaTotal,
                'fecha_limite' => $inicioVigencia,
                'estado' => $abono >= $primaTotal ? Cartera::ESTADO_PAGADO : Cartera::ESTADO_PENDIENTE,
            ]);

            if ($abono > 0) {
                AbonoCartera::create([
                    'cartera_id' => $cartera->id,
                    'monto' => $abono,
                    'fecha_pago' => $expedicion,
                    'metodo_pago' => 'Transferencia',
                    'referencia' => 'Abono Importado Excel',
                    'observaciones' => 'Migración Inicial',
                ]);
            }
        } catch (\Throwable $ex) {
            Log::error("Fila {$rowNumber} error: ".$ex->getMessage());
        }
    }

    private function resolveClienteId(string $nombre): int
    {
        $key = strtolower($nombre);
        if (! isset($this->cacheClientes[$key])) {
            $cliente = Cliente::firstOrCreate(
                ['nombre_razon_social' => $nombre],
                [
                    'tipo_persona' => 'juridica',
                    'email' => 'importado@canal360.com.co',
                    'telefono' => '0000000',
                    'tipo_documento' => 'NIT',
                    'numero_documento' => 'IMP-'.strtoupper(Str::random(12)),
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
                ['nit' => 'NIT-'.strtoupper(Str::random(10))]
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

    private function resolveRiesgoId(string $referencia, int $clienteId): ?int
    {
        $ref = trim($referencia);
        if ($ref === '') {
            return null;
        }

        $key = strtolower($ref);
        if (! isset($this->cacheRiesgos[$key])) {
            $this->cacheRiesgos[$key] = Riesgo::firstOrCreate(
                ['identificador' => $ref],
                ['tipo_riesgo' => 'General']
            );
        }

        $riesgo = $this->cacheRiesgos[$key];
        if (! $riesgo->clientes()->where('cliente_id', $clienteId)->exists()) {
            $riesgo->clientes()->attach($clienteId);
        }

        return $riesgo->id;
    }

    private function toFloat(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
