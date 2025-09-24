    <!DOCTYPE html>
    <html lang="ar">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta http-equiv="X-UA-Compatible" content="ie=edge">
        <title>تقرير أرباح و خسائر الشركاء</title>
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
                <h1>تقرير أرباح و خسائر الشركاء </h1>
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
                            <th colspan="4">مدين</th>
                            <th colspan="4">دائن</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td colspan="2">بضاعة اول مدة</td>
                            <td colspan="2">{{ number_format($data['debtor']['totalFirstTermInvoices'], 3, '.', ',') }}</td>
                            <td colspan="2">بضاعة اخر مدة</td>
                            <td colspan="2">{{ number_format($data['lender']['totalLastTerm'], 3, '.', ',') }}</td>
                        </tr>

                        <tr>
                            @if (isset($data['lender']['totalDifferenceBonds']))
                                <td colspan="2"></td>
                                <td colspan="2"></td>
                                <td colspan="2">سندات فرق حساب</td>
                                <td colspan="2">{{ number_format($data['lender']['totalDifferenceBonds'], 3, '.', ',') }}
                                </td>
                            @else
                                <td colspan="2">سندات فرق حساب</td>
                                <td colspan="2">{{ number_format($data['debtor']['totalDifferenceBonds'], 3, '.', ',') }}
                                </td>
                                <td colspan="2"></td>
                                <td colspan="2"></td>
                            @endif
                        </tr>

                        <tr>
                            <td colspan="2">إجمالي المشتريات</td>
                            <td colspan="2">{{ number_format($data['debtor']['totalPurchaseInvoices'], 3, '.', ',') }}</td>
                            <td colspan="2">إجمالي المبيعات</td>
                            <td colspan="2">{{ number_format($data['lender']['totalSaleInvoices'], 3, '.', ',') }}</td>
                        </tr>

                        <tr>
                            <td colspan="2">إجمالي مرتجع المبيعات</td>
                            <td colspan="2">{{ number_format($data['debtor']['totalreturnSaleInvoices'], 3, '.', ',') }}
                            </td>
                            <td colspan="2">إجمالي مرتجع المشتريات</td>
                            <td colspan="2">{{ number_format($data['lender']['totalReturnPurchaseInvoices'], 3, '.', ',') }}
                            </td>
                        </tr>
                        <tr>
                            <td colspan="2">حسم ممنوح</td>
                            <td colspan="2">{{ number_format($data['debtor']['GivenDiscountBonds'], 3, '.', ',') }}</td>
                            <td colspan="2">حسم مكتسب</td>
                            <td colspan="2">{{ number_format($data['lender']['gainDiscountBonds'], 3, '.', ',') }}</td>
                        </tr>

                        <tr>
                            <td colspan="2">مصاريف مختلفة</td>
                            <td colspan="2">{{ number_format($data['debtor']['ExpensesReport'], 3, '.', ',') }}</td>
                            <td colspan="2"></td>
                            <td colspan="2"></td>
                        </tr>

                        <tr>
                            <td colspan="2">إجمالي المدين</td>
                            <td colspan="2">{{ number_format($data['totalDebtor'], 3, '.', ',') }}</td>
                            <td colspan="2">إجمالي الدائن</td>
                            <td colspan="2">{{ number_format($data['totalLender'], 3, '.', ',') }}</td>
                        </tr>

                        <tr>

                            <td colspan="4" style="text-align: center; font-weight:bold;">إجمالي الكلي</td>
                            <td colspan="2">{{ number_format($data['total'], 3, '.', ',') }}</td>
                            <td colspan="2"></td>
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
