<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير إجمالي فواتير الشراء</title>
</head>

<body>
    <h1>تقرير إجمالي فواتير الشراء</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th>عملة التقرير: {{ $reportCurrency}}</th>
                <th>عملة الفواتير: {{ $invocesCurrency}}</th>
                <th>من تاريخ: {{ $fromDate}}</th>
                <th>إلى تاريخ: {{ $toDate}}</th>
                <th>حالة الفواتير: 
                @if($status == 1)
                {{'نقدي'}}
                @elseif($status == 2)
                {{'آجل'}}
                @else
                {{'بنك'}}
                @endif
                </th>
            </tr>
            <tr>
                <th>الصنف: {{ $category}}</th>
                <th>المادة: {{ $product}}</th>
                <th>المورد: {{ $supplier}}</th>
                <th>الزبون: {{ $customer}}</th>
                <th>المستودع: {{ $storehouse}}</th>
            </tr>
            <tr>
                <th style="text-align: center;  font-weight: bold">رقم الفاتورة</th>
                <th style="text-align: center;  font-weight: bold">التاريخ</th>
                <th style="text-align: center;  font-weight: bold">حالة الفاتورة</th>
                <th style="text-align: center;  font-weight: bold">اسم المورد/ الزبون</th>
                <th style="text-align: center;  font-weight: bold">اسم العملة</th>
                <th style="text-align: center;  font-weight: bold">اسم المستودع</th>
                <th style="text-align: center;  font-weight: bold">صافي الفاتورة</th>
            </tr>
        </thead>
        <tbody>
                    @foreach ($PurchaseInvoices as $PurchaseInvoice)
                        <tr>
                            <td style="text-align: center;">{{$PurchaseInvoice->code}}</td>
                            <td style="text-align: center;">{{$PurchaseInvoice->date}}</td>
                            <td style="text-align: center;">
                                @if($PurchaseInvoice->status == 1)
                                    <span>نقدي</span>
                                @elseif($PurchaseInvoice->status == 2)
                                    <span>آجل</span>
                                @else
                                    <span>بنك</span>
                                @endif
                            </td>
                            @if ($PurchaseInvoice->supplier_id)
                            <td style="text-align: center;">{{$PurchaseInvoice->supplier->name}}</td>   
                            @else
                            <td style="text-align: center;">{{$PurchaseInvoice->customer->name}}</td>  
                            @endif
                            <td style="text-align: center;">{{$PurchaseInvoice->currency->name}}</td>
                            <td style="text-align: center;">{{$PurchaseInvoice->storehouse->name}}</td>
                            <td style="text-align: center;">{{number_format($PurchaseInvoice->total_net_price, 3, '.', ',')}}</td> 
                        </tr>
                        
                    @endforeach
        </tbody>
    </table>
    <p class="total">مجموع صافي فواتير الشراء: {{ number_format($totalNetPrice, 3, '.', ',') }}</p>
</body>

</html>
