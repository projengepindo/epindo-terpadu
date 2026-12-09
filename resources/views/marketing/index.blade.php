<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>EPINDO - Modul Marketing</title>

    <!-- Bootstrap Core CSS -->
    <link href="{{ asset('assets/css/bootstrap.min.css') }}" rel="stylesheet">
    <!-- MetisMenu CSS -->
    <link href="{{ asset('assets/vendor/fontawesome-free/css/fontawesome.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/vendor/fontawesome-free/css/fontawesome.css') }}" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="{{ asset('assets/css/sb-admin-2.min.css') }}" rel="stylesheet">
    <!-- DataTables CSS -->
    <link href="{{ asset('assets/vendor/datatables/dataTables.bootstrap4.css') }}" rel="stylesheet">
</head>
<body>

<div id="wrapper">

    <!-- Sidebar -->
    <ul class="navbar-nav sidebar sidebar-dark accordion" id="accordionSidebar">

        <!-- Sidebar - Brand -->
        <a class="sidebar-brand d-flex align-items-center justify-content-center" href="{{ route('marketing.index') }}">
            <div class="sidebar-brand-text mx-3">EPINDO Marketing</div>
        </a>

        <!-- Divider -->
        <hr class="sidebar-divider my-0">

        <!-- Nav Item - Dashboard -->
        <li class="nav-item active">
            <a class="nav-link" href="{{ route('marketing.index') }}">
                <i class="fas fa-fw fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
        </li>

        <!-- Nav Item - Master Customer -->
        <li class="nav-item">
            <a class="nav-link collapsed" data-toggle="collapse" href="#collapseCustomer" aria-expanded="false" aria-controls="collapseCustomer">
                <i class="fas fa-fw fa-users"></i>
                <span>Master Customer</span>
            </a>
            <div id="collapseCustomer" class="collapse" aria-labelledby="headingCustomer" data-parent="#accordionSidebar">
                <div class="bg-white py-2 collapse-inner rounded">
                    <a class="collapse-item" href="{{ route('marketing.customer.create') }}">Tambah Customer Baru</a>
                    <a class="collapse-item" href="{{ route('marketing.customer.index') }}">Lihat Daftar Customer</a>
                </div>
            </div>
        </li>

        <!-- Nav Item - Forecast Achievement -->
        <li class="nav-item">
            <a class="nav-link collapsed" data-toggle="collapse" href="#collapseForecast" aria-expanded="false" aria-controls="collapseForecast">
                <i class="fas fa-fw fa-chart-line"></i>
                <span>Forecast Achievement</span>
            </a>
            <div id="collapseForecast" class="collapse" aria-labelledby="headingForecast" data-parent="#accordionSidebar">
                <div class="bg-white py-2 collapse-inner rounded">
                    <a class="collapse-item" href="{{ route('marketing.forecast.index') }}">Lihat Forecast per Customer</a>
                    <a class="collapse-item" href="{{ route('marketing.forecast.create') }}">Input Forecast Baru</a>
                </div>
            </div>
        </li>

        <!-- Nav Item - Sales Target -->
        <li class="nav-item">
            <a class="nav-link collapsed" data-toggle="collapse" href="#collapseSales" aria-expanded="false" aria-controls="collapseSales">
                <i class="fas fa-fw fa-percentage"></i>
                <span>Sales Target</span>
            </a>
            <div id="collapseSales" class="collapse" aria-labelledby="headingSales" data-parent="#accordionSidebar">
                <div class="bg-white py-2 collapse-inner rounded">
                    <a class="collapse-item" href="{{ route('sales-target.index') }}">Input Target Penjualan</a>
                    <a class="collapse-item" href="{{ route('sales-target.index') }}">History Target</a>
                </div>
            </div>
        </li>

        <!-- Divider -->
        <hr class="sidebar-divider d-none d-md-block">

        <!-- Nav Item - Utilities (extra) -->
        <li class="nav-item">
            <a class="nav-link collapsed" data-toggle="collapse" href="#collapseUtilities" aria-expanded="false" aria-controls="collapseUtilities">
                <i class="fas fa-fw fa-cog"></i>
                <span>Utilities</span>
            </a>
            <div id="collapseUtilities" class="collapse" aria-labelledby="headingUtilities" data-parent="#accordionSidebar">
                <div class="bg-white py-2 collapse-inner rounded">
                    <a class="collapse-item" href="#">Export Data Customer</a>
                    <a class="collapse-item" href="#">Import Data Customer</a>
                </div>
            </div>
        </li>

        <!-- Divider -->
        <hr class="sidebar-divider">

        <!-- Nav Item - Toggler (Menu Hamburger) -->
        <li class="nav-item">
            <a class="nav-link collapsed border-0 w-100" data-toggle="collapse" data-target="#collapsePages" aria-expanded="false" aria-controls="collapsePages">
                <i class="fas fa-fw fa-folder"></i>
                <span>Laporan</span>
            </a>
            <div id="collapsePages" class="collapse" aria-labelledby="headingPages" data-parent="#accordionSidebar">
                <div class="bg-white py-2 collapse-inner rounded">
                    <a class="collapse-item" href="#">Laporan Kepatuhan Customer</a>
                    <a class="collapse-item" href="#">Laporan Forecast vs Realisasi</a>
                </div>
            </div>
        </li>

    </ul>
    <!-- End of Sidebar -->

    <!-- Page Content -->
    <div id="content-wrapper">

        <div class="container-fluid">

            <!-- Page Heading -->
            <h1 class="mt-4">Dashboard Modul Marketing</h1>

            <!-- Statistik Ringkas -->
            <div class="row">
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card bg-primary text-white mb-3">
                        <div class="card-header">Total Customer</div>
                        <div class="card-body">
                            <h5 class="card-title">{{ $totalCustomers }}</h5>
                            <p class="card-text text-small">Data customer aktif</p>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card bg-success text-white mb-3">
                        <div class="card-header">Customer Aktif</div>
                        <div class="card-body">
                            <h5 class="card-title">{{ $activeCustomers }}</h5>
                            <p class="card-text text-small">Customer dengan flag_active = 1</p>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card bg-info text-white mb-3">
                        <div class="card-header">Forecast Terendah</div>
                        <div class="card-body">
                            <h5 class="card-title">{{ $lowestForecastPercent }}%</h5>
                            <p class="card-text text-small">Customer dengan performa forecast terendah</p>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card bg-warning text-white mb-3">
                        <div class="card-header">Target Sales Bulan Ini</div>
                        <div class="card-body">
                            <h5 class="card-title">{{ number_format($monthlyTarget, 0, ',', '.') }} Rp</h5>
                            <p class="card-text text-small">Target penjualan periode ini</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tabel Master Customer -->
            <div class="card mb-3">
                <div class="card-header">
                    <i class="fas fa-fw fa-table"></i>
                    Master Customer List
                    <a href="{{ route('marketing.customer.create') }}" style="float:right; margin-top: -5px; color: #4e73df;">+ Tambah</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered" id="customerTable" width="100%" cellspacing="0">
                            <thead>
                                <tr>
                                    <th>Kode Customer</th>
                                    <th>Nama Customer</th>
                                    <th>Contact Person</th>
                                    <th>Telepon</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($customers as $c)
                                <tr>
                                    <td>{{ $c['cus_code'] }}</td>
                                    <td>{{ $c['cus_name'] }}</td>
                                    <td>{{ $c['contactperson'] }}</td>
                                    <td>{{ $c['phone1'] }}</td>
                                    <td>{{ $c['email'] }}</td>
                                    <td>
                                        @if($c['flag_active'] == 1)
                                            <span class="badge badge-success">Aktif</span>
                                        @else
                                            <span class="badge badge-danger">Non-Aktif</span>
                                        @endif
                                    </td>
                                    <td>
                                        <a href="{{ route('marketing.customer.show', $c['cus_id']) }}"
                                           class="btn btn-sm btn-info">Detail</a>
                                        <a href="{{ route('marketing.customer.edit', $c['cus_id']) }}"
                                           class="btn btn-sm btn-warning">Edit</a>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Tabel Forecast Achievement -->
            <div class="card mt-4">
                <div class="card-header">
                    <i class="fas fa-fw fa-chart-line"></i>
                    Forecast Achievement per Customer
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered" id="forecastTable" width="100%" cellspacing="0">
                            <thead>
                                <tr>
                                    <th>Kode Customer</th>
                                    <th>Nama Customer</th>
                                    <th>Persentase Forecast</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($forecasts as $f)
                                <tr>
                                    <td>{{ $f['cus_code'] }}</td>
                                    <td>{{ $f['cus_name'] }}</td>
                                    <td>
                                        <strong>{{ number_format($f['pencapaian_foecast_persentase'], 2, ',', '.') }}%</strong>
                                    </td>
                                    <td>
                                        @if($f['pencapaian_foecast_persentase'] >= 90)
                                            <span class="badge badge-success">Lunas</span>
                                        @elseif($f['pencapaian_foecast_persentase'] >= 75)
                                            <span class="badge badge-warning">Perlu Payung</span>
                                        @else
                                            <span class="badge badge-danger">Risiko</span>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Recent Customer Activities -->
            <div class="card mt-4">
                <div class="card-header">
                    <i class="fas fa-fw fa-history"></i>
                    Aktivitas Customer Terbaru
                </div>
                <div class="card-body">
                    @if($recentActivities->isNotEmpty())
                        <div class="table-responsive">
                            <table class="table table-sm">
                                @foreach($recentActivities as $activity)
                                <tr>
                                    <td class="font-small">
                                        {{ $activity['type'] }} -
                                        <strong>{{ $activity['customer_name'] }}</strong>
                                        <span class="text-slate-500">({{ $activity['date'] }})</span>
                                    </td>
                                </tr>
                                @endforeach
                            </table>
                        </div>
                    @else
                        <div class="alert alert-info">Tidak ada aktivitas customer terbaru</div>
                    @endif
                </div>
            </div>

        </div>
        <!-- /.container-fluid -->

    </div>
    <!-- /.page-content -->

</div>
<!-- /#wrapper -->

<!-- Bootstrap Core JS -->
<script src="{{ asset('assets/vendor/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('assets/vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<!-- DataTables JS -->
<script src="{{ asset('assets/vendor/datatables/jquery.dataTables.js') }}"></script>
<script src="{{ asset('assets/vendor/datatables/dataTables.bootstrap4.js') }}"></script>

<script>
    $(document).ready(function() {
        $('#customerTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.25/i18n/Indonesian.json"
            }
        });

        $('#forecastTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.25/i18n/Indonesian.json"
            }
        });
    });
</script>

</body>
</html>