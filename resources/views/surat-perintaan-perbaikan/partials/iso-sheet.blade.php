@php
    $isPdf = $isPdf ?? false;
    $asset = fn (?string $path) => $isPdf ? $order->publicAssetBase64($path) : $order->publicAssetUrl($path);

    $jobs = $order->jobs->values();
    $spList = $order->spareparts->values();
    $workersMap = $order->workers->keyBy('slot');
@endphp

<table class="iso-table" style="border: 1.5px solid #000;">
    <tr>
        <td style="width: 110px; text-align: center; vertical-align: middle; padding: 5px;">
            <img src="{{ $isPdf ? 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/epindo-logo.png'))) : asset('images/epindo-logo.png') }}" alt="EPINDO" style="width: 52px; height: auto; display: block; margin: 0 auto 2px;">
            <div style="font-weight: bold; font-size: 9px; font-family: Arial, sans-serif; letter-spacing: 0.5px;">EPINDO · ISO 9001</div>
        </td>
        <td style="font-size: 15px; font-weight: bold; text-align: center; vertical-align: middle;" colspan="4">
            SURAT PERMOHONAN PERBAIKAN
        </td>
    </tr>
</table>

<table class="iso-table" style="border-top: none;">
    <tr>
        <td style="width: 49%; padding: 0; border-top: none;">
            <table class="iso-table" style="border: none;">
                <tr>
                    <td colspan="5" style="border-top: none; border-left: none; border-right: none; height: 24px; vertical-align: middle;">
                        <b>Nomor :</b> <span class="iso-sans" style="font-size: 11px; font-weight: bold;">{{ $order->nomor }}</span>
                        <span class="iso-sans" style="float: right; font-size: 9.5px; color: #1E40AF;">Kesanggupan: <b>{{ $sla['target_date']->format('d-m-Y') }}</b></span>
                    </td>
                </tr>
                <tr>
                    <td style="width: 60px; border-left: none;">Tanggal</td>
                    <td style="width: 115px; font-weight: bold;" class="iso-sans">{{ $order->tanggal_request->format('d-m-Y') }}</td>
                    <td style="width: 52px;">Waktu</td>
                    <td colspan="2" style="border-right: none; font-weight: bold;" class="iso-sans">{{ $order->waktu_request }}</td>
                </tr>
                <tr>
                    <td style="border-left: none;">Kepada</td>
                    <td style="font-weight: bold;" class="iso-sans">{{ $order->kepada }}</td>
                    <td style="text-align: center; font-size: 10px;">Diminta</td>
                    <td style="text-align: center; font-size: 10px;">Diperiksa</td>
                    <td style="text-align: center; font-size: 10px; border-right: none;">Diterima</td>
                </tr>
                <tr>
                    <td style="border-left: none; border-bottom: none; height: 42px; vertical-align: middle;">Dari</td>
                    <td style="border-bottom: none; font-weight: bold; vertical-align: middle;" class="iso-sans">{{ $order->dari_line }}</td>
                    <td style="border-bottom: none; text-align: center; vertical-align: middle; font-size: 9px;" class="iso-sans">
                        @if($img = $asset($order->diminta_signature_path))
                            <img src="{{ $img }}" style="height: 22px; display: block; margin: 0 auto;">
                        @endif
                        <b>{{ $order->diminta_name }}</b>
                    </td>
                    <td style="border-bottom: none; text-align: center; vertical-align: middle; font-size: 9px;" class="iso-sans">
                        @if($img = $asset($order->diperiksa_signature_path))
                            <img src="{{ $img }}" style="height: 22px; display: block; margin: 0 auto;">
                        @endif
                        <b>{{ $order->diperiksa_name }}</b>
                    </td>
                    <td style="border-bottom: none; border-right: none; text-align: center; vertical-align: middle; font-size: 9px;" class="iso-sans">
                        @if($img = $asset($order->diterima_signature_path))
                            <img src="{{ $img }}" style="height: 22px; display: block; margin: 0 auto;">
                        @endif
                        <b>{{ $order->diterima_name }}</b>
                    </td>
                </tr>
            </table>
        </td>

        <td style="width: 22%; padding: 0; border-top: none;">
            <table class="iso-table" style="border: none;">
                <tr>
                    <td style="border-top: none; border-left: none; text-align: center; font-size: 10px; width: 55%;">Jumlah waktu perbaikan</td>
                    <td style="border-top: none; border-right: none; text-align: center; font-size: 10px;">Keterangan</td>
                </tr>
                <tr>
                    <td style="border-left: none; height: 38px; text-align: center; vertical-align: middle; font-weight: bold;" class="iso-sans">
                        {{ $order->repair_hours > 0 ? $order->repair_hours.' Jam' : '' }}
                    </td>
                    <td rowspan="3" style="border-right: none; border-bottom: none; font-size: 10px;" class="iso-sans">
                        {{ $order->time_keterangan }}
                    </td>
                </tr>
                <tr>
                    <td style="border-left: none; text-align: center; font-size: 10px;">Jumlah waktu Down Time</td>
                </tr>
                <tr>
                    <td style="border-left: none; border-bottom: none; height: 36px; text-align: center; vertical-align: middle; font-weight: bold;" class="iso-sans">
                        {{ $order->downtime_hours > 0 ? $order->downtime_hours.' Jam' : '' }}
                    </td>
                </tr>
            </table>
        </td>

        <td style="width: 29%; padding: 0; border-top: none;">
            <table class="iso-table" style="border: none;">
                <tr>
                    <th style="border-top: none; border-left: none; width: 24px; text-align: center; font-size: 10px;">No.</th>
                    <th style="border-top: none; text-align: center; font-size: 10px;">Spare part yang digunakan</th>
                    <th style="border-top: none; border-right: none; width: 70px; text-align: center; font-size: 10px;">Jumlah</th>
                </tr>
                @for($i = 0; $i < max(4, $spList->count()); $i++)
                    @php $sp = $spList->get($i); @endphp
                    <tr>
                        <td style="border-left: none; width: 24px; text-align: center; height: 18px;">{{ $sp ? $i + 1 : '' }}</td>
                        <td>{{ $sp?->nama_sparepart }}</td>
                        <td style="border-right: none; width: 70px; text-align: center;">{{ $sp ? $sp->jumlah.' '.$sp->satuan : '' }}</td>
                    </tr>
                @endfor
            </table>
        </td>
    </tr>
