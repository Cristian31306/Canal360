<?php

namespace App\Http\Controllers;

use App\Contracts\PolicyValidatorInterface;
use App\Exports\PolizasExport;
use App\Http\Requests\StorePolizaRequest;
use App\Http\Requests\UpdatePolizaRequest;
use App\Models\Aseguradora;
use App\Models\Cartera;
use App\Models\Cliente;
use App\Models\Poliza;
use App\Models\Ramo;
use App\Models\Riesgo;
use App\Traits\AuditoriaHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class PolizaController extends Controller
{
    use AuditoriaHelper;

    public function index(Request $request)
    {
        $query = Poliza::with(['aseguradora', 'ramo', 'riesgo', 'clientes']);

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        $this->applyCommonFilters($query, $request, 'inicio_vigencia');

        $polizas = $query->orderBy('inicio_vigencia', 'desc')->paginate(10)->withQueryString();

        return Inertia::render('Polizas/Index', array_merge([
            'polizas' => $polizas,
            'filters' => $request->all(['search', 'aseguradora_id', 'ramo_id', 'cliente_id', 'anio', 'fecha_tipo', 'estado']),
        ], $this->catalogsForFilters()));
    }

    /**
     * Vista de Renovaciones y Trámites
     */
    public function renewals(Request $request)
    {
        $tab = $request->get('tab', 'upcoming');
        $query = Poliza::with(['aseguradora', 'ramo', 'riesgo', 'clientes', 'polizaAnterior:id,liquidacion']);

        $this->applyRenewalTabFilter($query, $tab, $request->filled('anio'));
        $this->applyCommonFilters($query, $request, 'fin_vigencia');

        return Inertia::render('Polizas/Renewals/Index', array_merge([
            'polizas' => [
                'data' => $query->orderBy('fin_vigencia', 'asc')->get(),
            ],
            'filters' => $request->all(['tab', 'search', 'aseguradora_id', 'ramo_id', 'cliente_id', 'anio', 'fecha_tipo']),
        ], $this->catalogsForFilters()));
    }

    private function applyRenewalTabFilter(Builder $query, string $tab, bool $hasYearFilter): void
    {
        match ($tab) {
            'upcoming' => $query->whereIn('estado', ['vigente', 'vencida'])
                ->whereDoesntHave('polizaSiguiente')
                ->when(! $hasYearFilter, fn (Builder $q) => $q->whereBetween('fin_vigencia', [now()->subDays(30), now()->addDays(91)])),
            'liquidated' => $query->where('estado', 'liquidada'),
            'processing' => $query->where('estado', 'en_proceso'),
            'lost' => $query->whereIn('estado', ['vigente', 'vencida'])
                ->whereDoesntHave('polizaSiguiente')
                ->where('fin_vigencia', '<', now()->subDays(30)),
            default => null,
        };
    }

    private function applyCommonFilters(Builder $query, Request $request, string $defaultDateColumn): void
    {
        if ($request->filled('search')) {
            $search = (string) $request->get('search');
            $query->where(function (Builder $q) use ($search) {
                $q->where('numero_poliza', 'like', "%{$search}%")
                    ->orWhereHas('aseguradora', fn (Builder $sq) => $sq->where('nombre', 'like', "%{$search}%"))
                    ->orWhereHas('clientes', fn (Builder $sq) => $sq->where('nombre_razon_social', 'like', "%{$search}%")
                        ->orWhere('numero_documento', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('aseguradora_id')) {
            $query->where('aseguradora_id', $request->aseguradora_id);
        }

        if ($request->filled('ramo_id')) {
            $query->where('ramo_id', $request->ramo_id);
        }

        if ($request->filled('cliente_id')) {
            $query->whereHas('clientes', fn (Builder $q) => $q->where('clientes.id', $request->cliente_id));
        }

        if ($request->filled('anio')) {
            $column = (string) $request->get('fecha_tipo', $defaultDateColumn);
            $query->whereYear($column, $request->anio);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function catalogsForFilters(): array
    {
        return [
            'aseguradoras' => Aseguradora::orderBy('nombre')->get(['id', 'nombre']),
            'ramos' => Ramo::orderBy('nombre')->get(['id', 'nombre']),
            'clientes' => Cliente::orderBy('nombre_razon_social')->get(['id', 'nombre_razon_social']),
        ];
    }

    /**
     * Iniciar liquidación (Clonar póliza)
     */
    public function liquidate(Request $request, Poliza $poliza)
    {
        // Evitar doble liquidación si ya tiene un trámite iniciado
        if ($poliza->polizaSiguiente()->exists()) {
            return redirect()->back()->with('error', 'Esta póliza ya tiene un trámite de renovación iniciado.');
        }

        $request->validate([
            'liquidacion' => 'required|string',
        ]);

        return DB::transaction(function () use ($poliza, $request) {
            // Aseguramos que la póliza y sus relaciones estén bien cargadas
            $poliza->loadMissing('clientes');

            // Clonamos la póliza actual
            $newPoliza = $poliza->replicate();

            // Ajustamos los datos para la nueva versión (trámite)
            $newPoliza->fill([
                'estado' => 'liquidada',
                'numero_poliza' => $poliza->numero_poliza.'-RENO-'.now()->year,
                'liquidacion' => $request->liquidacion,
                'poliza_anterior_id' => $poliza->id,
                'expedicion_fecha' => now(),
            ]);

            // Fechas tentativas (Asegurando instancias de Carbon)
            if ($poliza->fin_vigencia) {
                $newPoliza->inicio_vigencia = $poliza->fin_vigencia;
                $newPoliza->fin_vigencia = Carbon::parse($poliza->fin_vigencia)->addYear();
            }

            $newPoliza->save();

            // Clonar la relación de clientes con sus roles originales
            foreach ($poliza->clientes as $cliente) {
                $newPoliza->clientes()->attach($cliente->id, [
                    'rol' => $cliente->pivot->rol,
                ]);
            }

            $this->registrarAuditoria('Liquidar Póliza', 'Póliza', $newPoliza->id, [
                'poliza_anterior_id' => $poliza->id,
                'liquidacion' => $request->liquidacion,
            ]);

            return redirect()->back()->with('success', 'Póliza liquidada y preparada para trámite.');
        });
    }

    /**
     * Enviar a la aseguradora (En Proceso)
     */
    public function sendToInsurance(Poliza $poliza)
    {
        $poliza->update(['estado' => 'en_proceso']);

        return redirect()->back()->with('success', 'Póliza marcada "En Proceso" (Enviada a Aseguradora).');
    }

    /**
     * Finalizar Renovación (Vigente)
     */
    public function finalizeRenewal(Request $request, Poliza $poliza)
    {
        $validated = $request->validate([
            'numero_poliza' => 'required|string',
            'anexo' => 'required|integer|min:0',
            'expedicion_fecha' => 'required|date',
            'inicio_vigencia' => 'required|date',
            'fin_vigencia' => 'required|date|after:inicio_vigencia',
            'valor_asegurado' => 'required|numeric|min:0',
            'prima_antes_iva' => 'required|numeric|min:0',
            'iva' => 'required|numeric|min:0',
            'prima_total' => 'required|numeric|min:0',
            'tasa' => 'nullable|numeric|min:0',
        ]);

        return DB::transaction(function () use ($poliza, $validated) {
            // Aseguramos que IVA sea 0 si no se usa
            $data = array_merge($validated, [
                'estado' => 'vigente',
            ]);

            // Actualizar la nueva póliza a vigente con todos los datos finales
            $poliza->update($data);

            // Si tiene una póliza anterior vinculada, marcarla como renovada
            if ($poliza->poliza_anterior_id) {
                Poliza::where('id', $poliza->poliza_anterior_id)->update(['estado' => 'renovada']);
            }

            // Crear registro en Cartera automáticamente
            Cartera::updateOrCreate(
                ['poliza_id' => $poliza->id],
                [
                    'valor_a_pagar' => $poliza->prima_total,
                    'fecha_limite' => $poliza->expedicion_fecha->copy()->addDays(30),
                    'estado' => 'pendiente',
                ]
            );

            $this->registrarAuditoria('Finalizar Renovación', 'Póliza', $poliza->id, $data);

            return redirect()->back()->with('success', 'Renovación finalizada exitosamente. La póliza ahora está vigente.');
        });
    }

    /**
     * Cancelar un trámite de renovación (Eliminar el registro clonado)
     */
    public function cancelRenewal(Poliza $poliza)
    {
        // Solo permitir borrar si está en trámite (no si ya es vigente/terminada)
        if (! in_array($poliza->estado, ['liquidada', 'en_proceso', 'vencida'])) {
            return redirect()->back()->with('error', 'No se puede cancelar una póliza en este estado.');
        }

        $poliza->delete();

        return redirect()->back()->with('success', 'Trámite de renovación cancelado. La póliza original volverá a aparecer para ser liquidada.');
    }

    public function create()
    {
        return Inertia::render('Polizas/Create', [
            'aseguradoras' => Aseguradora::orderBy('nombre')->get(['id', 'nombre']),
            'ramos' => Ramo::orderBy('nombre')->get(['id', 'nombre']),
            'riesgos' => Riesgo::with('clientes:id,nombre_razon_social,numero_documento')->orderBy('tipo_riesgo')->get(['id', 'tipo_riesgo', 'identificador']),
            'clientes' => Cliente::orderBy('nombre_razon_social')->get(['id', 'nombre_razon_social', 'numero_documento']),
            'roles' => ['tomador', 'asegurado', 'beneficiario'],
        ]);
    }

    public function store(StorePolizaRequest $request)
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated) {
            $poliza = Poliza::create($validated);

            foreach ($validated['clientes'] as $clienteData) {
                $poliza->clientes()->attach($clienteData['id'], ['rol' => $clienteData['rol']]);
            }

            // Crear registro en Cartera automáticamente
            Cartera::create([
                'poliza_id' => $poliza->id,
                'valor_a_pagar' => $poliza->prima_total,
                'fecha_limite' => $poliza->expedicion_fecha->copy()->addDays(30), // Por defecto 30 días
                'estado' => Cartera::ESTADO_PENDIENTE,
            ]);

            $this->registrarAuditoria('Crear Póliza', 'Póliza', $poliza->id, $validated);
        });

        return redirect()->route('polizas.index')->with('success', 'Póliza registrada exitosamente.');
    }

    public function show(string $id)
    {
        $poliza = Poliza::with([
            'aseguradora',
            'ramo',
            'riesgo',
            'clientes.paymentCredentials.aseguradora',
            'clientes.annaCredentials',
            'cartera',
        ])->findOrFail($id);

        return Inertia::render('Polizas/Show', [
            'poliza' => $poliza,
        ]);
    }

    public function edit(string $id)
    {
        $poliza = Poliza::with('clientes')->findOrFail($id);

        return Inertia::render('Polizas/Edit', [
            'poliza' => $poliza,
            'aseguradoras' => Aseguradora::orderBy('nombre')->get(['id', 'nombre']),
            'ramos' => Ramo::orderBy('nombre')->get(['id', 'nombre']),
            'riesgos' => Riesgo::with('clientes:id,nombre_razon_social,numero_documento')->orderBy('tipo_riesgo')->get(['id', 'tipo_riesgo', 'identificador']),
            'clientes' => Cliente::orderBy('nombre_razon_social')->get(['id', 'nombre_razon_social', 'numero_documento']),
            'roles' => ['tomador', 'asegurado', 'beneficiario'],
        ]);
    }

    public function update(UpdatePolizaRequest $request, string $id)
    {
        $poliza = Poliza::findOrFail($id);
        $validated = $request->validated();

        DB::transaction(function () use ($poliza, $validated) {
            $antes = $poliza->toArray();
            $poliza->update($validated);

            $syncData = [];
            foreach ($validated['clientes'] as $clienteData) {
                $syncData[$clienteData['id']] = ['rol' => $clienteData['rol']];
            }
            $poliza->clientes()->sync($syncData);

            $this->registrarAuditoria('Editar Póliza', 'Póliza', $poliza->id, $validated, $antes);
        });

        return redirect()->route('polizas.index')->with('success', 'Póliza actualizada exitosamente.');
    }

    public function destroy(string $id)
    {
        $poliza = Poliza::with(['cartera.abonos', 'polizaSiguiente'])->findOrFail($id);

        // Verificar si tiene abonos en cualquiera de sus registros de cartera
        foreach ($poliza->cartera as $cartera) {
            if ($cartera->abonos()->count() > 0) {
                return redirect()->back()->with('error', 'No se puede eliminar la póliza porque tiene abonos registrados en cartera.');
            }
        }

        if ($poliza->polizaSiguiente()->exists()) {
            return redirect()->back()->with('error', 'No se puede eliminar la póliza porque tiene un trámite de renovación posterior.');
        }

        $this->registrarAuditoria('Eliminar Póliza', 'Póliza', $poliza->id, $poliza->toArray());

        $poliza->delete();

        return redirect()->route('polizas.index')->with('success', 'Póliza eliminada exitosamente.');
    }

    public function export(Request $request)
    {
        return Excel::download(new PolizasExport($request->all()), 'reporte_polizas_'.now()->format('Ymd_His').'.xlsx');
    }

    public function validateSoap(Request $request, PolicyValidatorInterface $policyValidator)
    {
        $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'valor_asegurado' => 'required|numeric',
        ]);

        $cliente = Cliente::findOrFail($request->cliente_id);
        $documento = (string) $cliente->numero_documento;
        $valorAsegurado = (float) $request->valor_asegurado;

        try {
            $result = $policyValidator->validate($documento, $valorAsegurado);

            return response()->json([
                'status' => $result['status'] ?? 'denied',
                'message' => $result['message'] ?? '',
            ]);
        } catch (\SoapFault $e) {
            logger()->error('SOAP Fault: '.$e->getMessage());

            return response()->json([
                'status' => 'offline',
                'message' => 'Los servicios centrales de validación están fuera de línea y no se pueden emitir pólizas por seguridad.',
            ], 503);
        } catch (\Throwable $e) {
            logger()->error('SOAP General Throwable: '.$e->getMessage());

            return response()->json([
                'status' => 'offline',
                'message' => 'Error de configuración del sistema central: '.$e->getMessage(),
            ], 500);
        }
    }
}
