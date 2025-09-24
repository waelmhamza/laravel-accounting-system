    <!DOCTYPE html>
    <html lang="ar">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta http-equiv="X-UA-Compatible" content="ie=edge">
        <title>تقرير الزبون</title>
        {{-- <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet"> --}}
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
                <h1>تقرير الزبون {{ $customer }} </h1>
            </div>
            <div class="basic-info">
                <div class="item">
                    <label>تاريخ التصدير:</label>
                    <span>{{ now()->toDateString() }}</span>
                </div>

                <div class="item">
                    <label>عملة التقرير:</label>

                    <span>{{ $reportCurrency }}</span>

                </div>

                <div class="item">
                    <label>عملة البيانات:</label>

                    <span>{{ $dataCurrency }}</span>

                </div>

                <div class="item">
                    <label>من التاريخ:</label>
                    <span>{{ $fromDate }}</span>

                </div>

                <div class="item">
                    <label>إلى التاريخ:</label>
                    <span>{{ $toDate }}</span>

                </div>

                <div class="item">
                    <label>التصنيف:</label>
                    <span>{{ $category }}</span>

                </div>

                <div class="item">
                    <label>السند:</label>
                    @if ($payBonds == 1)
                        <span>سند دفع</span>
                    @elseif($payBonds == 2)
                        <span>سند قبض</span>
                    @elseif($payBonds == 3)
                        <span>سند حسم ممنوح</span>
                    @elseif($payBonds == 4)
                        <span>سند فرق حساب</span>
                    @endif
                </div>
                <div>
                    <label>مع مطابقة:</label>
                    @if ($matching == 1)
                        <span>نعم</span>
                    @else
                        <span>لا</span>
                    @endif
                </div>
            </div>

            <div class="details">
                <table>
                    <thead>
                        <tr>
                            <th>التاريخ</th>
                            <th>البيان</th>
                            <th>بيان الحركة</th>
                            <th>مدين</th>
                            <th>دائن</th>
                            <th>الرصيد</th>
                        </tr>
                    </thead>
                    <tbody>

                        @foreach ($data['data']['data'] as $arr)
                            <tr>
                                <td>{{ $arr['date'] }}</td>
                                <td>{{ $arr['name'] }} :{{ $arr['code'] }}</td>
                                <td>{{ $arr['statement'] }}</td>
                                <td>{{ number_format($arr['debtor'], 3, '.', ',') }}</td>
                                <td>{{ number_format($arr['lender'], 3, '.', ',') }}</td>
                                <td>{{ number_format($arr['balance'], 3, '.', ',') }}</td>
                            </tr>
                            @if ($detailed && isset($arr['products']))
                                <tr>
                                    <td colspan="6">
                                        <table>
                                            <thead>
                                                <tr>
                                                    <th>اسم المنتج</th>
                                                    <th>السعر</th>
                                                    <th>الكمية</th>
                                                    <th>النسبة المئوية</th>
                                                    <th>الإجمالي</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($arr['products'] as $product)
                                                    <tr>
                                                        <td>{{ $product['name'] }}</td>
                                                        <td>{{ number_format($product['pivot']['price'], 3, '.', ',') }}
                                                        </td>
                                                        <td>{{ $product['pivot']['quantity'] }}</td>
                                                        <td>{{ $product['pivot']['percent_discount'] }}</td>
                                                        <td>{{ number_format($product['pivot']['net_price'], 3, '.', ',') }}
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                        <tr>
                            <th>الرصيد</th>
                            <td style="text-align: center;" colspan="5">
                                {{ number_format($data['data']['totalBalance'], 3, '.', ',') . ($moneyInWords ?? '') }}
                            </td>
                        </tr>


                    </tbody>



                </table>
            </div>


        </div>
    </body>

    </html>
