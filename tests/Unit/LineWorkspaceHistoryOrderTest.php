<?php

namespace Tests\Unit;

use App\Services\LineWorkspaceService;
use PHPUnit\Framework\TestCase;

class LineWorkspaceHistoryOrderTest extends TestCase
{
    /**
     * @return array<int, array{month: int, label: string}>
     */
    private function sampleHistory(): array
    {
        $labels = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Ags',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        $rows = [];
        foreach ($labels as $month => $label) {
            $rows[] = ['month' => $month, 'label' => $label];
        }

        return $rows;
    }

    public function test_december_puts_december_first_descending_to_january(): void
    {
        $ordered = LineWorkspaceService::orderHistoryFromMonth($this->sampleHistory(), 12);

        $this->assertSame(
            [12, 11, 10, 9, 8, 7, 6, 5, 4, 3, 2, 1],
            array_column($ordered, 'month')
        );
    }

    public function test_mid_year_puts_active_month_first_then_prior_desc_then_upcoming_asc(): void
    {
        $ordered = LineWorkspaceService::orderHistoryFromMonth($this->sampleHistory(), 5);

        $this->assertSame(
            [5, 4, 3, 2, 1, 6, 7, 8, 9, 10, 11, 12],
            array_column($ordered, 'month')
        );
    }

    public function test_january_keeps_january_first_followed_by_rest_of_year(): void
    {
        $ordered = LineWorkspaceService::orderHistoryFromMonth($this->sampleHistory(), 1);

        $this->assertSame(
            [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
            array_column($ordered, 'month')
        );
    }

    public function test_out_of_range_month_is_clamped(): void
    {
        $orderedHigh = LineWorkspaceService::orderHistoryFromMonth($this->sampleHistory(), 99);
        $orderedLow = LineWorkspaceService::orderHistoryFromMonth($this->sampleHistory(), 0);

        $this->assertSame(12, $orderedHigh[0]['month']);
        $this->assertSame(1, $orderedLow[0]['month']);
    }
}
