<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>فاتورة</title>
</head>

<body>
    <table style="border-collapse: collapse; width: 100%">
        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="2">تاريخ التصدير: <?php echo date('Y-m-d'); ?></th>
                 <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="2">رقم الطلب: <?php echo $InOutStorehouse->code; ?></th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="2">تاريخ الطلب: <?php echo $InOutStorehouse->date; ?></th>
           
                  @if ($InOutStorehouse->type==1)
                    <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                    colspan="2">اسم المورد: <?php echo $InOutStorehouse->supplier->name; ?></th>
                @else
                       <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                    colspan="2">اسم الزبون: <?php echo $InOutStorehouse->customer->name; ?></th>
                @endif
         

        </tr>

        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="14">المواد</th>
        </tr>
        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="4">اسم المادة</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="4">اسم الصنف</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="2">الكمية</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="2">الواحدة</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="2">ملاحظات</th>
        </tr>

        <?php foreach ($InOutStorehouse->products as $product): ?>
        <tr>
            <td style="text-align: center;border: 1px solid black;" colspan="4"><?php echo $product->name; ?></td>
            <td style="text-align: center;border: 1px solid black;" colspan="4"><?php echo $product->category->name; ?></td>
            <td style="text-align: center;border: 1px solid black;" colspan="2"><?php echo $product->pivot->quantity; ?></td>
            <td style="text-align: center;border: 1px solid black;" colspan="2"><?php echo $product->unit->name; ?></td>
            <td style="text-align: center;border: 1px solid black;" colspan="2"><?php echo $product->pivot->note; ?></td>
        </tr>
        <?php endforeach; ?>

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
