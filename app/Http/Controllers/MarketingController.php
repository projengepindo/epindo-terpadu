<?php

namespace App\Http\Controllers;

use App\Models\Kpi;
use App\Models\KpiActual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Controller untuk Modul Marketing EPINDO.
 *
 * Menyediakan fitur:
 * - Dashboard marketing dengan statistik ringkas
 * - Master Data Customer (CRUD)
 * - Forecast Achievement per Customer
 * - Integrasi dengan KPI MNT-01
 * - CSO Dashboard: Performa Perusahaan (Sales vs Cost)
 *
 * Catatan koneksi:
 * - Tabel customer/forecast/part milik ERP ada di koneksi `epindo_master`.
 * - Tabel KPI & department milik aplikasi ini ada di koneksi default (sqlite).
 */
class MarketingController extends Controller
{
    /**
     * Koneksi ERP read-only untuk data marketing.
     */
    private function erp()
    {
        return DB::connection('epindo_master');
    }

    /**
     * Menampilkan halaman dashboard modul marketing.
     *
     * @return View
     */
    public function index()
    {
        // Statistik customer aktif (ERP)
        $totalCustomers = $this->erp()->table('mstcustomer')
            ->where('flag_active', 1)
            ->count();

        $activeCustomers = $totalCustomers;

        // Forecast achievement terendah untuk customer aktif (ERP)
        $lowestForecast = $this->erp()->table('customer_pencapaian_forecast_terendah as f')
            ->join('mstcustomer as c', 'c.cus_id', '=', 'f.cus_id')
            ->where('c.flag_active', 1)
            ->min('f.pencapaian_foecast_persentase') ?? 0;

        // Target sales bulanan perusahaan dari department (annual / 12)
        $annualTarget = DB::table('departments')
            ->where('is_active', 1)
            ->sum('sales_target_annual') ?? 0;
        $monthlyTarget = $annualTarget > 0 ? $annualTarget / 12 : 0;

        // Daftar customer aktif (ERP) untuk tabel ringkas
        $customers = $this->erp()->table('mstcustomer')
            ->select('cus_id', 'cus_code', 'cus_name', 'contactperson', 'phone1', 'email', 'flag_active')
            ->where('flag_active', 1)
            ->orderBy('cus_name')
            ->limit(50)
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        // Forecast achievement terendah per customer aktif (ERP)
        $forecasts = $this->erp()->table('customer_pencapaian_forecast_terendah as f')
            ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'f.cus_id')
            ->where('c.flag_active', 1)
            ->orderBy('f.pencapaian_foecast_persentase', 'asc')
            ->limit(50)
            ->get(['f.cus_code', 'f.cus_name', 'f.pencapaian_foecast_persentase'])
            ->map(fn ($r) => (array) $r)
            ->all();

        $recentActivities = $this->getRecentActivities();

