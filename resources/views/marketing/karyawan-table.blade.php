@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-fw fa-users"></i>
                        Tabel Karyawan Aktif EPINDO
                    </h3>
                    <a href="{{ route('marketing.index') }}"
                       class="btn btn-sm btn-secondary float-right">
                        <i class="fas fa-arrow-left"></i> Kembali ke Dashboard
                    </a>
                </div>
                <div class="card-body">
                    <p><strong>Total Karyawan Aktif:</strong> <?php echo e($total ?? 0); ?> orang (dari 190 total aktif dengan divisi terisi)</p>

                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>NIK</th>
                                <th>Nama Karyawan</th>
                                <th>Divisi</th>
                                <th>Status</th>
                                <th>Tgl Bergabung</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; ?>
                            <?php foreach($rows as $r): ?>
                            <tr>
                                <td><?php echo e($no); ?></td>
                                <td><?php echo e($r['nik']); ?></td>
                                <td><?php echo e($r['nama']); ?></td>
                                <td><?php echo e($r['divisi']); ?></td>
                                <td>
                                    <?php if($r['status'] == 'TETAP'): ?>
                                        <span style="color: green; font-weight: bold;">TETAP</span>
                                    <?php elseif($r['status'] == 'KONTRAK'): ?>
                                        <span style="color: blue; font-weight: bold;">KONTRAK</span>
                                    <?php else: ?>
                                        <?php echo e($r['status']); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo e($r['waktu_bergabung']); ?></td>
                            </tr>
                            <?php $no++; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="{{ asset('assets/vendor/datatables/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('assets/vendor/datatables/dataTables.bootstrap4.min.js') }}"></script>
<script>
    $(document).ready(function() {
        $('.dataTable').DataTable({
            "language": {
                "url": "//cdn.datatables.net/plug-ins/1.10.25/i18n/Indonesian.json"
            }
        });
    });
</script>
@endsection