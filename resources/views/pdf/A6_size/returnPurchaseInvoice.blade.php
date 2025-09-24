<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    {{-- <title>فاتورة شراء</title> --}}
    {{-- <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet"> --}}
</head>

<body>
    @php
        $codeField = collect($selectedFields)->firstWhere('name', 'code');
        $percentDiscountField = collect($selectedFields)->firstWhere('name', 'percent_discount');
        $constDiscountField = collect($selectedFields)->firstWhere('name', 'const_discount');
        $totalNetPriceField = collect($selectedFields)->firstWhere('name', 'total_net_price');
        $totalNetPriceNameField = collect($selectedFields)->firstWhere('name', 'total_net_price_name');
        $unitsField = collect($selectedFields)->firstWhere('name', 'units');
        $qrField = collect($selectedFields)->firstWhere('name', 'qr_code');
        $companyField = collect($selectedFields)->firstWhere('name', 'company');
        $sortedFields = collect($selectedFields)->sortBy('index')->values()->all();

    @endphp


    @foreach ($sortedFields as $item)
        @switch($item['name'])
            @case('table_header')
                <x-a6.table_header :selectedFields="$selectedFields" :data="$returnPurchaseInvoice" :qrCode="$qrCode" :company="$company" />
            @break

            @case('table_basic_info')
                <x-a6.table_basic_info :selectedFields="$selectedFields" :data="$returnPurchaseInvoice" :qrCode="$qrCode" :company="$company" />
            @break

            @case('table_details')
                <x-a6.table_details :selectedFields="$selectedFields" :data="$returnPurchaseInvoice" :qrCode="$qrCode" :company="$company" :unitsField="$unitsField"
                    :unitCounts="$unitCounts" />
            @break

            @case('table_footer')
                <x-a6.table_footer :selectedFields="$selectedFields" :data="$returnPurchaseInvoice" :qrCode="$qrCode" :company="$company" />
            @break
        @endswitch
    @endforeach


</body>


</html>
