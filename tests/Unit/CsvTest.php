<?php

namespace Tests\Unit;

use App\Support\Export\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    #[DataProvider('unsafeCells')]
    public function test_formula_and_control_prefixed_cells_are_escaped(string $value): void
    {
        $this->assertSame("'".$value, Csv::escape($value));
    }

    public static function unsafeCells(): array
    {
        return array_map(fn ($value) => [$value], [
            '=SUM(1,2)', '+123', '-123', '@SUM(A1)',
            "\tformula", "\rformula", "\nformula", '  =SUM(1,2)',
            " \t+123",
        ]);
    }

    #[DataProvider('ordinaryCells')]
    public function test_ordinary_values_are_preserved(mixed $value, string $expected): void
    {
        $this->assertSame($expected, Csv::escape($value));
    }

    public static function ordinaryCells(): array
    {
        return [[null, ''], ['', ''], [0, '0'], [150000, '150000'],
            ['Karyawan Contoh', 'Karyawan Contoh'], ['001234', '001234'],
            ['  Nama', '  Nama'], ['teks, "kutip"', 'teks, "kutip"']];
    }
}
