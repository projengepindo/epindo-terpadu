@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-12">
            <div class="card card-outline card-info">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-fw fa-user-tie"></i>
                        Detail Customer: {{ $customer->cus_name }}
                    </h3>
                    <a href="{{ route('marketing.customer.index') }}"
                       class="btn btn-sm btn-secondary float-right">
                        <i class="fas fa-arrow-left"></i> Kembali
                    </a>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <p><strong>Kode Customer:</strong> {{ $customer->cus_code }}</p>
                            <p><strong>Nama Customer:</strong> {{ $customer->cus_name }}</p>
                            <p><strong>Contact Person:</strong> {{ $customer->contactperson }}</p>
                            <p><strong>Telepon:</strong> {{ $customer->phone1 }}</p>
                            <p><strong>Email:</strong> {{ $customer->email }}</p>
                            <p><strong>Tipe Partner:</strong> {{ $customer->tipe_partner ?: '1' }}</p>
                            <p><strong>Status:</strong> @if($customer->flag_active == 1) Aktif @else Non-Aktif @endif</p>
                        </div>
                        <div class="col-md-4">
                            <p><strong>Total Part:</strong> {{ $parts }} part</p>
                            <p><strong>Total Forecast:</strong> @if($forecast)
                                                                {{ number_format($forecast->pencapaian_foecast_persentase, 2) }}%
                                                            @else
                                                                Belum ada forecast
                                                            @endif</p>
                            <p><strong>Tercreated:</strong> {{ $customer->created_at ? \Illuminate\Support\Carbon::parse($customer->created_at)->format('d/m/Y H:i') : '-' }}</p>
                        </div>
                        <div class="col-md-4">
                            <h4>Riwayat Forecast</h4>
                            <p class="text-slate-500">
                                @if($forecast)
                                    Forecast terakhir: {{ number_format($forecast->pencapaian_foecast_persentase, 2) }}% (
                                    @if($forecast->pencapaian_foecast_persentase >= 90)Lunas
                                    @elseif($forecast->pencapaian_foecast_persentase >= 75)Perlu Payung
                                    @else) Risiko @endif
                                    )
                                    @else
                                    Belum ada data forecast untuk customer ini
                                    @endif
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection