<div>
    <!-- If you do not have a consistent goal in life, you can not live it in a consistent way. - Marcus Aurelius -->
</div>
<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    {{-- <title>فاتورة شراء</title> --}}
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            direction: rtl;
            margin: 0;
            padding: 0;
            font-weight:bold; /* جعل جميع النصوص عريضة */

            /* background-color: #ffffff; */
            color: #333333;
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

    </style>
</head>

<div class="details">
    <table>
        <thead>
            <tr>
                @foreach ($selectedFields as $item)
                    @php
                        $targetName = $item['name'];
                        $value = null;

                        // تحقق من العلاقة وتعيين القيمة المناسبة
                        if ($targetName == 'products_product_unit') {
                            $value = $data->unit->name ?? '_';
                        }elseif ($targetName == 'products_product_category') {
                            $value = $data->category->name ?? '_';
                        }  else {
                            // تعيين القيمة مباشرة إذا لم تكن هناك علاقة
                            $value = $data->$targetName ?? '_';
                        }
                    @endphp
                    
                    @if ($item['index'] <= 113 && $item['index'] > 105)
                        @if ($item['value'] != '_')
                            <th>{{ $item['value'] }}</th>
                        @endif
                    @endif
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($data->products as $product)
                <tr>
                    {{-- <td>asdfsaf</td> --}}

                    @foreach ($selectedFields as $item)
                        @if ($item['index'] <= 113 && $item['index'] > 105)
                            @php
                                $targetName = $item['name'];

                                $value = null;

                                // تحقق من العلاقة وتعيين القيمة المناسبة
                                if ($targetName == 'products_product_unit') {
                                    $value = $product->unit->name ?? '0';
                                } elseif ($targetName == 'products_product_name') {
                                    $value = $product->name ?? '0';
                                } elseif ($targetName == 'products_product_category') {
                                    $value = $product->category->name ?? '0';
                                }elseif ($targetName == 'products_product_total_price') {
                                    $value = $product->pivot->price * $product->pivot->quantity ?? '0';
                                    $value = number_format($value, 3, '.', ',');
                                } elseif ($targetName == 'products_product_price') {
                                    // تعيين القيمة مباشرة إذا لم تكن هناك علاقة
                                    $value = $product->pivot->price ?? '0';
                                    $value = number_format($value, 3, '.', ',');
                                } elseif ($targetName == 'products_product_quantity') {
                                    // تعيين القيمة مباشرة إذا لم تكن هناك علاقة
                                    $value = $product->pivot->quantity ?? '0';
                                    $value = number_format($value, 3, '.', ',');
                                } elseif ($targetName == 'products_product_net_price') {
                                    // تعيين القيمة مباشرة إذا لم تكن هناك علاقة
                                    $value = $product->pivot->net_price ?? '0';
                                    $value = number_format($value, 3, '.', ',');
                                } elseif ($targetName == 'products_product_note') {
                                    // تعيين القيمة مباشرة إذا لم تكن هناك علاقة
                                    $value = $product->pivot->note ?? 'لايوجد !';
                                } elseif ($targetName == 'products_product_percent_discount') {
                                    // تعيين القيمة مباشرة إذا لم تكن هناك علاقة
                                    $value = $product->pivot->percent_discount ?? '_';
                                }

                                // dd($value);

                            @endphp
                            {{-- @if ($value != '_') --}}

                            <td style="text-align: center">{{ $value }}</td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>

    </table>
    @if ($unitsField)
        {{--  --}}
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
</div>
