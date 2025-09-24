<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>فاتورة تسوية جردية</title>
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
            <h1>فاتورة تسوية جردية {{ $storehouseEquality->code }}</h1>
        </div>
        <div class="basic-info">
            <div class="item">
                <label>تاريخ التصدير:</label>
                <span>{{ now()->toDateString() }}</span>
            </div>

            <div class="item">
                <label>تاريخ الفاتورة:</label>
                <span>{{ $storehouseEquality->date }}</span>
            </div>

            <div class="item">
                <label>عملة الفاتورة:</label>
                <span>{{ $storehouseEquality->currency->name }}</span>
            </div>

            <div class="item">
                <label>مستودع:</label>
                <span>{{ $storehouseEquality->storehouse->name }}</span>
            </div>

            <div class="item">
                <label>نوع سعر الفاتورة:</label>
                <span>{{ $storehouseEquality->priceType->type }}</span>
            </div>


            @if ($storehouseEquality->note)
                <div class="item">
                    <label>الملاحظات:</label>
                    <span>{{ $storehouseEquality->note }}</span>
                </div>
            @endif

        </div>
        <div class="details">
            <table>
                <thead>
                    <tr>
                        <th>اسم المادة</th>
                        <th>السعر</th>
                        <th>الكمية</th>
                        <th>الواحدة</th>
                        <th>صافي القلم</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($storehouseEquality->products as $product)
                        <tr>
                            <td>{{ $product->name }}</td>
                            <td>{{ number_format($product->pivot->price, 3, '.', ',') }}</td>
                            <td>{{ number_format($product->pivot->quantity, 3, '.', ',') }}</td>
                            <td>{{ $product->unit->name }}</td>
                            <td>{{ number_format($product->pivot->net_price, 3, '.', ',') }}</td>
                        </tr>
                    @endforeach
                </tbody>

            </table>

            <table>
                <thead>
                    <tr>
                        <th>الكميات</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($unitCounts as $unitCount)
                        <tr>
                            <td style="text-align: center">{{ $unitCount['name'] }}: {{ $unitCount['count'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="footer">
            <div class="item">
                @if ($storehouseEquality->percent_discount)
                    <label>النسبة المئوية%:</label>
                    <span>{{ number_format($storehouseEquality->percent_discount, 3, '.', ',') }}</span>
                @elseif($storehouseEquality->const_discount)
                    <label>الرقم الثابت:</label>
                    <span>{{ number_format($storehouseEquality->const_discount, 3, '.', ',') }}</span>
                @else
                    <label>لا يوجد خصم</label>
                @endif
                &nbsp;&nbsp;&nbsp;
                <label>صافي قلم الفاتورة:</label>
                <span>{{ number_format($storehouseEquality->total_net_price, 3, '.', ',') }}</span>
            </div>
                    <div class="item">
                <label>تفقيط الفاتورة:</label>
                <span>{{ $storehouseEquality->total_net_price_name }}</span>
            </div>
        </div>
        <!-- QR code section -->
        <div class="qr-code">
            {!! $qrCode !!} <!-- Display the QR code -->
        </div>


    </div>
</body>

</html>
