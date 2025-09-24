<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير تعديل حساب</title>
</head>

<body>
    <h1>تقرير تعديل حساب</h1>
    <p style="text-align: center">تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th style="text-align: center">العملة: {{ $currency}}</th>
                <th style="text-align: center">سعر المادة قبل: {{ $productPriceBefore}}</th>
                <th style="text-align: center">سعر المادة الحالي: {{ $productPriceNow}}</th>
                <th style="text-align: center">النسبة: {{ $percent}}</th>
            </tr>
            <tr>
                <th style="text-align: center;  font-weight: bold">الزبون</th>
                <th style="text-align: center;  font-weight: bold">عملة الحساب</th>
                <th style="text-align: center;  font-weight: bold">رصيد الزبون الحالي</th>
                <th style="text-align: center;  font-weight: bold">رصيد الزبون الجديد</th>
                <th style="text-align: center;  font-weight: bold">رصيد الزبون الجديد</th>
            </tr>
        </thead>
        <tbody>
                    @foreach ($customers as $customer)
                        <tr>
                            <td style="text-align: center">{{$customer->name}}</td>
                            <td style="text-align: center">{{$customer->currency->name}}</td>
                            <td style="text-align: center">{{number_format($customer->balanceBefore, 3, '.', ',')}}</td>
                            <td style="text-align: center">{{number_format($customer->balanceNew, 3, '.', ',')}}</td>
                            <td style="text-align: center">{{ number_format($customer->balance_difference, 3, '.', ',')}}</td>
                        </tr>
                        
                    @endforeach
        </tbody>
    </table>
</body>

</html>
