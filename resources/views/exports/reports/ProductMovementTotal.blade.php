<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير حركة مادة</title>
</head>

<body>
    <h1>تقرير حركة مادة {{$product->name}}</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>

            <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">التاريخ</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">البيان</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">اسم الزبون/المورد</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">إدخالات</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">إخراجات</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">الرصيد</th>
            </tr>
        </thead>
        <tbody>
         @foreach ($invoices as $arr)
                        <tr>
                            <td style="text-align: center; border: 1px solid black;" >{{$arr['date']}}</td>
                            <td style="text-align: center;border: 1px solid black;" >{{$arr['statement']}} {{$arr['code']}}</td>
                            <td style="text-align: center;border: 1px solid black;" >{{$arr['name']}}</td>
                            <td style="text-align: center;border: 1px solid black;" >{{number_format($arr['entries'], 3, '.', ',')}}</td> 
                            <td style="text-align: center;border: 1px solid black;" >{{number_format($arr['outputs'], 3, '.', ',')}}</td> 
                            <td style="text-align: center;border: 1px solid black;" >{{number_format($arr['balance'], 3, '.', ',')}}</td> 
                        </tr>
                    @endforeach
        </tbody>
    </table>
</body>

</html>
