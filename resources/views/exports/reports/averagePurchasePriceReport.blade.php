<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير متوسط سعر شراء منتج</title>
</head>

<body>
    <h1>تقرير متوسط سعر شراء منتج</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th colspan="2" style="text-align: center;  font-weight: bold ;border: 1px solid black;" >المنتج: {{ $product}}</th>
            </tr>
                <tr></tr>
            <tr>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">البيان</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">الكمية</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">السعر الإفرادي</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">السعر الإجمالي</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">وسطي الكمية</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">السعر الوسطي</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">السعر الإجمالي الوسطي</th>
            </tr>
        </thead>
 
        <tbody>
            @foreach ($data as $element)
            <tr>
                <td style="text-align: center; ;border: 1px solid black;">{{$element['type']}}</td>
                <td  style="text-align: center; ;border: 1px solid black;">{{  number_format($element['quantity'], 3, '.', ',')}}</td>     
                <td  style="text-align: center; ;border: 1px solid black;">{{  number_format($element['price'], 3, '.', ',')}}</td>     
                <td  style="text-align: center; ;border: 1px solid black;">{{  number_format($element['total_price'], 3, '.', ',')}}</td>     
                <td  style="text-align: center; ;border: 1px solid black;">{{  number_format($element['average_quantity'], 3, '.', ',')}}</td>     
                <td  style="text-align: center; ;border: 1px solid black;">{{  number_format($element['average_price'], 3, '.', ',')}}</td>     
                <td  style="text-align: center; ;border: 1px solid black;">{{  number_format($element['average_total'], 3, '.', ',')}}</td>     
            </tr>
            @endforeach
        </tbody>
    </table>
</body>

</html>