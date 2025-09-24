<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    {{-- <title>فاتورة مبيع</title> --}}
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            direction: rtl;
            margin: 0;
            padding: 0;
            /* background-color: #ffffff; */
            color: #333333;
        }



        .header {
            text-align: center;
            margin-bottom: 20px;
            padding: 20px 0;
            background-color: #ffffff;
            color: #333333;
            border-radius: 10px;
        }

        .header h1 {
            font-size: 24px;
            margin: 0;
        }

        .basic-info {
            margin-bottom: 20px;

        }

        .basic-info table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }

        .basic-info td {
            padding: 7px;
            vertical-align: top;
            /* margin-bottom: 20px; */
        }



        .details {
            /* margin-bottom: 20px; */
        }

        .details table {
            width: 100%;
            border-collapse: collapse;
        }

        .details th,
        .details td {
            padding: 8px;
            border: 1px solid #dddddd;
        }

        .details th {
            background-color: #f2f2f2;
            font-weight: bold;
            text-align: center;
        }

        .footer {
            text-align: center;
            margin-top: 20px;
            color: #666666;
        }

        .qr-code {
            text-align: center;
            margin-top: 20px;
        }

        .qr-code img {
            width: 200px;
        }

        .unit-counts {
            margin-top: 20px;
            border-top: 1px solid #dddddd;
            padding-top: 20px;
        }

        .unit-counts h2 {
            font-size: 18px;
            margin-bottom: 10px;
        }

        .unit-counts ul {
            list-style-type: none;
            padding: 0;
            margin: 0;
        }

        .unit-counts li {
            margin-bottom: 5px;
        }
    </style>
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
    @endphp
<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            direction: rtl;
            margin: 0;
            padding: 0;
            /* background-color: #ffffff; */
            color: #333333;
        }



        .header {
            text-align: center;
            margin-bottom: 20px;
            padding: 20px 0;
            background-color: #ffffff;
            color: #333333;
            border-radius: 10px;
        }

        .header h1 {
            font-size: 24px;
            margin: 0;
        }

        .basic-info {
            margin-bottom: 20px;

        }

        .basic-info table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }

        .basic-info td {
            padding: 7px;
            vertical-align: top;
            /* margin-bottom: 20px; */
        }



        .details {
            /* margin-bottom: 20px; */
        }

        .details table {
            width: 100%;
            border-collapse: collapse;
        }

        .details th,
        .details td {
            padding: 8px;
            border: 1px solid #dddddd;
        }

        .details th {
            background-color: #f2f2f2;
            font-weight: bold;
            text-align: center;
        }

        .footer {
            text-align: center;
            margin-top: 20px;
            color: #666666;
        }

        .qr-code {
            text-align: center;
            margin-top: 20px;
        }

        .qr-code img {
            width: 200px;
        }

        .unit-counts {
            margin-top: 20px;
            border-top: 1px solid #dddddd;
            padding-top: 20px;
        }

        .unit-counts h2 {
            font-size: 18px;
            margin-bottom: 10px;
        }

        .unit-counts ul {
            list-style-type: none;
            padding: 0;
            margin: 0;
        }

        .unit-counts li {
            margin-bottom: 5px;
        }
    </style>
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
                <x-table_header :selectedFields="$selectedFields" :data="$saleInvoice" :qrCode="$qrCode" :company="$company" /> 
            @break

            @case('table_basic_info')
                <x-table_basic_info :selectedFields="$selectedFields" :data="$saleInvoice" :qrCode="$qrCode" :company="$company" />
            @break

            @case('table_details')
                <x-table_details :selectedFields="$selectedFields" :data="$saleInvoice" :qrCode="$qrCode" :company="$company" :unitsField="$unitsField"
                    :unitCounts="$unitCounts" /> 
            @break

            @case('table_footer')
                <x-table_footer :selectedFields="$selectedFields" :data="$saleInvoice" :qrCode="$qrCode" :company="$company" /> 
            @break
        @endswitch
    @endforeach
</body>

</html>


