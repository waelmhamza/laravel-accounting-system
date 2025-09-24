<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير المصروف</title>
</head>

<body>
        <h1>تقرير المصروف</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <tr></tr>
                <tr>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">عملة التقرير: {{ $reportCurrency }}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;" >عملة البيانات: {{ $dataCurrency}}</th>
                 <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">من تاريخ: {{ $fromDate}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">إلى تاريخ: {{ $toDate}}</th>
            </tr>
            <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">التصنيف: {{ $category}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">الصندوق: {{ $box}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;" colspan="2">بيان السند: {{ $statement}}</th>
            </tr>
                <tr></tr>

  <table>
                <thead>
                    <tr>
                        <th  style="text-align: center; font-weight: bold;border: 1px solid black;">التاريخ</th>
       
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;"> رقم السند</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;" >التصنيف</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;" >العملة</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;">المبلغ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($expensesBonds as $expensesBond)
                     <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$expensesBond['date']}}</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$expensesBond['name']}} {{$expensesBond['code']}}</td>        
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                                @if ($expensesBond['category_id'])
                                {{$expensesBond['category']['name']}}</td>
                                @else
                                    لايوجد
                                @endif
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$expensesBond['currency']['name']}}</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($expensesBond['amount'], 3, '.', ',')}}</td>

                        </tr>
                    @endforeach
                </tbody>

            </table>
                <p class="total">المجموع: {{ number_format($totalAmount, 3, '.', ',') }}</p>

        </body>

</html>
