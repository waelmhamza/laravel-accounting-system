<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>فاتورة مرتجع مبيع</title>
</head>

<body>
    <table style="border-collapse: collapse; width: 100%">
        <tr>
               <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="4">تاريخ التصدير: <?php echo date('Y-m-d'); ?></th>
                <th style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;"
                colspan="5">رقم الفاتورة: <?php echo $returnSaleInvoice->code; ?></th>
        </tr>
        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="3">تاريخ الفاتورة: <?php echo $returnSaleInvoice->date; ?></th>
     
                 <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                 colspan="3">صندوق الفاتورة: <?php echo $returnSaleInvoice->box->name; ?></th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                 colspan="3">اسم الزبون: <?php echo $returnSaleInvoice->customer->name; ?></th>
        </tr>
        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="3">سعر الفاتورة: <?php echo $returnSaleInvoice->priceType->type; ?></th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"  
            colspan="3">عملة الفاتورة: <?php echo $returnSaleInvoice->currency->name; ?></th>
                 @if ($returnSaleInvoice->status == 1)
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="3">نوع الفاتورة: نقدي</th>
                @else 
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="3">نوع الفاتورة: آجل</th>
                @endif
        </tr>
          
            <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                 colspan="3">مستودع الفاتورة: <?php echo $returnSaleInvoice->storehouse->name; ?></th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
              colspan="3" >مكان التسليم: <?php echo $returnSaleInvoice->delivery_place; ?></th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
              colspan="3" >مكتب الشحن: <?php echo $returnSaleInvoice->shipping_office; ?></th>
            </tr>
            <tr>
         @if($returnSaleInvoice->tathbeet_id)
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                 colspan="3">التثبيت: <?php echo $returnSaleInvoice->tathbeet->number; ?></th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                 colspan="3">كمية التثبيت: <?php echo $returnSaleInvoice->tathbeet->quantity; ?></th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                 colspan="3">حسم التثبيت: <?php echo $returnSaleInvoice->tathbeet->discount; ?></th>
        @endif
         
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

        <?php foreach ($returnSaleInvoice->products as $product): ?>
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
            @if($returnSaleInvoice->percent_discount)
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">النسبة المئوية%:</td>
            <td style="text-align: center;border: 1px solid black;" ><?php echo $returnSaleInvoice->percent_discount; ?></td>
            @elseif($returnSaleInvoice->const_discount)
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الرقم الثابت:</td>
            <td style="text-align: center;border: 1px solid black;" ><?php echo $returnSaleInvoice->const_discount; ?></td>
            @else 
                 <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;" colspan="2">لا يوجد خصم:</td>
            @endif
                <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">مجموع صافي القلم:</td>
            <td style="text-align: center;border: 1px solid black;" ><?php echo number_format($returnSaleInvoice->total_net_price, 3, '.', ',') ?></td>
        </tr>
        <tr>
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black;background-color: #f2f2f2;" colspan="2">مجموع الكميات:</td>
            <td style="text-align: center;border: 1px solid black;" colspan="2">
               @foreach ($unitCounts as $unitCount)      
                         {{ $unitCount['name'] }}: {{ $unitCount['count'] }}
                 @endforeach
             </td>
        </tr>
    </table>
</body>

</html>
