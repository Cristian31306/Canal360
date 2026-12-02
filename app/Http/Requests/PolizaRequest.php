<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class PolizaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación compartidas para creación y actualización de pólizas.
     *
     * @return array<string, mixed>
     */
    protected function sharedRules(): array
    {
        return [
            'aseguradora_id' => 'required|exists:aseguradoras,id',
            'ramo_id' => 'required|exists:ramos,id',
            'riesgo_id' => 'nullable|exists:riesgos,id',
            'expedicion_fecha' => 'required|date',
            'inicio_vigencia' => 'required|date',
            'fin_vigencia' => 'required|date|after:inicio_vigencia',
            'valor_asegurado' => 'required|numeric|min:0',
            'prima_antes_iva' => 'required|numeric|min:0',
            'iva' => 'required|numeric|min:0',
            'prima_total' => 'required|numeric|min:0',
            'tasa' => 'nullable|numeric|min:0',
            'estado' => 'required|in:vigente,vencida,renovada,cancelada,liquidada,en_proceso',
            'liquidacion' => 'nullable|string',
            'poliza_anterior_id' => 'nullable|exists:polizas,id',
            'clientes' => 'required|array|min:1',
            'clientes.*.id' => 'required|exists:clientes,id',
            'clientes.*.rol' => 'required|in:tomador,asegurado,beneficiario',
        ];
    }
}
