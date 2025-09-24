<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Document</title>
</head>

<body dir="rtl">

    <table style="border-collapse: collapse; width: 100%">
        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">تاريخ التصدير: </th>
            <td style="text-align: center;border: 1px solid black;">{{ now()->toDateString() }} </td>
        </tr>

        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الاسم</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الصنف</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الواحدة</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">كمية الحد الأعلى</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">كمية الحد الأدنى</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الباركود</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الوصف</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الموديل</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الاسم اللاتيني</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الوزن الصافي</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الوزن القائم</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">وزن الحمولة</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الطول</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">العرض</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الارتفاع</th>
        </tr>

        @foreach ($products as $product)
            <tr>
                <td style="text-align: center;border: 1px solid black;">{{ $product->name }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->category->name }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->unit->name }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ number_format($product->max_quantity, 3, '.', ',') }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ number_format($product->min_quantity, 3, '.', ',') }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->barcode }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->description }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->model }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->latin_name }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->net_weight }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->stand_weight }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->load_weight }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->length }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->width }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $product->height }}</td>
            </tr>
        @endforeach

    </table>

</body>

</html>