</table>

<table class="iso-table" style="border-top: none;">
    <thead>
        <tr>
            <th style="width: 39%; text-align: center;">Permohonan Perbaikan</th>
            <th style="width: 26%; text-align: center;">Penyebab<br><span style="font-weight: normal; font-size: 10px;">(Jika untuk Perbaikan)</span></th>
            <th style="width: 18%; text-align: center;">Tindakan</th>
            <th style="width: 17%; text-align: center;">Hasil pekerjaan</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td style="padding: 0;">
                <div style="padding: 4px 6px; border-bottom: 1px solid #000; min-height: 24px;">
                    1. Nama Alat/Equipment/Tool/Job : <b class="iso-sans">{{ $order->nama_alat }}</b>
                </div>
                <table class="iso-table" style="border: none;">
                    <tr>
                        <th style="border-top: none; border-left: none; text-align: center; font-weight: normal;">Jenis Pekerjaan</th>
                        <th style="border-top: none; width: 58px; text-align: center; font-weight: normal;">Unit</th>
                        <th style="border-top: none; border-right: none; width: 78px; text-align: center; font-weight: normal;">Target</th>
                    </tr>
                    @for($i = 0; $i < max(6, $jobs->count()); $i++)
                        @php $job = $jobs->get($i); @endphp
                        <tr>
                            <td style="border-left: none; height: 21px; font-size: 10px;" class="iso-sans">{{ $i + 1 }}. <b>{{ $job?->jenis_pekerjaan }}</b></td>
                            <td style="text-align: center; font-size: 10px;" class="iso-sans">{{ $job ? $job->unit.' '.$job->satuan : '' }}</td>
                            <td style="border-right: none; text-align: center; font-size: 9.5px;" class="iso-sans">{{ $job?->target_date?->format('d-m-Y') }}</td>
                        </tr>
                    @endfor
                </table>
                <div style="padding: 6px; min-height: 70px; font-size: 10px;">
                    <div>2. Detail :</div>
                    <div style="font-size: 9px; color: #333; margin-bottom: 4px;">Jika ada gambar harap dilampirkan dengan menggunakan kertas lain.</div>
                    <div class="iso-sans">{{ $order->detail }}</div>
                </div>
            </td>

            <td style="padding: 6px;">
                <div class="iso-sans" style="font-size: 10px; white-space: pre-line; margin-bottom: 5px;">{{ $order->penyebab }}</div>
                @if($skImg = $asset($order->sketch_path))
                    <img src="{{ $skImg }}" style="width: 100%; max-height: 175px; object-fit: contain; border: 1px solid #DDD;">
                @endif
            </td>

            <td style="padding: 6px; font-size: 10px;" class="iso-sans">
                {{ $order->tindakan ?: 'Progress: '.$order->progress_percent.'%' }}
            </td>

            <td style="padding: 6px; font-size: 10px;" class="iso-sans">
                {{ $order->hasil_pekerjaan ?: 'Status: '.$order->status->value }}
            </td>
        </tr>
    </tbody>
