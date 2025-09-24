<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>فواتير المبيع</title>
</head>

<body dir="rtl">

    <table style="border-collapse: collapse; width: 100%">
        <tr>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">تاريخ التصدير: </th>
            <td style="border: 1px solid black;">{{ now()->toDateString() }} </td>     
        </tr>
        <tr>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;font-size: 15px; text-align: center;  " colspan="7">فواتير المبيع</th>
        </tr>

        <tr>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">رمز الفاتورة</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">حالة الفاتورة</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">تاريخ الفاتورة</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الزبون</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">المستودع</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الحسم</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الإجمالي</th>
      
        </tr>

        @foreach ($saleInvoices as $saleInvoice)
            <tr>
                <td style="border: 1px solid black;">{{ $saleInvoice->code }}</td>
                @if($saleInvoice->status == 1)
                <td style="border: 1px solid black;">نقدي</td>
                @else 
                <td style="border: 1px solid black;">آجل</td>
                @endif
                <td style="border: 1px solid black;">{{ $saleInvoice->date }}</td>
                <td style="border: 1px solid black;">{{ $saleInvoice->customer->name }}</td>
                <td style="border: 1px solid black;">{{ $saleInvoice->storehouse->name }}</td>
                @if ($saleInvoice->percent_discount)
                    <td style="border: 1px solid black;">  {{ number_format($saleInvoice->percent_discount, 3, '.', ',') }}%</td>
                @elseif ($saleInvoice->const_discount)
                    <td style="border: 1px solid black;"> {{ number_format($saleInvoice->const_discount, 3, '.', ',') }}</td>
                @else
                    <td style="border: 1px solid black;"> {{ 'لا يوجد' }}</td>
                @endif
                <td style="border: 1px solid black;">{{ number_format($saleInvoice->total_net_price, 3, '.', ',') }}</td>

            </tr>
        @endforeach

    </table>

</body>

</html>
 