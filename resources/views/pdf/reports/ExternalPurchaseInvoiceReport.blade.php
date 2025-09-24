<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>تقرير المصروف</title>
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
        }

        .basic-info label {
            font-weight: bold;
            color: #555555;
            /* Dark gray label text */
        }

        .basic-info span {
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

        /* Style for the QR code */
        .qr-code {
            text-align: center;
            margin-top: 20px;
        }

        .qr-code img {
            width: 200px;
            /* Adjust as needed */
        }

        /* Style for the unit counts section */
        .unit-counts {
            margin-top: 20px;
            border-top: 1px solid #dddddd;
            padding-top: 20px;
        }

        .unit-counts h2 {
            font-size: 18px;
            margin-bottom: 10px;
        }

        .unit-counts ul {
            list-style-type: none;
            padding: 0;
            margin: 0;
        }

        .unit-counts li {
            margin-bottom: 5px;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>تقرير فاتورة الشراء الخارجية رقم {{$purchaseInvoice->code}} </h1>
        </div>


               <div class="basic-info">
                      <div class="item">
                <label>تاريخ التصدير:</label>
                <span>{{ now()->toDateString() }}</span>
            </div>
             <div class="item">
                <label>عملة الفاتورة:</label>
                <span>{{ $purchaseInvoice->currency->name }}</span>
            
            </div>

            <div class="item">
                <label>مجموع صافي القلم:</label>
            
                <span>{{number_format($purchaseInvoice->total_net_price, 3, '.', ',')}}</span>
            
            </div>

               <div class="item">
                <label>تقفيط الفاتورة:</label>
            
                <span>{{ $purchaseInvoice->total_net_price_name }}</span>
            
            </div>
            
         


        </div>
        <div class="details">
            <table>
                <thead>
                    <tr>

                        <th colspan="2">التاريخ</th>
                        <th colspan="2">رقم السند</th>
                        <th colspan="2">بيان السند</th>
                        <th colspan="2">المبلغ</th>
                        <th colspan="2">العملة</th>
                        <th colspan="2">التصنيف</th>
                        <th colspan="2">الصندوق</th>


                    </tr>
                </thead>
                <tbody>
                    @foreach ($expensesBonds as $expensesBond)
                        <tr>
                            <td colspan="2" style="text-align: center;">{{ $expensesBond['date'] }}</td>
                            <td colspan="2" style="text-align: center;"> {{ $expensesBond['code'] }} </td>
                            <td colspan="2">
                                @if ($expensesBond['statement_id'])
                                    {{ $expensesBond['statement']['name'] }}
                                @else
                                    لا يوجد
                                @endif
                            </td>
                            <td colspan="2" style="text-align: center;">
                                {{ number_format($expensesBond['amount'], 3, '.', ',') }}</td>
                            <td colspan="2" style="text-align: center;">{{ $expensesBond['currency']['name'] }}</td>
                            <td colspan="2" style="text-align: center;">
                                @if ($expensesBond['category_id'])
                                    {{ $expensesBond['category']['name'] }}
                                @else
                                    لا يوجد
                                @endif
                            </td>

                            <td colspan="2" style="text-align: center;">{{ $expensesBond['box']['name'] }}</td>

                        </tr>
                    @endforeach
                </tbody>

            </table>


        </div>
        <div class="footer">
            <p>مجموع السندات : {{ number_format($totalAmaount, 3, '.', ',') }}  {{ $purchaseInvoice->currency->name }}</p>
            <p>المجموع : {{ number_format($totalAmaount+ $purchaseInvoice->total_net_price, 3, '.', ',') }}  {{ $purchaseInvoice->currency->name }}</p>
        </div>

    </div>
</body>

</html>