</table>

<table class="iso-table" style="border-top: none;">
    <tr>
        <td style="padding: 8px 10px; border-bottom: 1.5px solid #000;">
            <div style="margin-bottom: 8px;">
                <div style="font-size: 10px; margin-bottom: 3px;">( diisi setelah penyelesaian perbaikan )</div>
                <table style="font-size: 10.5px; border: none; width: auto;">
                    <tr>
                        <td style="border: none; padding: 1px 0; width: 140px;">Tanggal / waktu mulai</td>
                        <td style="border: none; padding: 1px 4px;">:</td>
                        <td style="border: none; padding: 1px 0; font-weight: bold;" class="iso-sans">{{ $order->started_at?->format('d-m-Y  H:i') ?? '..... / ..... / ..........  ..... : .....' }}</td>
                    </tr>
                    <tr>
                        <td style="border: none; padding: 1px 0;">Tanggal / waktu selesai</td>
                        <td style="border: none; padding: 1px 4px;">:</td>
                        <td style="border: none; padding: 1px 0; font-weight: bold;" class="iso-sans">{{ $order->completed_at?->format('d-m-Y  H:i') ?? '..... / ..... / ..........  ..... : .....' }}</td>
                    </tr>
                </table>
            </div>

            <table style="width: 100%; border: none;">
                <tr>
                    <td style="border: none; padding: 0; vertical-align: bottom; width: 55%;">
                        <table class="iso-table" style="width: 245px;">
                            <tr>
                                <th style="text-align: center;">Dikerjakan oleh</th>
                                <th style="width: 65px; text-align: center;">Sign</th>
                            </tr>
                            @foreach([1, 2, 3] as $slot)
                                @php $wk = $workersMap->get($slot); @endphp
                                <tr>
                                    <td style="height: 20px;" class="iso-sans">{{ $slot }}. {{ $wk?->nama }}</td>
                                    <td style="text-align: center;" class="iso-sans">
                                        @if($wk?->signature_path && ($wImg = $asset($wk->signature_path)))
                                            <img src="{{ $wImg }}" style="height: 15px; margin: 0 auto;">
                                        @elseif($wk?->signed)
                                            Signed ✓
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </table>
                    </td>
                    <td style="border: none; padding: 0; vertical-align: bottom; text-align: right;">
                        <div style="display: inline-block; text-align: center;">
                            <div style="font-weight: bold; font-size: 11px; margin-bottom: 3px;">Serah Terima Perbaikan</div>
                            <table class="iso-table" style="width: 215px;">
                                <tr>
                                    <th style="width: 50%; text-align: center;">Diterima</th>
                                    <th style="width: 50%; text-align: center;">Dibuat</th>
                                </tr>
                                <tr>
                                    <td style="height: 50px; text-align: center; vertical-align: bottom; font-size: 9.5px;" class="iso-sans">
                                        @if($img = $asset($order->handover_diterima_signature_path))
                                            <img src="{{ $img }}" style="height: 26px; display: block; margin: 0 auto;">
                                        @endif
                                        <b>{{ $order->handover_diterima_name }}</b>
                                    </td>
                                    <td style="height: 50px; text-align: center; vertical-align: bottom; font-size: 9.5px;" class="iso-sans">
                                        @if($img = $asset($order->handover_dibuat_signature_path))
                                            <img src="{{ $img }}" style="height: 26px; display: block; margin: 0 auto;">
                                        @endif
                                        <b>{{ $order->handover_dibuat_name }}</b>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<table style="width: 100%; border: none; font-size: 10px; margin-top: 3px; font-weight: bold;">
    <tr>
        <td style="border: none; padding: 0; font-style: italic;">FES-AGA-0-007</td>
        <td style="border: none; padding: 0; text-align: right;">PT. Elektroplating Superindo</td>
    </tr>
