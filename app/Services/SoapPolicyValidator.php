<?php

namespace App\Services;

use App\Contracts\PolicyValidatorInterface;

class SoapPolicyValidator implements PolicyValidatorInterface
{
    public function __construct(
        private readonly string $wsdlPath,
        private readonly string $location,
        private readonly int $timeoutSeconds = 3,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function validate(string $documento, float $valorAsegurado): array
    {
        $client = new \SoapClient($this->wsdlPath, [
            'location' => $this->location,
            'trace' => true,
            'exceptions' => true,
            'connection_timeout' => $this->timeoutSeconds,
            'cache_wsdl' => WSDL_CACHE_NONE,
        ]);

        $response = $client->validatePolicy($documento, $valorAsegurado);
        $res = (array) $response;

        return [
            'status' => (string) ($res['status'] ?? 'denied'),
            'message' => (string) ($res['message'] ?? ''),
        ];
    }
}
