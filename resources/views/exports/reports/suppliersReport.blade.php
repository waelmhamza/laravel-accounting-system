<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير الموردين</title>
</head>

<body>
    <h1>تقرير الموردين</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th colspan="2" style="text-align: center;  font-weight: bold ;border: 1px solid black;">عملة التقرير: {{ $reportCurrency}}</th>
                <th colspan="2" style="text-align: center;  font-weight: bold;border: 1px solid black; ">عملة الموردين: {{ $suppliersCurrency}}</th>
                <th colspan="2" style="text-align: center;  font-weight: bold;border: 1px solid black; ">التصنيف: {{ $category }}</th>
            </tr>
            <tr></tr>
            <tr>
                <th colspan="3" style="text-align: center;  font-weight: bold;border: 1px solid black; ">المورد</th>
                <th colspan="3" style="text-align: center;  font-weight: bold ;border: 1px solid black;">الرصيد</th>
            </tr>
        </thead>

        <tbody>
            @foreach ($suppliers as $supplier)
            <tr>
                <td colspan="3" style="text-align: center; ;border: 1px solid black;">{{$supplier['name']}}</td>
                <td colspan="3" style="text-align: center; ;border: 1px solid black;">{{ number_format($supplier['balance'], 3, '.', ',')}}</td>
            </tr>
            @endforeach
            <tr>
                <td style="text-align: center; ;border: 1px solid black;" colspan="3">الإجمالي</td>
                <td style="text-align: center; ;border: 1px solid black;" colspan="3">{{ number_format($totalBalance, 3, '.', ',') }}</td>
            </tr>
        </tbody>
    </table>
</body>

</html>
