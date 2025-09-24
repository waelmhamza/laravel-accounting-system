<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>فاتورة بضاعة أول مدة</title>
</head>

<body>
    <table style="border-collapse: collapse; width: 100%">
        <tr>
               <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="3">تاريخ التصدير: <?php echo date('Y-m-d'); ?></th>
                <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="3">تاريخ الفاتورة: <?php echo $firstTermInvoice->date; ?></th>
                <th style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;"
                colspan="3">رقم الفاتورة: <?php echo $firstTermInvoice->code; ?></th>
        </tr>
        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"  
            colspan="4">عملة الفاتورة: <?php echo $firstTermInvoice->currency->name; ?></th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                 colspan="5">مستودع الفاتورة: <?php echo $firstTermInvoice->storehouse->name; ?></th>
        </tr>

        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="9">المواد</th>
        </tr>
        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
               >اسم المادة</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
               >السعر</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
            >الكمية</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                >الواحدة</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
               >الإجمالي</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                >النسبة المئوية%</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
               >صافي القلم</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
              colspan="2" >ملاحظات</th>
        </tr>

        <?php foreach ($firstTermInvoice->products as $product): ?>
        <tr>
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black;"><?php echo $product->name; ?></td>
            <td style="text-align: center;border: 1px solid black;">{{ number_format($product->pivot->price, 3, '.', ',') }}</td>
            <td style="text-align: center;border: 1px solid black;" >{{ number_format($product->pivot->quantity, 3, '.', ',') }}</td>
            <td style="text-align: center;border: 1px solid black;">{{ $product->unit->name }}</td>
            <td style="text-align: center;border: 1px solid black;">{{ $product->pivot->price * $product->pivot->quantity }}</td>
            <td style="text-align: center;border: 1px solid black;" >{{ number_format($product->percent_discount, 3, '.', ',') }}</td>
            <td style="text-align: center;border: 1px solid black;"> {{ number_format($product->pivot->net_price, 3, '.', ',') }}</td>
            <td style="text-align: center;border: 1px solid black;" colspan="2"><?php echo $product->pivot->note; ?></td>
        </tr>
        <?php endforeach; ?>
        <tr>
            @if($firstTermInvoice->percent_discount)
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">النسبة المئوية%:</td>
            <td style="text-align: center;border: 1px solid black;" ><?php echo $firstTermInvoice->percent_discount; ?></td>
            @elseif($firstTermInvoice->const_discount)
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الرقم الثابت:</td>
            <td style="text-align: center;border: 1px solid black;" ><?php echo $firstTermInvoice->const_discount; ?></td>
            @else 
                 <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;" colspan="2">لا يوجد خصم:</td>
            @endif
                <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">مجموع صافي القلم:</td>
            <td style="text-align: center;border: 1px solid black;" ><?php echo number_format($firstTermInvoice->total_net_price, 3, '.', ',') ?></td>
        </tr>
        <tr>
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black;background-color: #f2f2f2;" colspan="2">مجموع الكميات:</td>
            <td style="text-align: center;border: 1px solid black;" colspan="2">
               @foreach ($unitCounts as $unitCount)      
                         {{ $unitCount['name']['name'] }}: {{ $unitCount['count'] }}
                 @endforeach
             </td>
        </tr>
    </table>
</body>

</html>
