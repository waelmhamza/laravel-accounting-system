<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير عدد أيام المبيعات المعلقة</title>
</head>

<body>
    <h1>تقرير عدد أيام المبيعات المعلقة</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">التصنيف: {{ $category }}</th>
            </tr>
            <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">الزبون</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">المدين</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">الرصيد</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">DSO</th>
            </tr>
        </thead>
        <tbody>
         @foreach ($customers as $customer)
                        <tr>
                            <td style="text-align: center; border: 1px solid black;" >{{$customer['name']}}</td>
                            <td style="text-align: center;border: 1px solid black;" >{{number_format($customer['total_debtor'], 3, '.', ',')}}</td> 
                            <td style="text-align: center;border: 1px solid black;" >{{number_format($customer['balance'], 3, '.', ',')}}</td> 
                            <td style="text-align: center;border: 1px solid black;" >{{number_format($customer['dso'], 3, '.', ',')}}</td> 
                        </tr>
                    @endforeach
        </tbody>
    </table>
</body>

</html>
