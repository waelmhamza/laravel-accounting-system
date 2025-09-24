<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير فواتير مرتجع المبيع</title>
</head>

<body>
    <h1>تقرير إجمالي فواتير مرتجع المبيع</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th>عملة التقرير: {{ $data['filters']['reportCurrency'] }}</th>
                <th>عملة الفواتير: {{ $data['filters']['invoicesCurrency'] }}</th>
                <th>من تاريخ: {{ $data['filters']['fromDate'] }}</th>
                <th>إلى تاريخ: {{ $data['filters']['toDate'] }}</th>
                <th>
                حالة الفواتير: 
                    @if($data['filters']['status'] == 1)
                        نقدي
                    @else
                        آجل
                    @endif
                </th>
            </tr>
            <tr>
                <th>الصنف: {{ $data['filters']['category'] }}</th>
                <th>المادة: {{ $data['filters']['product'] }}</th>
                <th>الزبون: {{ $data['filters']['customer'] }}</th>
                <th>المستودع: {{ $data['filters']['storehouse'] }}</th>
            </tr>
            <tr>
                <th style="text-align: center;  font-weight: bold">رقم الفاتورة</th>
                <th style="text-align: center;  font-weight: bold">التاريخ</th>
                <th style="text-align: center;  font-weight: bold">حالة الفاتورة</th>
                <th style="text-align: center;  font-weight: bold">اسم الزبون</th>
                <th style="text-align: center;  font-weight: bold">اسم العملة</th>
                <th style="text-align: center;  font-weight: bold">اسم المستودع</th>
                <th style="text-align: center;  font-weight: bold">صافي الفاتورة</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['returnSaleInvoices'] as $invoice)
                <tr>
                    <td>{{ $invoice['code'] }}</td>
                    <td>{{ $invoice['date'] }}</td>
                    <td>{{ $invoice['status'] == 1 ? 'نقدي' : 'آجل' }}</td>
                    <td>
                        @if($invoice['status'] == 1)
                        {{'نقدي'}}
                        @else
                            {{'آجل'}}
                        @endif
                    </td>
                    <td>{{ $invoice['customer']['name'] }}</td>
                    <td>{{ $invoice['currency']['name'] }}</td>
                    <td>{{ $invoice['storehouse']['name'] }}</td>
                    <td>{{ number_format($invoice['total_net_price'], 3, '.', ',') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="total">مجموع صافي فواتير مرتجع المبيع: {{ number_format($data['totalNetPrice'], 3, '.', ',') }}</p>
</body>

</html>
