<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>سند اول مدة</title>
</head>

<body>
    <table style="border-collapse: collapse; width: 100%">
        <tr>
               <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="2">تاريخ التصدير: <?php echo date('Y-m-d'); ?></th>
                <th style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;"
                colspan="2">رقم السند: <?php echo $firstTermBond->code; ?></th>
        </tr>
        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                colspan="2">الصنف: <?php echo $category; ?></th>
                
                 <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
                 colspan="2">العملة: <?php echo $currency; ?></th>

        </tr>

        <tr>
            <th  colspan="2"style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
               >مدين</th>
            <th colspan="2" style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;"
               >دائن</th>

        </tr>

        <tr>
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black;">رصيد الصندوق</td>
            <td style="text-align: center;border: 1px solid black;">{{ number_format($firstTermBond->box_balances, 3, '.', ',') }}</td>
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black;">رأس المال</td>
            <td style="text-align: center;border: 1px solid black;">{{ number_format($firstTermBond->capital, 3, '.', ',') }}</td>
        </tr>
            <tr>
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black;">رصيد الزبائن</td>
            <td style="text-align: center;border: 1px solid black;">{{ number_format($firstTermBond->customer_balances, 3, '.', ',') }}</td>
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black;">رصيد الموردين</td>
            <td style="text-align: center;border: 1px solid black;">{{ number_format($firstTermBond->supplier_balances, 3, '.', ',') }}</td>
        </tr>
            <tr>
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black;">قيمة بضاعة اول مدة</td>
            <td style="text-align: center;border: 1px solid black;">{{ number_format($firstTermBond->FirstProducts_balances, 3, '.', ',') }}</td>
            <td style="text-align: center;border: 1px solid black; font-weight: bold; border: 1px solid black;">مسحوبات الشركاء</td>
            <td style="text-align: center;border: 1px solid black;">{{ number_format($firstTermBond->partners_expenses, 3, '.', ',') }}</td>
        </tr>

    </table>
</body>

</html>
