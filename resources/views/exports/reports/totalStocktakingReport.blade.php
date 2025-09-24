<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير جرد المستودع</title>
</head>

<body>
    <h1>تقرير جرد المستودع </h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th style="text-align: center;  ">المستودع: {{ $storehouse }}</th>
                <th style="text-align: center;  ">التصنيف: {{ $category }}</th>
                <th style="text-align: center;  ">المادة: {{ $product }}</th>



            </tr>
            <tr></tr>
            <tr>
                <th colspan="2" style="text-align: center;  font-weight: bold ;border: 1px solid black;">المادة</th>
                <th colspan="2" style="text-align: center;  font-weight: bold ;border: 1px solid black;">الداخل</th>
                <th colspan="2" style="text-align: center;  font-weight: bold ;border: 1px solid black;">الخارج</th>
                <th colspan="2" style="text-align: center;  font-weight: bold ;border: 1px solid black;">الباقي</th>
            </tr>
        </thead>

        <tbody>
            @foreach ($products['data'] as $product)
                {{-- @php
                            dd($product);
                        @endphp --}}
                <tr>

                    <td colspan="2" style="text-align: center; font-weight: bold ;border: 1px solid black;">
                        {{ $product['product_name'] }}</td>
                    <td colspan="2" style="text-align: center; font-weight: bold ;border: 1px solid black;">
                        {{ number_format($product['in_quantity'], 3, '.', ',') }}</td>
                    <td colspan="2" style="text-align: center; font-weight: bold ;border: 1px solid black;">
                        {{ number_format($product['out_quantity'], 3, '.', ',') }}</td>
                    <td colspan="2" style="text-align: center; font-weight: bold ;border: 1px solid black;">
                        {{ number_format($product['remaining_quantity'], 3, '.', ',') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>

</html>
