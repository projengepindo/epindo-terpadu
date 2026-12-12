<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Surat Permohonan Cuti - {{ $nama }}</title>
    <style>
        @media screen {
            html { background: #e5e7eb; }
            body {
                max-width: 820px;
                margin: 24px auto;
                padding: 42px 52px;
                background: #fff;
                box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
            }
        }

        @page {
            margin: 1.5cm 2cm 1.4cm 2cm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 10.5pt;
            line-height: 1.42;
            color: #111827;
            margin: 0;
        }

        .kop {
            width: 100%;
            border-bottom: 3px double #1e3a8a;
            padding-bottom: 8px;
            margin-bottom: 16px;
        }

        .kop table {
            width: 100%;
            border-collapse: collapse;
        }

        .kop td {
            vertical-align: middle;
        }

        .logo {
            width: 58px;
        }

        .logo img {
            width: 52px;
            height: auto;
        }

        .perusahaan {
            text-align: center;
            padding-right: 58px;
        }

        .perusahaan .nama {
            font-size: 15pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            color: #1e3a8a;
            white-space: nowrap;
        }

        .perusahaan .unit {
            font-size: 10pt;
            color: #374151;
            margin-top: 1px;
        }

        .perusahaan .alamat {
            font-size: 8.2pt;
            color: #6b7280;
            margin-top: 1px;
        }

        h1 {
            font-size: 12.6pt;
            text-align: center;
            text-transform: uppercase;
            letter-spacing: 0.9px;
            margin: 0 0 2px;
        }

        .nomor {
            text-align: center;
            font-size: 10pt;
            color: #374151;
            margin-bottom: 16px;
        }

        p {
            margin: 0 0 7px;
            text-align: justify;
        }

        .data {
            width: 100%;
            border-collapse: collapse;
            margin: 2px 0 9px 18px;
        }

        .data td {
            padding: 1px 0;
            vertical-align: top;
        }

        .data .label {
            width: 120px;
        }

        .data .titik {
            width: 12px;
        }

        table.rincian {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 9px;
            font-size: 10pt;
        }

        table.rincian th,
        table.rincian td {
            border: 1px solid #cbd5e1;
            padding: 4.5px 9px;
        }

        table.rincian th {
            background: #eff6ff;
            text-align: left;
            width: 36%;
            color: #1e3a8a;
            font-weight: bold;
        }

        .ttd {
            width: 100%;
            border-collapse: collapse;
            margin-top: 14px;
            page-break-inside: avoid;
        }

        .ttd td {
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            font-size: 9.6pt;
            padding: 0 6px;
        }

        .ttd .ruang {
            height: 38px;
        }

        .ttd .nama {
            font-weight: bold;
            text-decoration: underline;
            color: #111827;
        }

        .ttd .jabatan {
            font-size: 9.2pt;
            color: #4b5563;
        }

        .footer {
            margin-top: 14px;
            border-top: 1px solid #e5e7eb;
            padding-top: 5px;
            font-size: 7.4pt;
            color: #9ca3af;
            text-align: center;
        }
    </style>
</head>
<body>

<div class="kop">
    <table>
        <tr>
            <td class="logo">
                @if(!empty($logo))
                    <img src="{{ $logo }}" alt="Logo EPINDO">
                @endif
            </td>
            <td class="perusahaan">
                <div class="nama">PT ELEKTROPLATING SUPERINDO</div>
                <div class="unit">EPINDO &mdash; {{ $divisi }}</div>
                <div class="alamat">Sistem Administrasi Terpadu &bull; Dokumen Internal</div>
            </td>
            <td style="width:64px;"></td>
        </tr>
    </table>
</div>

<h1>Surat Permohonan Cuti</h1>
<div class="nomor">Nomor: {{ $nomor }}</div>

<p>Yang bertanda tangan di bawah ini:</p>

<table class="data">
    <tr>
        <td class="label">Nama</td>
        <td class="titik">:</td>
        <td><strong>{{ $nama }}</strong></td>
    </tr>
    <tr>
        <td class="label">NIK</td>
        <td class="titik">:</td>
        <td>{{ $nik }}</td>
    </tr>
    <tr>
        <td class="label">Jabatan</td>
        <td class="titik">:</td>
        <td>{{ $jabatan }}</td>
    </tr>
    <tr>
        <td class="label">Divisi</td>
        <td class="titik">:</td>
        <td>{{ $divisi }}</td>
    </tr>
</table>

<p>
    Dengan ini mengajukan permohonan <strong>cuti {{ $jenisCuti }}</strong>
    selama <strong>{{ $jumlahHari }} hari kerja</strong>, terhitung mulai
    <strong>{{ $mulaiLabel }}</strong> sampai dengan
    <strong>{{ $selesaiLabel }}</strong>, dengan rincian sebagai berikut:
</p>

<table class="rincian">
    <tr>
        <th>Jenis Cuti</th>
        <td>Cuti {{ $jenisCuti }}</td>
    </tr>
    <tr>
        <th>Tanggal Mulai</th>
        <td>{{ $mulaiLabel }}</td>
    </tr>
    <tr>
        <th>Tanggal Selesai</th>
        <td>{{ $selesaiLabel }}</td>
    </tr>
    <tr>
        <th>Jumlah Hari Kerja</th>
        <td>{{ $jumlahHari }} hari</td>
    </tr>
    <tr>
        <th>Alasan</th>
        <td>{{ $alasan }}</td>
    </tr>
    <tr>
        <th>Penanggung Jawab Selama Cuti</th>
        <td>{{ $penanggungJawab }}</td>
    </tr>
</table>

<p>
    Demikian surat permohonan cuti ini saya buat dengan sebenarnya untuk dapat
    dipergunakan sebagaimana mestinya. Atas perhatian dan persetujuan Bapak/Ibu,
    saya mengucapkan terima kasih.
</p>

<table class="ttd">
    <tr>
        <td>
            <div>Pemohon,</div>
            <div class="ruang"></div>
            <div class="nama">{{ $nama }}</div>
            <div class="jabatan">{{ $jabatan }}</div>
        </td>
        <td>
            <div>Menyetujui,</div>
            <div class="ruang"></div>
            <div class="nama">{{ $namaDirektur }}</div>
            <div class="jabatan">Direktur</div>
        </td>
        <td>
            <div>Mengetahui,</div>
            <div class="ruang"></div>
            <div class="nama">{{ $namaKadivHrd }}</div>
            <div class="jabatan">{{ $kadivHrd }}</div>
        </td>
    </tr>
</table>

<div class="footer">
    Dokumen ini dibuat otomatis oleh EPINDO Admin AI Agent pada {{ $dibuatPada }} WIB.
    Nomor: {{ $nomor }}.
</div>

</body>
</html>
