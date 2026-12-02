<?php

namespace Tests\Unit;

use App\Services\AseguradoraNormalizer;
use PHPUnit\Framework\TestCase;

class AseguradoraNormalizerTest extends TestCase
{
    public function test_normalizes_known_insurer_aliases_to_official_names(): void
    {
        $normalizer = new AseguradoraNormalizer;

        $this->assertSame('Seguros Generales Suramericana S.A.', $normalizer->normalizeName('  sura  '));
        $this->assertSame('Allianz Seguros S.A.', $normalizer->normalizeName('ALLIANZ Colombia'));
        $this->assertSame('Compañía de Seguros Bolívar S.A.', $normalizer->normalizeName('Seguros Bolivar'));
        $this->assertSame('No Definida', $normalizer->normalizeName('   '));
        $this->assertSame('Aseguradora Nueva S.A.', $normalizer->normalizeName('Aseguradora Nueva S.A.'));
    }

    public function test_parses_excel_numeric_and_iso_dates(): void
    {
        $normalizer = new AseguradoraNormalizer;

        // 45658 corresponde a 2025-01-01 en el calendario serial de Excel (base 1900)
        $this->assertSame('2025-01-01', $normalizer->parseExcelDate(45658));
        $this->assertSame('2026-06-15', $normalizer->parseExcelDate('2026-06-15'));
        $this->assertSame('2026-01-01', $normalizer->parseExcelDate(null, '2026-01-01'));
    }
}
