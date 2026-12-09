<?php

namespace Tests\Unit;

use App\Models\ProductionLine;
use PHPUnit\Framework\TestCase;

class ProductionLineErpMappingTest extends TestCase
{
    public function test_phc1_is_normalized_to_phc(): void
    {
        $this->assertSame('PHC', ProductionLine::normalizeErpCode('phc1'));
        $this->assertSame('PHC', ProductionLine::normalizeErpCode(' PHC1 '));
        $this->assertSame('PZ6', ProductionLine::normalizeErpCode('PZ6'));
        $this->assertNull(ProductionLine::normalizeErpCode('   '));
        $this->assertNull(ProductionLine::normalizeErpCode(null));
    }

    public function test_line_exposes_all_erp_aliases(): void
    {
        $line = new ProductionLine([
            'code' => 'PHC',
            'erp_code' => 'PHC1',
            'erp_aliases' => ['PHC', 'PHC1'],
        ]);

        $this->assertSame(['PHC1', 'PHC'], $line->erpLineCodes());

        $linePhc = new ProductionLine([
            'code' => 'PZ6',
            'erp_code' => 'PZ6',
            'erp_aliases' => ['PZ6'],
        ]);

        $this->assertSame(['PZ6'], $linePhc->erpLineCodes());
    }
}
