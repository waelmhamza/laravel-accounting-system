<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>فواتير الشراء</title>
</head>

<body dir="rtl">

    <table style="border-collapse: collapse; width: 100%">
        <tr>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">تاريخ التصدير: </th>
            <td style="border: 1px solid black;">{{ now()->toDateString() }} </td>
        </tr>
        <tr>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;font-size: 15px; text-align: center;  "
                colspan="7">فواتير الشراء</th>
        </tr>

        <tr>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">رمز الفاتورة</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">حالة الفاتورة</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">تاريخ الفاتورة</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">المورد/الزبون</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">المستودع</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الحسم</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الإجمالي</th>

        </tr>

        @foreach ($returnPurchaseInvoices as $returnPurchaseInvoice)
            <tr>
                <td style="border: 1px solid black;">{{ $returnPurchaseInvoice->code }}</td>
                @if ($returnPurchaseInvoice->status == 1)
                    <td style="border: 1px solid black;">نقدي</td>
                @else
                    <td style="border: 1px solid black;">آجل</td>
                @endif
                <td style="border: 1px solid black;">{{ $returnPurchaseInvoice->date }}</td>
                @if($returnPurchaseInvoice->supplier_id)
                <td style="border: 1px solid black;">{{ $returnPurchaseInvoice->supplier->name }}</td>
                 @endif
                 @if($returnPurchaseInvoice->customer_id)
                <td style="border: 1px solid black;">{{ $returnPurchaseInvoice->customer->name }}</td>
                   @endif
                <td style="border: 1px solid black;">{{ $returnPurchaseInvoice->storehouse->name }}</td>
                @if ($returnPurchaseInvoice->percent_discount)
                    <td style="border: 1px solid black;"> {{ $returnPurchaseInvoice->percent_discount }}%</td>
                @elseif ($returnPurchaseInvoice->const_discount)
                    <td style="border: 1px solid black;"> {{ $returnPurchaseInvoice->const_discount }}</td>
                @else
                    <td style="border: 1px solid black;"> {{ 'لا يوجد' }}</td>
                @endif
                <td style="border: 1px solid black;">{{ $returnPurchaseInvoice->total_net_price }}</td>

            </tr>
        @endforeach

    </table>

</body>

</html>
