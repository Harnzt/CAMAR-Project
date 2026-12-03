<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Sertifikat {{ $order->certificate_number }} - CAMAR</title>
    @include('main_page.dashboard-buyer.partials.certificate-styles')
    <style>
        @page {
            margin: 0;
        }

        body {
            margin: 0;
        }
    </style>
</head>
<body>
    @include('main_page.dashboard-buyer.partials.certificate-sheet')
</body>
</html>
