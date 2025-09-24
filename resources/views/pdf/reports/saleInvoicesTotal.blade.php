<!DOCTYPE html>
<html lang="ar">

<head>
    <title>تقرير إجمالي فواتير المبيع</title>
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
            text-align: center;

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
            <h1>تقرير إجمالي فواتير المبيع</h1>
        </div>
        <div class="basic-info">
            <div class="item">
                <label>تاريخ التصدير:</label>
                <span>{{ now()->toDateString() }}</span>
            </div>
            <p><strong>فلاتر التقرير:</strong></p>
            <div class="item">
                <label>عملة التقرير:</label>
                <span>{{ $filters['reportCurrency'] }}</span>
            </div>
            <div class="item">
                <label>عملة الفواتير:</label>
                <span>{{ $filters['invoicesCurrency'] }}</span>
            </div>
            <div class="item">
                <label>من تاريخ:</label>
                <span>{{ $filters['fromDate'] }}</span>
            </div>
            <div class="item">
                <label>إلى تاريخ:</label>
                <span>{{ $filters['toDate'] }}</span>
            </div>
            <div class="item">
                <label>حالة الفواتير:</label>
                <span>
                    @if ($filters['status'] == 1)
                        {{ 'نقدي' }}
                    @elseif ($filters['status'] == 2)
                        {{ 'آجل' }}
                    @elseif ($filters['status'] == 3)
                        {{ 'حوالة' }}
                    @else
                        {{ 'بنك' }}
                    @endif
                </span>
            </div>
            <div class="item">
                <label>الصنف:</label>
                <span>{{ $filters['category'] }}</span>
            </div>
            <div class="item">
                <label>المادة:</label>
                <span>{{ $filters['product'] }}</span>
            </div>
            <div class="item">
                <label>الزبون:</label>
                <span>{{ $filters['customer'] }}</span>
            </div>
            <div class="item">
                <label>المستودع:</label>
                <span>{{ $filters['storehouse'] }}</span>
            </div>
        </div>
        <div class="details">
            <table>
                <thead>
                    <tr>
                        <th style="text-align: center; font-weight: bold">رقم الفاتورة</th>
                        <th style="text-align: center; font-weight: bold">التاريخ</th>
                        <th style="text-align: center; font-weight: bold">حالة الفاتورة</th>
                        <th style="text-align: center; font-weight: bold">اسم الزبون</th>
                        <th style="text-align: center; font-weight: bold">اسم العملة</th>
                        <th style="text-align: center; font-weight: bold">اسم المستودع</th>
                        <th style="text-align: center; font-weight: bold">صافي الفاتورة</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($saleInvoices as $invoice)
                        <tr>
                            <td>{{ $invoice['code'] }}</td>
                            <td>{{ $invoice['date'] }}</td>
                            <td>
                            @if ($invoice['status'] == 1)
                                {{'نقدي'}}
                            @elseif($invoice['status']==2)
                                {{'آجل'}}
                            @elseif($invoice['status']==3)
                                {{'حوالة'}}
                            @else
                                {{'بنك'}}
                            @endif
                            </td>
                            <td>{{ $invoice['customer']['name'] }}</td>
                            <td>{{ $invoice['currency']['name'] }}</td>
                            <td>{{ $invoice['storehouse']['name'] }}</td>
                            <td>{{ number_format($invoice['total_net_price'], 3, '.', ',') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="footer">
            <p>مجموع صافي فواتير المبيع: {{ number_format($totalNetPrice, 3, '.', ',').' '.$moneyInWords }}</p>
        </div>
    </div>
</body>

</html>
