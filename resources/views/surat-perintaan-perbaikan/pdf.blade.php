<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 8mm; }
        body {
            font-family: 'Times New Roman', Times, serif;
            color: #000000;
            margin: 0;
            padding: 0;
        }
        .iso-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5px;
            color: #000000;
        }
        .iso-table th, .iso-table td {
            border: 1px solid #000000;
            padding: 2px 4px;
            vertical-align: top;
        }
        .iso-sans {
            font-family: DejaVu Sans, Arial, sans-serif;
        }
        .page-break {
            page-break-before: always;
        }
    </style>
</head>
<body>
    @include('surat-perintaan-perbaikan.partials.iso-sheet', ['order' => $order, 'sla' => $sla, 'includeAppendix' => $includeAppendix, 'isPdf' => true])
</body>
</html>