</table>

@if($includeAppendix && ($order->reschedules->isNotEmpty() || $order->photos->isNotEmpty()))
    <div class="page-break" style="margin-top: 18px; padding-top: 12px; border-top: 2px dashed #94A3B8;">
        <div class="iso-sans" style="margin-bottom: 10px;">
            <strong style="font-size: 13px;">LAMPIRAN RIWAYAT RESCHEDULE &amp; DOKUMENTASI FOTO</strong>
            <span style="float: right; font-size: 10px; font-weight: bold; border: 1px solid #000; padding: 2px 6px;">FES-AGA-0-007 (Lampiran)</span>
            <div style="font-size: 10px; color: #475569; margin-top: 2px;">Referensi: {{ $order->nomor }} • Line: {{ $order->dari_line }} • Target Aktif: {{ $sla['target_date']->format('d-m-Y') }}</div>
        </div>

        @if($order->reschedules->isNotEmpty())
            <table class="iso-table iso-sans" style="margin-bottom: 12px;">
                <thead>
                    <tr style="background: #F1F5F9;">
                        <th>Target Lama</th>
                        <th>Target Baru</th>
                        <th>Kategori Kendala</th>
                        <th>Alasan &amp; Mitigasi</th>
                        <th>Status Approval</th>
                        <th>Keputusan Requester</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($order->reschedules as $r)
                        <tr>
                            <td>{{ $r->old_date->format('d-m-Y') }}</td>
                            <td><b>{{ $r->new_date->format('d-m-Y') }}</b></td>
                            <td>{{ $r->category }}</td>
                            <td>{{ $r->reason }}</td>
                            <td><b>{{ $r->status->value }}</b> ({{ $r->proposed_by_name }})</td>
                            <td>{{ $r->decided_by_name ? $r->decided_by_name.': '.$r->decision_note : 'Menunggu Approval' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if($order->photos->isNotEmpty())
            <table style="width: 100%; border: none;">
                @foreach($order->photos->chunk(3) as $chunk)
                    <tr>
                        @foreach($chunk as $photo)
                            <td style="width: 33.3%; border: 1px solid #000; padding: 6px; text-align: center;">
                                @if($pImg = $asset($photo->file_path))
                                    <img src="{{ $pImg }}" style="width: 100%; max-height: 140px; object-fit: cover; margin-bottom: 4px;">
                                @endif
                                <div class="iso-sans" style="font-size: 9px; font-weight: bold;">[{{ $photo->category }}] {{ $photo->caption }}</div>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        @endif
    </div>
@endif
