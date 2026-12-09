<?php

namespace Database\Seeders;

use App\Enums\ActualStatus;
use App\Enums\PeriodStatus;
use App\Enums\Role;
use App\Models\IntegrationSource;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(20261204);

        $kpis = Kpi::with('department')->where('is_active', true)->get();
        $staffByDept = User::where('role', Role::Staff)->get()->keyBy('department_id');
        $headByDept = User::where('role', Role::DepartmentHead)->get()->keyBy('department_id');

        foreach (range(5, 0) as $monthsAgo) {
            $date = CarbonImmutable::now()->startOfMonth()->subMonths($monthsAgo);

            $period = KpiPeriod::updateOrCreate(
                ['year' => $date->year, 'month' => $date->month],
                ['status' => match (true) {
                    $monthsAgo === 0 => PeriodStatus::Open,
                    $monthsAgo === 1 => PeriodStatus::Closed,
                    default => PeriodStatus::Locked,
                }],
            );

            foreach ($kpis as $kpi) {
                $target = (float) $kpi->default_target;

                KpiTarget::updateOrCreate(
                    ['kpi_id' => $kpi->id, 'kpi_period_id' => $period->id],
                    ['target_value' => $target],
                );

                $status = $this->statusFor($monthsAgo, $kpi);

                if ($status === null) {
                    continue;
                }

                $value = $this->actualValue($kpi, $target);

                $staff = $staffByDept->get($kpi->department_id);
                $head = $headByDept->get($kpi->department_id);

                KpiActual::updateOrCreate(
                    ['kpi_id' => $kpi->id, 'kpi_period_id' => $period->id],
                    [
                        'actual_value' => $value,
                        'note' => $this->noteFor($kpi, $value, $status),
                        'source' => in_array($kpi->data_source, ['erp', 'machine', 'api'], true) ? $kpi->data_source : 'manual',
                        'status' => $status,
                        'submitted_by' => $status === ActualStatus::Draft ? null : $staff?->id,
                        'submitted_at' => $status === ActualStatus::Draft ? null : $date->copy()->addDays(2),
                        'reviewed_by' => in_array($status, [ActualStatus::Approved, ActualStatus::Rejected], true) ? $head?->id : null,
                        'reviewed_at' => in_array($status, [ActualStatus::Approved, ActualStatus::Rejected], true) ? $date->copy()->addDays(4) : null,
                        'review_note' => $status === ActualStatus::Rejected ? 'Mohon lengkapi bukti pendukung (data mentah) sebelum diajukan ulang.' : null,
                    ],
                );
            }
        }

        IntegrationSource::updateOrCreate(
            ['name' => 'MES Plating Line'],
            [
                'type' => 'machine',
                'base_url' => 'http://mes-plating.local/api',
                'auth_type' => 'bearer',
                'mapping' => [
                    'energy' => 'ENG-03',
                    'chemical_consumption' => 'PRD-06',
                    'line_productivity' => 'PRD-07',
                ],
                'is_active' => true,
            ],
        );

        IntegrationSource::updateOrCreate(
            ['name' => config('erp.source_name', 'ERP EPINDO (project_epindo)')],
            [
                'type' => 'erp',
                'base_url' => config('erp.driver') === 'api'
                    ? config('erp.api.base_url')
                    : config('database.connections.'.config('erp.connection').'.host'),
                'auth_type' => config('erp.driver') === 'api' ? 'api_key' : 'none',
                'mapping' => [
                    'driver' => config('erp.driver', 'api'),
                    'connection' => config('erp.connection'),
                    'database' => config('database.connections.'.config('erp.connection').'.database'),
                    'api_endpoint' => config('erp.api.base_url'),
                    'mode' => 'read-only',
                ],
                'is_active' => true,
            ],
        );
    }

    private function statusFor(int $monthsAgo, Kpi $kpi): ?ActualStatus
    {
        $roll = mt_rand(1, 100);

        if ($monthsAgo >= 2) {
            return ActualStatus::Approved;
        }

        if ($monthsAgo === 1) {
            return match (true) {
                $roll <= 85 => ActualStatus::Approved,
                $roll <= 95 => ActualStatus::Submitted,
                default => ActualStatus::Rejected,
            };
        }

        // Periode berjalan: campuran agar dashboard menampilkan proses kerja nyata.
        return match (true) {
            $roll <= 30 => ActualStatus::Approved,
            $roll <= 55 => ActualStatus::Submitted,
            $roll <= 90 => ActualStatus::Draft,
            default => null,
        };
    }

    private function actualValue(Kpi $kpi, float $target): float
    {
        $factor = 0.82 + (mt_rand(0, 1000) / 1000) * 0.36; // 0.82 - 1.18

        $value = match ($kpi->polarity->value) {
            'min' => $target == 0.0
                ? (mt_rand(1, 100) <= 80 ? 0.0 : (float) mt_rand(1, 2))
                : $target / $factor,
            'stabilize' => $target + ((mt_rand(0, 1000) / 1000) - 0.5) * 0.8,
            default => $target * $factor,
        };

        $abs = abs($target);
        $decimals = $abs >= 1000 ? 0 : ($abs >= 100 ? 1 : 2);

        return round(max(0, $value), $decimals);
    }

    private function noteFor(Kpi $kpi, float $value, ActualStatus $status): ?string
    {
        if ($kpi->data_source !== 'manual') {
            return 'Tersinkron otomatis dari '.strtoupper($kpi->data_source).'.';
        }

        return $status === ActualStatus::Rejected
            ? 'Data awal, menunggu verifikasi ulang.'
            : null;
    }
}
