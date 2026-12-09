@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <div class="card card-outline card-success">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-fw fa-chart-line"></i>
                        Forecast Achievement per Customer
                    </h3>
                    <a href="{{ route('marketing.forecast.create') }}"
                       class="btn btn-sm btn-success float-right">
                        <i class="fas fa-plus"></i> Input Forecast
                    </a>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-bordered table-hover" id="forecastDataTable">
                        <thead>
                            <tr>
                                <th>Kode Customer</th>
                                <th>Nama Customer</th>
                                <th>Persentase Forecast</th>
                                <th>Status</th>
                                <th>Tanggal Input</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($forecasts as $f)
                            <tr>
                                <td>{{ $f->cus_code }}</td>
                                <td>{{ $f->cus_name }}</td>
                                <td>
                                    <strong>{{ number_format($f->pencapaian_foecast_persentase, 2, ',', '.') }}%</strong>
                                </td>
                                <td>
                                    @if($f->pencapaian_foecast_persentase >= 90)
                                        <span class="badge badge-success">Lunas</span>
                                    @elseif($f->pencapaian_foecast_persentase >= 75)
                                        <span class="badge badge-warning">Perlu Payung</span>
                                    @else
                                        <span class="badge badge-danger">Risiko</span>
                                    @endif
                                </td>
                                <td>{{ $f->created_at ? \Illuminate\Support\Carbon::parse($f->created_at)->format('d/m Y') : '-' }}</td>
                                <td>
                                    <a href="#"
                                       class="btn btn-sm btn-info"
                                       onclick="showForecastDetail({{ $f->id }})">
                                        Detail
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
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
        $('#forecastDataTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.25/i18n/Indonesian.json"
            }
        });

        // Fungsi show detail forecast (mock)
        window.showForecastDetail = function(id) {
            alert('Menampilkan detail forecast ID: ' + id);
        };
    });
</script>
@endsection