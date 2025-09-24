<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير الزبائن</title>
</head>

<body>
    <h1>تقرير الزبائن</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th  style="text-align: center;  font-weight: bold ;border: 1px solid black;" >عملة التقرير: {{ $reportCurrency}}</th>
                <th  style="text-align: center;  font-weight: bold;border: 1px solid black; ">عملة البيانات: {{ $dataCurrency}}</th>
                <th  style="text-align: center;  font-weight: bold;border: 1px solid black; ">نوع الحسومات:
                     @if ($typeSales==1)
                        <span>مكتبسة</span>
                    @else
                         <span>ممنوحة</span>
                    @endif</th>
                     <th  style="text-align: center;  font-weight: bold;border: 1px solid black; ">الزبون: {{ $customer}}</th>
                     <th  style="text-align: center;  font-weight: bold;border: 1px solid black; ">المورد: {{ $supplier}}</th>

            </tr>
                <tr></tr>
            <tr>
                <th  style="text-align: center;  font-weight: bold;border: 1px solid black; ">التاريخ</th>
                <th  style="text-align: center;  font-weight: bold ;border: 1px solid black;">البيان</th>
                <th  style="text-align: center;  font-weight: bold ;border: 1px solid black;">الزبون/المورد</th>
                <th  style="text-align: center;  font-weight: bold ;border: 1px solid black;">العملة</th>
                <th  style="text-align: center;  font-weight: bold ;border: 1px solid black;">المبلغ</th>
            </tr>
        </thead>
 
        <tbody>
            @foreach ($sales as $arr)
            <tr>
                <td  style="text-align: center; ;border: 1px solid black;">{{$arr['date']}}</td>
                <td  style="text-align: center; ;border: 1px solid black;">{{$arr['name'] }} {{$arr['code']}}</td>
                <td  style="text-align: center; ;border: 1px solid black;">     
                     @if ($typeSales==1)
                     {{$arr['supplier']['name']}}  
                     @else
                    {{$arr['customer']['name']}} 
                     @endif
                </td>
                <td  style="text-align: center; ;border: 1px solid black;">{{$arr->currency->name}}</td>
                <td   style="text-align: center; ;border: 1px solid black;">{{  number_format($arr['amount'], 3, '.', ',')}}</td>     
            </tr>
            @endforeach

        </tbody>
    </table>
</body>

</html>