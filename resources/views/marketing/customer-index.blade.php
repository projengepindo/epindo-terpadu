@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-fw fa-users"></i>
                        Daftar Customer
                    </h3>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-bordered table-hover" id="customerDataTable">
                        <thead>
                            <tr>
                                <th>Kode Customer</th>
                                <th>Nama Customer</th>
                                <th>Contact Person</th>
                                <th>Telepon</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Part Terkait</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($customers as $c)
                            <tr>
                                <td>{{ $c->cus_code }}</td>
                                <td>{{ $c->cus_name }}</td>
                                <td>{{ $c->contactperson }}</td>
                                <td>{{ $c->phone1 }}</td>
                                <td>{{ $c->email }}</td>
                                <td>
                                    @if($c->flag_active == 1)
                                        <span class="badge badge-success">Aktif</span>
                                    @else
                                        <span class="badge badge-danger">Non-Aktif</span>
                                    @endif
                                </td>
                                <td>
                                    @if(isset($partCounts[$c->cus_id]))
                                        {{ $partCounts[$c->cus_id] }} part
                                    @else
                                        0 part
                                    @endif
                                </td>
                                <td>
                                    <a href="{{ route('marketing.customer.show', $c->cus_id) }}"
                                       class="btn btn-sm btn-info">Detail</a>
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
        $('#customerDataTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.25/i18n/Indonesian.json"
            }
        });
    });
</script>
@endsection