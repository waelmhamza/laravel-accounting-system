<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير مسحوبات شخصية</title>
</head>

<body>
        <h1>تقرير مسحوبات شخصية</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <tr></tr>
                <tr>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">عملة التقرير: {{ $reportCurrency }}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;" >عملة البيانات: {{ $dataCurrency}}</th>
                 <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">من تاريخ: {{ $fromDate}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">إلى تاريخ: {{ $toDate}}</th>
            </tr>
            <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;" colspan="2">الصندوق: {{ $box}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;" colspan="2">اسم الساحب: {{ $PersonFirstName }} {{$PersonLastName}}</th>
            </tr>
                <tr></tr>

  <table>
                <thead>
                    <tr>
                        <th  style="text-align: center; font-weight: bold;border: 1px solid black;">التاريخ</th>
       
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;"> رقم السند</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;" >العملة</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;">المبلغ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($PersonalExpensesBonds as $PersonalExpensesBond)
                     <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$PersonalExpensesBond['date']}}</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$PersonalExpensesBond['name']}} {{$PersonalExpensesBond['code']}}</td>        
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$PersonalExpensesBond['currency']['name']}}</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($PersonalExpensesBond['amount'], 3, '.', ',')}}</td>

                        </tr>
                    @endforeach
                </tbody>

            </table>
                <p class="total">المجموع: {{ number_format($totalAmount, 3, '.', ',') }}</p>

        </body>

</html>
