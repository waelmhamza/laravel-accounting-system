<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير فروقات المواد</title>
</head>

<body>
    <h1>تقرير فروقات طلبيات و شراء المواد</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th colspan="2" style="text-align: center;  font-weight: bold ;border: 1px solid black;" >الصنف: {{ $data['category']}}</th>
                <th colspan="2" style="text-align: center;  font-weight: bold ;border: 1px solid black;" >من تاريخ: {{ $data['fromDate']}}</th>
                <th colspan="2" style="text-align: center;  font-weight: bold ;border: 1px solid black;" >إلى تاريخ: {{ $data['toDate']}}</th>
            </tr>
                <tr></tr>
            <tr>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">التاريخ</th>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; " colspan="2">المادة</th>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">الواحدة</th>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">الكمية المطلوية</th>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">الكمية المشتراة</th>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">الفرق</th>
            </tr>
        </thead>
 
        <tbody>
            @foreach ($data['products'] as $product)
            <tr>
                <td style="text-align: center; ;border: 1px solid black;">{{$product['date']}}</td>
                <td style="text-align: center; ;border: 1px solid black;" colspan="2">{{$product['name']}}</td>
                <td style="text-align: center; ;border: 1px solid black;">{{$product['unit']}}</td>
                <td  style="text-align: center; ;border: 1px solid black;">{{  number_format($product['ordered_quantity'], 3, '.', ',')}}</td>     
                <td  style="text-align: center; ;border: 1px solid black;">{{  number_format($product['purchased_quantity'], 3, '.', ',')}}</td>        
                <td  style="text-align: center; ;border: 1px solid black;">{{  number_format($product['difference_quantity'], 3, '.', ',')}}</td>        
            </tr>
            @endforeach
        </tbody>
    </table>
</body>

</html>