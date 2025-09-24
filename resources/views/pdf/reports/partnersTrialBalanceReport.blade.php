    <!DOCTYPE html>
    <html lang="ar">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta http-equiv="X-UA-Compatible" content="ie=edge">
        <title>تقرير ميزانية الشركاء</title>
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
            flex-basis: calc(33.33% - 10px);
            /* Adjust the width based on your preference */
            margin-bottom: 10px;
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
                <h1>تقرير ميزانية الشركاء </h1>
            </div>
            <div class="basic-info">
                <div class="item">
                    <label>تاريخ التصدير:</label>
                    <span>{{ now()->toDateString() }}</span>
                </div>

                <div class="item">
                    <label>عملة التقرير:</label>
                    <span>{{ $report_currency }}</span>

                </div>

                <div class="item">
                    <label>عملة البيانات:</label>

                    <span>{{ $data_currency }}</span>

                </div>


                <div class="item">
                    <label>التصنيف:</label>
                    <span>{{ $category }}</span>

                </div>


                <div class="item">
                    <label>السعر:</label>
                    <span>{{ $price_type }}</span>

                </div>

            </div>
            <div class="details">
                <table>
                    <thead>
                        <tr>
                            <th colspan="2">البيان</th>
                            <th colspan="2">مدين</th>
                            <th colspan="2">دائن</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style="text-align: center;" colspan="2">الزبائن إفرادي</td>
                            @if (isset($data['debtor']['customers']))
                                <td style="text-align: center;" colspan="2">
                                    {{ number_format($data['debtor']['customers']['total_balance'], 3, '.', ',') }}</td>
                                <td style="text-align: center;" colspan="2">-</td>
                            @else
                                <td style="text-align: center;" colspan="2">-</td>
                                <td style="text-align: center;" colspan="2">
                                    {{ number_format($data['lender']['customers']['total_balance'], 3, '.', ',') }}</td>
                            @endif
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">الموردين إفرادي</td>
                            @if (isset($data['debtor']['suppliers']))
                                <td style="text-align: center;" colspan="2">
                                    {{ number_format($data['debtor']['suppliers']['total_balance'], 3, '.', ',') }}</td>
                                <td style="text-align: center;" colspan="2">-</td>
                            @else
                                <td style="text-align: center;" colspan="2">-</td>
                                <td style="text-align: center;" colspan="2">
                                    {{ number_format($data['lender']['suppliers']['total_balance'], 3, '.', ',') }}</td>
                            @endif
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">صناديق</td>
                            @if (isset($data['debtor']['boxes']))
                                <td style="text-align: center;" colspan="2">
                                    {{ number_format($data['debtor']['boxes']['boxes_balance'], 3, '.', ',') }}</td>
                                <td style="text-align: center;" colspan="2">-</td>
                            @else
                                <td style="text-align: center;" colspan="2">-</td>
                                <td style="text-align: center;" colspan="2">
                                    {{ number_format($data['lender']['boxes']['boxes_balance'], 3, '.', ',') }}</td>
                            @endif
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">مشتريات</td>
                            <td style="text-align: center;" colspan="2">
                                {{ number_format($data['debtor']['purchase_invoices']['totalNetPrice'], 3, '.', ',') }}
                            </td>
                            <td style="text-align: center;" colspan="2">-</td>
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">مرتجع مشتريات</td>
                            <td style="text-align: center;" colspan="2">-</td>
                            <td style="text-align: center;" colspan="2">
                                {{ number_format($data['lender']['return_purchase_invoices']['totalNetPrice'], 3, '.', ',') }}
                            </td>
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">مبيعات</td>
                            <td style="text-align: center;" colspan="2">-</td>
                            <td style="text-align: center;" colspan="2">
                                {{ number_format($data['lender']['sale_invoices']['totalNetPrice'], 3, '.', ',') }}
                            </td>
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">مرتجع مبيعات</td>
                            <td style="text-align: center;" colspan="2">
                                {{ number_format($data['debtor']['return_sale_invoices']['totalNetPrice'], 3, '.', ',') }}
                            </td>
                            <td style="text-align: center;" colspan="2">-</td>
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">بضاعة أول مدة</td>
                            <td style="text-align: center;" colspan="2">
                                {{ number_format($data['debtor']['first_term_invoices']['first_term_invoices_balance'], 3, '.', ',') }}
                            </td>
                            <td style="text-align: center;" colspan="2">-</td>
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">مسحوبات شخصية</td>
                            <td style="text-align: center;" colspan="2">
                                {{ number_format($data['debtor']['personal_expenses']['personal_expenses_balance'], 3, '.', ',') }}
                            </td>
                            <td style="text-align: center;" colspan="2">-</td>
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">فروقات المبيعات</td>
                            @if (isset($data['debtor']['difference_bonds']))
                                <td style="text-align: center;" colspan="2">
                                    {{ number_format($data['debtor']['difference_bonds'], 3, '.', ',') }}</td>
                                <td style="text-align: center;" colspan="2">-</td>
                            @else
                                <td style="text-align: center;" colspan="2">-</td>
                                <td style="text-align: center;" colspan="2">
                                    {{ number_format($data['lender']['difference_bonds'], 3, '.', ',') }}</td>
                            @endif
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">حسم ممنوح</td>
                            <td style="text-align: center;" colspan="2">
                                {{ number_format($data['debtor']['given_discounts']['totalAmount'], 3, '.', ',') }}
                            </td>
                            <td style="text-align: center;" colspan="2">-</td>
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">حسم مكتسب</td>
                            <td style="text-align: center;" colspan="2">-</td>
                            <td style="text-align: center;" colspan="2">
                                {{ number_format($data['lender']['gain_discounts']['totalAmount'], 3, '.', ',') }}</td>
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">مصاريف مختلفة</td>
                            <td style="text-align: center;" colspan="2">
                                {{ number_format($data['debtor']['expenses']['totalAmount'], 3, '.', ',') }}</td>
                            <td style="text-align: center;" colspan="2">-</td>

                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">المجموع</td>
                            <td style="text-align: center;" colspan="2">
                                {{ number_format($data['debtor']['total'], 3, '.', ',') }}</td>
                            <td style="text-align: center;" colspan="2">
                                {{ number_format($data['lender']['total'], 3, '.', ',') }}</td>
                        </tr>

                        <tr>
                            <td style="text-align: center;" colspan="2">الفرق</td>
                            @if ($data['difference'] > 0)
                                <td style="text-align: center;background:#00FF00 " colspan="4"> ربح
                                    {{ number_format($data['difference'], 3, '.', ',') }} </td>
                            @else
                                <td style="text-align: center;background:#FF0000 " colspan="4"> خسارة
                                    {{ number_format($data['difference'], 3, '.', ',') }}</td>
                            @endif
                        </tr>

                    </tbody>
                </table>
            </div>
        </div>
  <div class="container">
        <div class="details">
            <table>
                <thead>
                    <tr>
                        <th colspan="10">الشركاء</th>
                    </tr>
                    <tr>
                        <th colspan="2">الاسم</th>
                        <th colspan="2">نسبة الشراكة</th>
                        <th colspan="2">الحصة</th>
                        <th colspan="2">المسحوبات</th>
                        <th colspan="2">المسحوبات المتاحة</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data['partners'] as $partner)
                        <tr>
                            <td colspan="2" style="text-align: center;">{{ $partner['name'] }}</td>
                            <td colspan="2" style="text-align: center;">{{ $partner['percent_discount'] . '%' }}
                            </td>
                            <td colspan="2" style="text-align: center;">
                                {{ number_format($partner['share'], 3, '.', ',') }}</td>
                                <td colspan="2" style="text-align: center;">{{ number_format($partner['expenses'], 3, '.', ',') }}</td>
                                <td colspan="2" style="text-align: center;">{{ number_format($partner['available_expenses_amount'], 3, '.', ',') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    </body>

    </html>
