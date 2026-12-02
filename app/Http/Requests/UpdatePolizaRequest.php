<?php

namespace App\Http\Requests;

class UpdatePolizaRequest extends PolizaRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $polizaId = $this->route('poliza');

        return array_merge([
            'numero_poliza' => 'required|string|unique:polizas,numero_poliza,'.$polizaId,
        ], $this->sharedRules());
    }
}
