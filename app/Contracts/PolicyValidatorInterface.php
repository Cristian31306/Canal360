<?php

namespace App\Contracts;

interface PolicyValidatorInterface
{
    /**
     * Valida la viabilidad de emisión de una póliza frente al servicio externo.
     *
     * @return array{status: string, message: string}
     *
     * @throws \SoapFault Si ocurre un fallo de transporte o protocolo SOAP.
     */
    public function validate(string $documento, float $valorAsegurado): array;
}
