@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <div class="row">
        <!-- Left: Sales & Forecast Cards -->
<a href="{{ route('karyawan.table') }}"
   class="btn btn-primary mb-3">
    <i class="fas fa-table"></i> Lihat Tabel Karyawan
</a>

<!-- Left: Sales & Forecast Cards -->
        <div class="col-xl-6 col-lg-6 col-md-6 mb-4">
            <div class="card bg-primary text-white mb-3">
                <div class="card-header">Target Sales Bulan Ini</div>
                <div class="card-body">
                    <h5 class="card-title">{{ $monthlyTarget }}</h5>
                    <p class="card-text text-small">Target penjualan periode ini (Rp)</p>
                </div>
            </div>
        </div>

        <div class="col-xl-6 col-lg-6 col-md-6 mb-4">
            <div class="card bg-success text-white mb-3">
                <div class="card-header">Realisasi Sales</div>
                <div class="card-body">
                    <h5 class="card-title">{{ $actualSalesRp }}</h5>
                    <p class="card-text text-small">Realisasi penjualan bulan ini (Rp)</p>
                </div>
            </div>
        </div>

        <div class="col-xl-6 col-lg-6 col-md-6 mb-4">
            <div class="card bg-info text-white mb-3">
                <div class="card-header">Persentase Achievement</div>
                <div class="card-body">
                    <h5 class="card-title">{{ $actualSalesPct }}%</h5>
                    <p class="card-text text-small">% achievement terhadap target</p>
                </div>
            </div>
        </div>

        <div class="col-xl-6 col-lg-6 col-md-6 mb-4">
            <div class="card bg-warning text-white mb-3">
                <div class="card-header">Rata-rata Forecast Customer</div>
                <div class="card-body">
                    <h5 class="card-title">{{ $avgForecast }}%</h5>
                    <p class="card-text text-small">Rata-rata persentase forecast per customer</p>
                </div>
            </div>
        </div>

        <div class="col-xl-6 col-lg-6 col-md-6 mb-4">
            <div class="card bg-success text-white mb-3">
                <div class="card-header">Customer Lunas (>= 90%)</div>
                <div class="card-body">
                    <h5 class="card-title">{{ $customersLunas }}</h5>
                    <p class="card-text text-small">Customer dengan performa forecast baik</p>
                </div>
            </div>
        </div>

        <div class="col-xl-6 col-lg-6 col-md-6 mb-4">
            <div class="card bg-danger text-white mb-3">
                <div class="card-header">Customer Risiko (< 75%)</div>
                <div class="card-body">
                    <h5 class="card-title">{{ $customersRisiko }}</h5>
                    <p class="card-text text-small">Customer butuh perhatian khusus</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Right: Financial Performance Cards -->
    <div class="row">
        <div class="col-xl-4 col-lg-4 col-md-6 mb-4">
            <div class="card bg-success text-white mb-3">
                <div class="card-header">Net Financial Performance</div>
                <div class="card-body">
                    <h5 class="card-title text-bold">{{ $totalNetFinancial > 0 ? '+' : '' }}${{ $totalNetFinancial }}</h5>
                    <p class="card-text text-small">Sales Total - Costs Total</p>
                </div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6 mb-4">
            <div class="card bg-info text-white mb-3">
                <div class="card-header">Total Target Keuangan</div>
                <div class="card-body">
                    <h5 class="card-title">{{ $totalTargetFinancial }}</h5>
                    <p class="card-text text-small">Total target penjualan divisi</p>
                </div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6 mb-4">
            <div class="card bg-warning text-white mb-3">
                <div class="card-header">Total Biaya Operasional</div>
                <div class="card-body">
                    <h5 class="card-title">{{ $totalCostFinancial }}</h5>
                    <p class="card-text text-small">Total biaya per divisi</p>
                </div>
            </div>
        </div>
    </div>

    <!-- PM Completion Card -->
    <div class="row">
        <div class="col-12 mb-4">
            <div class="card bg-teal text-white mb-3">
                <div class="card-header">KPI MNT-01: PM Completion</div>
                <div class="card-body">
                    <h5 class="card-title">{{ $pmCompletionPct }}%</h5>
                    <p class="card-text text-small">% PM selesai / PM terjadwal x 100</p>
                    <small class="text-opacity-50">Target: {{ $pmTargetValue }}% PM terjadwal</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Net Financial per Division Table -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Rincian Net Financial per Divisi</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table mb-0 font-small">
                            <thead>
                                <tr>
                                    <th style="width:30%">Divisi</th>
                                    <th style="width:15%">Target Bulan</th>
                                    <th style="width:15%">Realisasi</th>
                                    <th style="width:15%">Biaya</th>
                                    <th style="width:15%">Net</th>
                                    <th style="width:15%">Persen</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($netFinancialData as $div)
                                <tr>
                                    <td>{{ $div['name'] }}</td>
                                    <td>{{ number_format($div['target'], 0, ',', '.') }}</td>
                                    <td>{{ number_format($div['actual'], 0, ',', '.') }}</td>
                                    <td>{{ number_format($div['cost'], 0, ',', '.') }}</td>
                                    <td{{ $div['net'] >= 0 ? ' class="text-success"' : ' class="text-danger"' }}>{{ number_format($div['net'], 0, ',', '.') }}</td>
                                    <td>{{ $div['pct'] }}%</td>
                                </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td><strong>Total</strong></td>
                                    <td><strong>{{ $totalTargetFinancial }}</strong></td>
                                    <td><strong>{{ $totalActualFinancial }}</strong></td>
                                    <td><strong>{{ $totalCostFinancial }}</strong></td>
                                    <td><strong{{ $totalNetFinancial >= 0 ? ' class="text-success"' : ' class="text-danger"' }}>{{ $totalNetFinancial }}</strong></td>
                                    <td><strong>--</strong></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
{{-- DataTables --}}
<script src="{{ asset('assets/vendor/datatables/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('assets/vendor/datatables/dataTables.bootstrap4.min.js') }}"></script>
<script>
    $(document).ready(function() {
        // Initialize DataTables jika ada tabel dengan class dataTable
        $('.dataTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.25/i18n/Indonesian.json"
            }
        });
    });
</script>
@endsection