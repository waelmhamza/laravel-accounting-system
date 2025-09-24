<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير الزبائن</title>
</head>

<body>
    <h1>تقرير الزبائن</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th colspan="2" style="text-align: center;  font-weight: bold ;border: 1px solid black;" >عملة التقرير: {{ $reportCurrency}}</th>
                <th colspan="2" style="text-align: center;  font-weight: bold;border: 1px solid black; ">عملة الزبائن: {{ $customersCurrency}}</th>
                <th colspan="2" style="text-align: center;  font-weight: bold;border: 1px solid black; ">التصنيف: {{ $category }}</th>
            </tr>
                <tr></tr>
            <tr>
                <th colspan="3" style="text-align: center;  font-weight: bold;border: 1px solid black; ">الزبون</th>
                <th colspan="3" style="text-align: center;  font-weight: bold ;border: 1px solid black;">الرصيد</th>
            </tr>
        </thead>
 
        <tbody>
            @foreach ($customers as $customer)
            <tr>
                <td colspan="3" style="text-align: center; ;border: 1px solid black;">{{$customer['name']}}</td>
                <td  colspan="3" style="text-align: center; ;border: 1px solid black;">{{  number_format($customer['balance'], 3, '.', ',')}}</td>     
            </tr>
            @endforeach
            <tr>
                <td style="text-align: center; ;border: 1px solid black;" colspan="3">الإجمالي</td>
                <td style="text-align: center; ;border: 1px solid black;" colspan="3">{{ number_format($total_balance, 3, '.', ',') }}</td>
            </tr>
        </tbody>
    </table>
</body>

</html>