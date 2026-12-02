<?php

namespace App\Services;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class AseguradoraNormalizer
{
    /**
     * @var array<string, string>
     */
    private const MAPEO_ASEGURADORAS = [
        'sura' => 'Seguros Generales Suramericana S.A.',
        'suramericana' => 'Seguros Generales Suramericana S.A.',
        'allianz' => 'Allianz Seguros S.A.',
        'bolivar' => 'Compañía de Seguros Bolívar S.A.',
        'estado' => 'Seguros del Estado S.A.',
        'seg estado' => 'Seguros del Estado S.A.',
        'global' => 'Global Seguros de Vida S.A.',
        'hdi' => 'HDI Seguros Colombia S.A.',
        'mundial' => 'Compañía Mundial de Seguros S.A.',
        'previsora' => 'La Previsora S.A. Compañía de Seguros',
        'solidaria' => 'Aseguradora Solidaria de Colombia',
        'berkley' => 'Berkley International Seguros Colombia S.A.',
        'axacolpatria' => 'AXA Colpatria Seguros S.A.',
        'mapfre' => 'Mapfre Seguros Generales S.A.',
        'liberty' => 'Liberty Seguros S.A.',
    ];

    /**
     * Normaliza el nombre comercial de una aseguradora hacia su razón social oficial.
     */
    public function normalizeName(?string $name): string
    {
        $trimmed = trim((string) $name);
        if ($trimmed === '') {
            return 'No Definida';
        }

        $lowerName = strtolower($trimmed);
        foreach (self::MAPEO_ASEGURADORAS as $key => $officialName) {
            if (str_contains($lowerName, $key)) {
                return $officialName;
            }
        }

        return $trimmed;
    }

    /**
     * Convierte fechas numéricas de Excel o cadenas textuales al formato ISO Y-m-d.
     */
    public function parseExcelDate(mixed $value, ?string $default = null): string
    {
        $fallback = $default ?? now()->format('Y-m-d');

        if (empty($value)) {
            return $fallback;
        }

        if (is_numeric($value)) {
            try {
                return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable) {
                return $fallback;
            }
        }

        $text = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1) {
            return $text;
        }

        try {
            return Carbon::parse($text)->format('Y-m-d');
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
