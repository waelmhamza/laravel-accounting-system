<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير الحوالات</title>
</head>

<body>
        <h1>تقرير الحوالات</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <tr></tr>
            <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">من تاريخ: {{ $fromDate}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">إلى تاريخ: {{ $toDate}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">الصندوق: {{ $box}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">المستخدم: {{ $user}}</th>
            </tr>
        <tr></tr>
  <table>
                <thead>
                    <tr>
                        <th  style="text-align: center; font-weight: bold;border: 1px solid black;">التاريخ</th>
       
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;"> رقم الفاتورة</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;" >الزبون</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;">قيمة الحوالة</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data as $element)
                     <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$element['date']}}</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;"> {{$element['code']}}</td>        
         
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$element['customer']['name']}}</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($element['moneyTransfers'][0]['amount'], 3, '.', ',')}}</td>

                        </tr>
                    @endforeach
                </tbody>

            </table>

        </body>

</html>