        return view('marketing.index', [
            'totalCustomers' => $totalCustomers,
            'activeCustomers' => $activeCustomers,
            'lowestForecastPercent' => number_format((float) $lowestForecast, 2),
            'monthlyTarget' => (float) $monthlyTarget,
            'customers' => $customers,
            'forecasts' => $forecasts,
            'recentActivities' => $recentActivities,
        ]);
    }

    /**
     * Menampilkan daftar customer (index).
     *
     * @return View
     */
    public function customerIndex()
    {
        $customers = $this->erp()->table('mstcustomer')
            ->select('cus_id', 'cus_code', 'cus_name', 'contactperson', 'phone1', 'email', 'flag_active')
            ->where('flag_active', 1)
            ->orderBy('cus_name')
            ->get();

        $partCounts = $this->erp()->table('part_all')
            ->select('cus_id', DB::raw('COUNT(*) as total'))
            ->groupBy('cus_id')
            ->pluck('total', 'cus_id');

        return view('marketing.customer-index', compact('customers', 'partCounts'));
    }

    /**
     * Menampilkan form create customer.
     *
     * @return View
     */
    public function customerCreate()
    {
        return view('marketing.customer-form', ['customer' => null]);
    }

    /**
     * Menyimpan customer baru.
     *
     * @return RedirectResponse
     */
    public function customerStore(Request $request)
    {
        $validated = $request->validate([
            'cus_code' => ['required', 'string', 'max:10', Rule::unique('epindo_master.mstcustomer', 'cus_code')],
            'cus_name' => 'required|string|max:60',
            'contactperson' => 'required|string|max:60',
            'phone1' => 'required|string|max:22',
            'email' => 'required|string|email|max:22',
            'tipe_partner' => 'nullable|integer',
            'flag_active' => 'nullable|integer',
        ]);

        try {
            $this->erp()->table('mstcustomer')->insert([
                'cus_code' => $validated['cus_code'],
                'cus_name' => $validated['cus_name'],
                'contactperson' => $validated['contactperson'],
                'phone1' => $validated['phone1'],
                'email' => $validated['email'],
                'tipe_partner' => $validated['tipe_partner'] ?? 1,
                'flag_active' => $validated['flag_active'] ?? 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Gagal menambah customer: koneksi ERP bersifat read-only ('.$e->getMessage().').');
        }

        return redirect()->route('marketing.customer.index')->with('success', 'Customer berhasil ditambahkan.');
    }

    /**
     * Menampilkan detail customer.
     *
     * @param  int  $id
     * @return View
     */
    public function customerShow($id)
    {
        $customer = $this->erp()->table('mstcustomer')
            ->where('cus_id', $id)
            ->first();

        // Jumlah part customer (ERP)
        $parts = $this->erp()->table('part_all')
            ->where('cus_id', $id)
            ->count();

        // Forecast achievement customer (ERP)
        $forecast = $this->erp()->table('customer_pencapaian_forecast_terendah')
            ->where('cus_id', $id)
            ->orderByDesc('id')
            ->first();

        return view('marketing.customer-show', compact('customer', 'parts', 'forecast'));
    }

    /**
     * Menampilkan form edit customer.
     *
     * @param  int  $id
     * @return View
     */
    public function customerEdit($id)
    {
        $customer = $this->erp()->table('mstcustomer')
            ->where('cus_id', $id)
            ->first();

        return view('marketing.customer-form', compact('customer'));
    }

    /**
     * Memperbarui customer.
     *
     * @param  int  $id
     * @return RedirectResponse
     */
    public function customerUpdate(Request $request, $id)
    {
        $validated = $request->validate([
            'cus_code' => ['required', 'string', 'max:10', Rule::unique('epindo_master.mstcustomer', 'cus_code')->ignore($id, 'cus_id')],
            'cus_name' => 'required|string|max:60',
            'contactperson' => 'required|string|max:60',
            'phone1' => 'required|string|max:22',
            'email' => 'required|string|email|max:22',
            'tipe_partner' => 'nullable|integer',
            'flag_active' => 'nullable|integer',
        ]);

        try {
            $this->erp()->table('mstcustomer')->where('cus_id', $id)->update([
                'cus_code' => $validated['cus_code'],
                'cus_name' => $validated['cus_name'],
                'contactperson' => $validated['contactperson'],
                'phone1' => $validated['phone1'],
                'email' => $validated['email'],
                'tipe_partner' => $validated['tipe_partner'] ?? 1,
                'flag_active' => $validated['flag_active'] ?? 1,
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui customer: koneksi ERP bersifat read-only ('.$e->getMessage().').');
        }

        return redirect()->route('marketing.customer.index')->with('success', 'Customer berhasil diperbarui.');
    }

    /**
     * Menghapus customer.
     *
     * @param  int  $id
     * @return RedirectResponse
     */
    public function customerDestroy($id)
    {
        try {
            $this->erp()->table('mstcustomer')->where('cus_id', $id)->delete();
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal menghapus customer: koneksi ERP bersifat read-only ('.$e->getMessage().').');
        }

        return back()->with('success', 'Customer berhasil dihapus.');
    }

    /**
     * Menampilkan daftar forecast achievement per customer.
     *
     * @return View
     */
    public function forecastIndex()
    {
        $forecasts = $this->erp()->table('customer_pencapaian_forecast_terendah as f')
            ->select('f.*', 'mstcustomer.cus_code', 'mstcustomer.cus_name')
            ->leftJoin('mstcustomer', 'f.cus_id', '=', 'mstcustomer.cus_id')
            ->where('mstcustomer.flag_active', 1)
            ->orderBy('f.pencapaian_foecast_persentase', 'asc')
            ->limit(500)
            ->get();

        return view('marketing.forecast-index', compact('forecasts'));
    }

    /**
     * Menampilkan form create forecast.
     *
     * @return View
     */
    public function forecastCreate()
    {
        $customers = $this->erp()->table('mstcustomer')
            ->where('flag_active', 1)
            ->orderBy('cus_name')
            ->pluck('cus_name', 'cus_id');

        return view('marketing.forecast-form', compact('customers'));
    }

    /**
     * Menyimpan forecast achievement baru.
     *
     * @return RedirectResponse
     */
    public function forecastStore(Request $request)
    {
        $validated = $request->validate([
            'cus_id' => 'required|integer',
            'pencapaian_foecast_persentase' => 'required|numeric|between:0,100',
            'id_laporan_cso' => 'nullable|integer',
            'note' => 'nullable|string|max:255',
        ]);

        $customer = $this->erp()->table('mstcustomer')->where('cus_id', $validated['cus_id'])->first();

        try {
            $this->erp()->table('customer_pencapaian_forecast_terendah')->insert([
                'cus_id' => $validated['cus_id'],
                'cus_code' => $customer->cus_code ?? null,
                'cus_name' => $customer->cus_name ?? null,
                'pencapaian_foecast_persentase' => $validated['pencapaian_foecast_persentase'],
                'id_laporan_cso' => $validated['id_laporan_cso'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Gagal menyimpan forecast: koneksi ERP bersifat read-only ('.$e->getMessage().').');
        }

        return redirect()->route('marketing.forecast.index')->with('success', 'Forecast achievement berhasil disimpan.');
    }

    /**
     * Mendapatkan aktivitas customer terbaru (data sederhana).
     *
     * @return array
     */
    private function getRecentActivities()
    {
        $activities = [];

        try {
            // Customer yang baru ditambah (ERP)
            $newCustomers = $this->erp()->table('mstcustomer')
                ->where('created_at', '>=', now()->subMonth())
                ->orderByDesc('created_at')
                ->limit(5)
                ->get(['cus_name', 'created_at']);

            foreach ($newCustomers as $c) {
                $activities[] = [
                    'type' => 'Customer Baru',
                    'customer_name' => $c->cus_name,
                    'date' => $this->formatDate($c->created_at),
                ];
            }

            // Forecast terbaru (ERP)
            $newForecasts = $this->erp()->table('customer_pencapaian_forecast_terendah')
                ->where('created_at', '>=', now()->subMonth())
                ->orderByDesc('created_at')
                ->limit(5)
                ->get(['cus_name', 'created_at']);

            foreach ($newForecasts as $f) {
                $activities[] = [
                    'type' => 'Forecast Baru',
                    'customer_name' => $f->cus_name,
                    'date' => $this->formatDate($f->created_at),
                ];
            }
        } catch (\Throwable $e) {
            \Log::warning('Marketing: recent activities failed: '.$e->getMessage());
        }

        // Urutkan berdasarkan tanggal terbaru
        usort($activities, fn ($a, $b) => strtotime($b['date']) <=> strtotime($a['date']));

        return collect(array_slice($activities, 0, 5));
    }

    /**
     * Format tanggal dari string/Carbon menjadi d/m Y.
     */
    private function formatDate($value): string
    {
        if (empty($value)) {
            return '-';
        }

        try {
            return Carbon::parse($value)->format('d/m Y');
        } catch (\Throwable $e) {
            return '-';
        }
    }

    /**
     * Menampilkan CSO Dashboard: Performa Perusahaan Sales vs Cost.
     *
     * @return View
     */
    public function csoDashboard()
    {
        // 1. Target sales bulanan perusahaan dari department (annual / 12)
        $annualTarget = DB::table('departments')
            ->where('is_active', 1)
            ->sum('sales_target_annual') ?? 0;
        $monthlyTarget = $annualTarget > 0 ? $annualTarget / 12 : 0;

        // 2. Actual sales dari KPI Actuals MKT-01 (persen achievement)
        $mktKpi = Kpi::where('code', 'MKT-01')->where('is_active', true)->first();
        $actualSalesPct = 0;
        if ($mktKpi) {
            $actualSalesPct = (float) (KpiActual::where('kpi_id', $mktKpi->id)
                ->orderByDesc('kpi_period_id')
                ->value('actual_value') ?? 0);
        }
        $actualSalesRp = $monthlyTarget > 0 ? round($monthlyTarget * ($actualSalesPct / 100)) : 0;

        // 3. Forecast Achievement Overview (ERP)
        $totalCustomers = $this->erp()->table('mstcustomer')
            ->where('flag_active', 1)
            ->count();

        $avgForecast = (float) ($this->erp()->table('customer_pencapaian_forecast_terendah as f')
            ->join('mstcustomer as c', 'c.cus_id', '=', 'f.cus_id')
            ->where('c.flag_active', 1)
            ->avg('f.pencapaian_foecast_persentase') ?? 0);

        $customersLunas = $this->erp()->table('customer_pencapaian_forecast_terendah as f')
            ->join('mstcustomer as c', 'c.cus_id', '=', 'f.cus_id')
            ->where('c.flag_active', 1)
            ->where('f.pencapaian_foecast_persentase', '>=', 90)
            ->distinct()
            ->count('f.cus_id');

        $customersRisiko = $this->erp()->table('customer_pencapaian_forecast_terendah as f')
            ->join('mstcustomer as c', 'c.cus_id', '=', 'f.cus_id')
            ->where('c.flag_active', 1)
            ->where('f.pencapaian_foecast_persentase', '<', 75)
            ->distinct()
            ->count('f.cus_id');

        // 4. Preventive Maintenance Completion (KPI MNT-01)
        $pmKpi = Kpi::where('code', 'MNT-01')->where('is_active', true)->first();
        $pmTargetValue = $pmKpi?->default_target ?? 0;
        $pmCompletionPct = $pmKpi
            ? (float) (KpiActual::where('kpi_id', $pmKpi->id)->orderByDesc('kpi_period_id')->value('actual_value') ?? 0)
            : 0;

        // 5. Net Financial Performance per divisi.
        // Biaya operasional per divisi belum tersedia di ERP, sehingga cost = 0 (tidak memakai data dummy).
        $totalCostPlant = 0;

        $departments = DB::table('departments')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->get();

        $netFinancialData = [];
        foreach ($departments as $div) {
            $deptTarget = ((float) ($div->sales_target_annual ?? 0)) / 12;
            $deptActual = $deptTarget > 0 ? round($deptTarget * ($actualSalesPct / 100)) : 0;
            $deptCost = 0;

            $netFinancialData[] = [
                'name' => $div->name ?? 'Divisi '.$div->id,
                'target' => $deptTarget,
                'actual' => $deptActual,
                'cost' => $deptCost,
                'net' => $deptActual - $deptCost,
                'pct' => round($actualSalesPct, 1),
            ];
        }

        $totalNetFinancial = array_sum(array_column($netFinancialData, 'net'));
        $totalTargetFinancial = array_sum(array_column($netFinancialData, 'target'));
        $totalActualFinancial = array_sum(array_column($netFinancialData, 'actual'));
        $totalCostFinancial = array_sum(array_column($netFinancialData, 'cost')) + (float) $totalCostPlant;

        return view('marketing.cso-dashboard', [
            'monthlyTarget' => number_format($monthlyTarget, 0, ',', '.'),
            'actualSalesPct' => number_format($actualSalesPct, 2),
            'actualSalesRp' => number_format($actualSalesRp, 0, ',', '.'),
            'totalCustomers' => $totalCustomers,
            'avgForecast' => number_format($avgForecast, 2),
            'customersLunas' => $customersLunas,
            'customersRisiko' => $customersRisiko,
            'pmCompletionPct' => number_format($pmCompletionPct, 2),
            'pmTargetValue' => number_format($pmTargetValue, 0, ',', '.'),
            'totalNetFinancial' => number_format($totalNetFinancial, 0, ',', '.'),
            'totalTargetFinancial' => number_format($totalTargetFinancial, 0, ',', '.'),
            'totalActualFinancial' => number_format($totalActualFinancial, 0, ',', '.'),
            'totalCostFinancial' => number_format($totalCostFinancial, 0, ',', '.'),
            'netFinancialData' => $netFinancialData,
        ]);
    }

    /**
     * Menampilkan tabel karyawan aktif EPINDO.
     *
     * @return View
     */
    public function karyawanTable()
    {
        $rows = $this->erp()->table('karyawan_all')
            ->select('id', 'nik', 'nama', 'divisi', 'status', 'waktu_bergabung')
            ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
            ->whereNotNull('divisi')
            ->where('divisi', '!=', '')
            ->orderBy('divisi')
            ->orderBy('nama')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        return view('marketing.karyawan-table', [
            'rows' => $rows,
            'total' => count($rows),
        ]);
    }
}
