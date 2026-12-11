<?php

namespace Tests\Unit;

use App\Exports\GenericReportExport;
use Tests\TestCase;

class ExcelExportSanitizeTest extends TestCase
{
    public function test_formula_prefixes_are_neutralized(): void
    {
        $this->assertSame("'=2+3", excel_export_cell('=2+3'));
        $this->assertSame("'+10", excel_export_cell('+10'));
        $this->assertSame("'-1", excel_export_cell('-1'));
        $this->assertSame("'@sum", excel_export_cell('@sum'));
        $this->assertSame('Normal name', excel_export_cell('Normal name'));
    }

    public function test_generic_report_export_sanitizes_rows(): void
    {
        $export = new GenericReportExport(
            [['=cmd'], ['safe']],
            ['A'],
            'Test',
            'Org',
        );

        $rows = $export->collection()->all();
        $this->assertSame(["'=cmd"], $rows[0]);
        $this->assertSame(['safe'], $rows[1]);
    }
}