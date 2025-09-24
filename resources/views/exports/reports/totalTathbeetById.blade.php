<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير إجمالي تثبيت</title>
</head>

<body>
    <h3>تقرير إجمالي تثبيت رقم : {{ $tathbeet->number }}</h3>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th>تاريخ التثبيت: {{ $tathbeet->date}}</th>
                <th>نوع التثبيت:
                @if ($tathbeet->type == 1)
                    <span>تثبيت قيمة</span>
                @else
                    <span>تثبيت كمية</span>
                @endif
            </th>

                  <th>قيمة التثبيت:{{ number_format($tathbeet->value, 3, '.', ',') }}</th>
                  <th>عملة التثبيت: {{ $tathbeet->currency->name}}</th>
                  <th>واحدة التثبيت: {{ $tathbeet->unit->name}}</th>
                  <th>حسم التثبيت: {{  $tathbeet->discount ? $tathbeet->discount : 'لايوجد'}}</th>
            </tr>

            <tr>
            
                <th  style="text-align: center;  font-weight: bold">إجمالي كمية المسحوبات</th>
                <th style="text-align: center;  font-weight: bold">إجمالي قيمة المسحوبات</th>
                <th style="text-align: center;  font-weight: bold">إجمالي قيمة المدفوعات</th>
                <th style="text-align: center;  font-weight: bold">الباقي من التثبيت</th>
                <th style="text-align: center;  font-weight: bold">المبالغ الواجب دفعها</th>

            </tr>
        </thead>
        <tbody>
                <tr>
                    <td style="text-align: center;" >{{$tathbeet->totalQuantity}}</td> 
                    <td style="text-align: center;">{{number_format($tathbeet->totalPayBonds, 3, '.', ',')}}</td> 
                    <td style="text-align: center;">{{number_format($tathbeet->totalpurchaseInvoices, 3, '.', ',')}}</td> 
                    <td style="text-align: center;">{{number_format($tathbeet->amountToBePaid, 3, '.', ',')}}</td> 
                    <td style="text-align: center;">{{number_format($tathbeet->restTathbeet, 3, '.', ',')}}</td> 
                </tr>
        </tbody>
        
    </table>

</body>

</html>
