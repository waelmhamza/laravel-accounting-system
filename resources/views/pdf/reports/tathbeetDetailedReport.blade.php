
<!DOCTYPE html>
<html lang="ar">

<head>
    <title>تقرير تثبيت تفصيلي</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Cairo';
            direction: rtl;
            margin: 0;
            padding: 0;
            background-color: #ffffff;
            /* White background */
            color: #333333;
            /* Dark gray text */
        }

        .container {
            max-width: 800px;
            margin: auto;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
            margin-top: 20px;
            background-color: #f9f9f9;
            /* Light gray container background */
        }

        .header {
            text-align: center;
            margin-bottom: 20px;
            padding: 20px 0;
            /* Increased padding */
            background-color: #ffffff;
            /* White header background */
            color: #333333;
            /* Dark gray text */
            border-radius: 10px;
        }

        .header h1 {
            font-size: 24px;
            margin: 0;
        }

        .basic-info {
            margin-bottom: 20px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
        }

        .item {
            flex-basis: calc(33.333% - 20px);
            margin-bottom: 10px;
        }

        .item label {
            font-weight: bold;
            color: #555555;
            /* Dark gray label text */
        }

        .item span {
            color: #333333;
            /* Dark gray span text */
        }

        .details {
            margin-bottom: 20px;
        }

        .details table {
            width: 100%;
            border-collapse: collapse;
        }

        .details th,
        .details td {
            padding: 8px;
            border: 1px solid #dddddd;
            /* Light gray border */
        }

        .details th {
            background-color: #f2f2f2;
            /* Light gray header background */
            font-weight: bold;
            text-align: center;
        }

        .footer {
            text-align: center;
            margin-top: 20px;
            color: #666666;
            /* Gray footer text */
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>تقرير تثبيت تفصيلي رقم : {{ $tathbeet['number'] }}</h1>
        </div>
        <div class="basic-info">
            <div class="item">
                <label>تاريخ التقرير:</label>
                <span>{{ now()->toDateString() }}</span>
            </div>
            <div class="item">
                <label>تاريخ التثبيت:</label>
                <span>{{ $tathbeet['date'] }}</span>
            </div>
            <div class="item">
                <label>نوع التثبيت:</label>
                @if ($tathbeet['type'] == 1)
                    <span>تثبيت قيمة</span>
                @else
                    <span>تثبيت كمية</span>
                @endif
            </div>
            <div class="item">
                <label>قيمة التثبيت:</label>
                <span>{{ number_format($tathbeet['value'], 3, '.', ',') }}</span>
            </div>
            <div class="item">
                <label>عملة التثبيت:</label>
                <span>{{ $tathbeet['currency']['name'] }}</span>
            </div>
            <div class="item">
                <label>كمية التثبيت:</label>
                <span>{{ $tathbeet['quantity'] }}</span>
            </div>
            <div class="item">
                <label>واحدة التثبيت:</label>
                <span>{{ $tathbeet['unit']['name'] }}</span>
            </div>
            <div class="item">
                <label>حسم التثبيت:</label>
                <span>{{ $tathbeet['discount'] ? $tathbeet['discount'] : 'لايوجد' }}</span>
            </div>

        </div>  
        <div class="details">
            <table>
                <thead>
                    <tr>
                        <th style="text-align: center; font-weight: bold">التاريخ</th>
                        <th style="text-align: center; font-weight: bold">البيان</th>
                        <th style="text-align: center; font-weight: bold">مدين</th>
                        <th style="text-align: center; font-weight: bold">دائن</th>
                        <th style="text-align: center; font-weight: bold">الرصيد</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $cumulativeOutcome = 0;
                    @endphp
                    @foreach ($data as $item)
                        <tr>
                            <td style="text-align: center">{{ $item['date'] }}</td>
                            <td style="text-align: center">@if($item['type']=='payBond')
                                   سند دفع رقم {{$item['code']}}   
                            @else
                            فاتورة شراء رقم  {{$item['code']}} 
                            @endif</td>
                             <td style="text-align: center">
                                @if ($item['debtor']==0)
                                --- 
                                @else
                                    {{number_format($item['debtor'], 3, '.', ',')}}
                                @endif
                            </td>
                                <td style="text-align: center">
                                @if ($item['lender']==0)
                                --- 
                                @else
                                    {{number_format($item['lender'], 3, '.', ',')}}
                                @endif
                            </td>
                            <td style="text-align: center">{{ number_format($item['balance'], 3, '.', ',') }}</td>


                        </tr>
                    @endforeach

                    <tr>
                        <td colspan="2" style="text-align: center">الإجمالي</td>
                        <td style="text-align: center">{{number_format($totalDebtor, 3, '.', ',')}}</td>
                        <td style="text-align: center">{{number_format($totalLender, 3, '.', ',')}}</td>
                        <td style="text-align: center">{{number_format($totalBalance, 3, '.', ',')}}</td>
                    </tr>
                </tbody>    


            </table>
        </div>
    </div>
</body>

</html>

