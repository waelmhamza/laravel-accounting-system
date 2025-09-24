<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير إجمالي التثبيتات</title>
</head>

<body>
    <h2>تقرير إجمالي التثبيتات</h2>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th>عملة التقرير: {{ $reportCurrency}}</th>
                <th>عملة الفواتير: {{ $tathbeetsCurrency}}</th>
                  <th>الصنف: {{ $category}}</th>
            </tr>

            <tr>
            
                <th  style="text-align: center;  font-weight: bold">رقم التثبيت</th>
                <th style="text-align: center;  font-weight: bold">تاريخ التثبيت</th>
                <th style="text-align: center;  font-weight: bold">كمية التثبيت</th>
                <th style="text-align: center;  font-weight: bold">حسم التثبيت</th>
                <th style="text-align: center;  font-weight: bold">قيمة التثبيت</th>
                <th style="text-align: center;  font-weight: bold">إجمالي قيمة المدفوعات</th>
                <th style="text-align: center;  font-weight: bold">إجمالي قيمة المسحوبات</th>
                <th style="text-align: center;  font-weight: bold">المبالغ الواجب دفعها</th>
                <th style="text-align: center;  font-weight: bold">الرصيد</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($tathbeets as $tathbeet)
                <tr>
                    <td style="text-align: center;" >{{$tathbeet->number}}</td> 
                    <td style="text-align: center;">{{$tathbeet->date}}</td> 
                    <td style="text-align: center;">{{$tathbeet->quantity}}</td> 
                    <td style="text-align: center;">{{$tathbeet->discount}}</td> 
                    <td style="text-align: center;">{{number_format($tathbeet->value, 3, '.', ',')}}</td> 
                    <td style="text-align: center;">{{number_format($tathbeet->totalPayBonds, 3, '.', ',')}}</td> 
                    <td style="text-align: center;">{{number_format($tathbeet->totalpurchaseInvoices, 3, '.', ',')}}</td> 
                    <td style="text-align: center;">{{number_format($tathbeet->amountToBePaid, 3, '.', ',')}}</td> 
                    <td style="text-align: center;">{{number_format($tathbeet->balance, 3, '.', ',')}}</td> 
                </tr>
                
            @endforeach
            <tr>
                    <th style="text-align: center;  font-weight: bold" colspan="5">الرصيد</th>
                    <td >{{number_format($sumTotalPayBond, 3, '.', ',')}}</td>
                    <td >{{number_format($sumTotalPurchase, 3, '.', ',')}}</td>
                    <td >{{number_format($sumAmountToBePaid, 3, '.', ',')}}</td>
                    <td >{{number_format($sumBalance, 3, '.', ',')}}</td>
            
                </tr>
        </tbody>
        
    </table>

</body>

</html>
