<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير فاتورة الشراء الخارجية </title>
</head>

<body>
    <h1>تقرير فاتورة الشراء الخارجية رقم {{ $purchaseInvoice->code }}</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <tr></tr>
    <tr>
        <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">عملة الفاتورة:
            {{ $purchaseInvoice->currency->name }}</th>
        <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">مجموع صافي القلم:
            {{ number_format($purchaseInvoice->total_net_price, 3, '.', ',') }}</th>
        <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">تقفيط الفاتورة:
            {{ $purchaseInvoice->total_net_price_name }}</th>
    </tr>
    <tr></tr>

    <table>
        <thead>
            <tr>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">التاريخ</th>

                <th style="text-align: center; font-weight: bold;border: 1px solid black;"> رقم السند</th>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">بيان السند</th>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">المبلغ</th>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">العملة</th>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">التصنيف</th>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">الصندوق</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($expensesBonds as $expensesBond)
                <tr>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ $expensesBond['date'] }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ $expensesBond['code'] }} </td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        @if ($expensesBond['statement_id'])
                            {{ $expensesBond['statement']['name'] }}
                        @else
                            لا يوجد
                        @endif
                    </td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($expensesBond['amount'], 3, '.', ',') }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ $expensesBond['currency']['name'] }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        @if ($expensesBond['category_id'])
                            {{ $expensesBond['category']['name'] }}
                        @else
                            لا يوجد
                        @endif
                    </td>

                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ $expensesBond['box']['name'] }}</td>

                </tr>
            @endforeach
        </tbody>

    </table>
    <p style="text-align: center; font-weight: bold;border: 1px solid black;">مجموع السندات : {{ number_format($totalAmaount, 3, '.', ',') }} {{ $purchaseInvoice->currency->name }}</p>
    <p style="text-align: center; font-weight: bold;border: 1px solid black;">المجموع : {{ number_format($totalAmaount + $purchaseInvoice->total_net_price, 3, '.', ',') }}
        {{ $purchaseInvoice->currency->name }}</p>


</body>

</html>
