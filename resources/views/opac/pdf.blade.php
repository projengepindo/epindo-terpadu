<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 5mm; }
        body {
            margin: 0;
            padding: 0;
            font-family: DejaVu Sans, Arial, sans-serif;
            color: #000000;
        }
    </style>
</head>
<body>
    @include('opac.partials.opac-sheet', ['plan' => $plan, 'canEdit' => false, 'isPdf' => true])
</body>
</html>
