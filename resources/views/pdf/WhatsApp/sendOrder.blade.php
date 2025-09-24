<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>طلب توريد مواد</title>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            direction: rtl;
            margin: 0;
            padding: 0;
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
            padding: 15px;
            vertical-align: top;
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
        $dateField = collect($selectedFields)->firstWhere('name', 'date');
        $deliveryPlaceField = collect($selectedFields)->firstWhere('name', 'delivery_place');
        $shippingOfficeField = collect($selectedFields)->firstWhere('name', 'shipping_office');
        $noteField = collect($selectedFields)->firstWhere('name', 'note');
        $customerNameField = collect($selectedFields)->firstWhere('name', 'customer_name');
        $supplierNameField = collect($selectedFields)->firstWhere('name', 'supplier_name');
        $unitsField = collect($selectedFields)->firstWhere('name', 'units');
        $productNameField = collect($selectedFields)->firstWhere('name', 'products_product_name');
        $productCategoryField = collect($selectedFields)->firstWhere('name', 'products_product_category');
        $productQuantityField = collect($selectedFields)->firstWhere('name', 'products_product_quantity');
        $productUnitField = collect($selectedFields)->firstWhere('name', 'products_product_unit');
        $productNoteField = collect($selectedFields)->firstWhere('name', 'products_product_note');
        $qrField = collect($selectedFields)->firstWhere('name', 'qr_code');
        $companyField = collect($selectedFields)->firstWhere('name', 'company');
    @endphp
    <div class="container">
        <div class="header">
            <h1>طلب توريد مواد
                @if ($codeField)
                    {{ $codeField['value'] . ': ' . $order->code }}
                @endif
            </h1>
        </div>

        <div class="details">
            <table>
                <thead>
                    <tr>
                        @if ($productNameField)
                            <th>

                                {{ $productNameField['value'] }}
                            </th>
                        @endif
                        {{--  --}}
                        @if ($productCategoryField)
                            <th>

                                {{ $productCategoryField['value'] }}
                            </th>
                        @endif
                        {{--  --}}
                        @if ($productQuantityField)
                            <th>

                                {{ $productQuantityField['value'] }}
                            </th>
                        @endif
                        {{--  --}}
                        @if ($productUnitField)
                            <th>

                                {{ $productUnitField['value'] }}
                            </th>
                        @endif
                        {{--  --}}
                        @if ($productNoteField)
                            <th>
                                {{ $productNoteField['value'] }}
                            </th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->products as $product)
                        <tr>
                            @if ($productNameField)
                                <td>{{ $product->name }}</td>
                            @endif
                            @if ($productCategoryField)
                                <td>{{ $product->category->name }}</td>
                            @endif
                            @if ($productQuantityField)
                                <td>
                                    {{ number_format($product->pivot->quantity, 3, '.', ',') }}
                                </td>
                            @endif
                            @if ($productUnitField)
                                <td>{{ $product->unit->name }}</td>
                            @endif
                            @if ($productNoteField)
                                <td>{{ $product->pivot->note }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($unitsField)
                <table>
                    <thead>
                        <tr>
                            <th>{{ $unitsField['value'] }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($unitCounts as $unitCount)
                            <tr>
                                <td style="text-align: center">{{ $unitCount['name'] . ' ' . $unitCount['count'] }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            @if ($companyField)
                <div class="item" style="font-weight: bold;">
                    <span>{{ $companyField['value'] . ' ' . $companyName }}</span>
                </div>
            @endif
        </div>


    </div>
</body>

</html>
