<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير الزبون</title>
</head>

<body>
    <h1>تقرير الزبون {{$customer}}</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">عملة التقرير: {{ $reportCurrency}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">عملة البيانات: {{ $dataCurrency}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">من تاريخ: {{ $fromDate}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">إلى تاريخ: {{ $toDate}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">التصنيف: {{ $category }}</th>
                                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">السند:
                                    @if($payBonds==1)
                                    سند دفع
                                    @elseif($payBonds==2)
                                    سند قبض
                                    @elseif($payBonds==3)
                                    سند حسم ممنوح
                                    @elseif($payBonds==4)
                                    سند فرق حساب
                                    @endif
                                </th>
                                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">مع مطابقة:
                                    @if ($matching==1)
                                    نعم
                                    @else
                                    لا
                                    @endif</th>

            </tr>
            <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">التاريخ</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">البيان</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">بيان الحركة</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">مدين</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">دائن</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">الرصيد</th>
            </tr>
        </thead>
        <tbody>
         @foreach ($data as $arr)
                        <tr>
                            <td style="text-align: center; border: 1px solid black;" >{{$arr['date']}}</td>
                            <td style="text-align: center;border: 1px solid black;" >{{$arr['name']}} :{{$arr['code']}}</td>
                            <td style="text-align: center;border: 1px solid black;" >{{$arr['statement']}}</td>

                            <td style="text-align: center;border: 1px solid black;" >{{number_format($arr['debtor'], 3, '.', ',')}}</td> 
                            <td style="text-align: center;border: 1px solid black;" >{{number_format($arr['lender'], 3, '.', ',')}}</td> 
                            <td style="text-align: center;border: 1px solid black;" >{{number_format($arr['balance'], 3, '.', ',')}}</td> 
                        </tr>
                    @endforeach
                <tr>
                    <td style="text-align: center; border: 1px solid black;" colspan="3">الإجمالي</td>
                    <td style="text-align: center;border: 1px solid black;" colspan="1">{{number_format($totalDebtor, 3, '.', ',')  }}</td>
                    <td style="text-align: center;border: 1px solid black;" colspan="1">{{number_format($totalLender, 3, '.', ',') }}</td>
                    <td style="text-align: center;border: 1px solid black;" colspan="1">{{ number_format($totalBalance, 3, '.', ',') }}</td>
                </tr>
        </tbody>
    </table>
</body>

</html>
