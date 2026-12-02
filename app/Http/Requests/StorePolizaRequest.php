<?php

namespace App\Http\Requests;

class StorePolizaRequest extends PolizaRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'numero_poliza' => 'required|string|unique:polizas,numero_poliza',
        ], $this->sharedRules());
    }
}
