<?php

namespace Tests\Unit;

use App\Enums\Polarity;
use App\Models\Kpi;
use App\Services\KpiScoringService;
use Tests\TestCase;

class KpiScoringServiceTest extends TestCase
{
    private KpiScoringService $scoring;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scoring = new KpiScoringService;
    }

    public function test_achievement_for_max_polarity(): void
    {
        $this->assertEqualsWithDelta(1.1, $this->scoring->achievement($this->kpi('max'), 100, 110), 0.0001);
        $this->assertEqualsWithDelta(0.9, $this->scoring->achievement($this->kpi('max'), 100, 90), 0.0001);
    }

    public function test_achievement_for_min_polarity(): void
    {
        $this->assertEqualsWithDelta(1.25, $this->scoring->achievement($this->kpi('min'), 2, 1.6), 0.0001);
        $this->assertEqualsWithDelta(0.8, $this->scoring->achievement($this->kpi('min'), 2, 2.5), 0.0001);
    }

    public function test_achievement_for_stabilize_polarity(): void
    {
        $this->assertEqualsWithDelta(1.0, $this->scoring->achievement($this->kpi('stabilize'), 7, 7), 0.0001);
        $this->assertEqualsWithDelta(0.9, $this->scoring->achievement($this->kpi('stabilize'), 7, 7.7), 0.0001);
        $this->assertEqualsWithDelta(0.8, $this->scoring->achievement($this->kpi('stabilize'), 7, 5.6), 0.0001);
    }

    public function test_score_is_capped(): void
    {
        $kpi = $this->kpi('max', weight: 50, cap: 120);

        // 150% achievement, cap 120% -> 50 x 1.2 = 60
        $this->assertEqualsWithDelta(60.0, $this->scoring->score($kpi, 1.5), 0.0001);
        $this->assertEqualsWithDelta(25.0, $this->scoring->score($kpi, 0.5), 0.0001);
        $this->assertNull($this->scoring->score($kpi, null));
    }

    public function test_grade_thresholds(): void
    {
        $this->assertSame('A', $this->scoring->grade(100)['label']);
        $this->assertSame('B', $this->scoring->grade(92)['label']);
        $this->assertSame('C', $this->scoring->grade(85)['label']);
        $this->assertSame('D', $this->scoring->grade(75)['label']);
        $this->assertSame('E', $this->scoring->grade(60)['label']);
    }

    public function test_missing_actual_returns_null_achievement(): void
    {
        $this->assertNull($this->scoring->achievement($this->kpi('max'), 100, null));
        $this->assertNull($this->scoring->achievement($this->kpi('max'), null, 100));
    }

    private function kpi(string $polarity, float $weight = 25, float $cap = 120): Kpi
    {
        return new Kpi([
            'polarity' => Polarity::from($polarity),
            'weight' => $weight,
            'cap_percent' => $cap,
        ]);
    }
}
