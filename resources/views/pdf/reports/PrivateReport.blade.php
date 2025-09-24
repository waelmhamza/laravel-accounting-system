    <!DOCTYPE html>
    <html lang="ar">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta http-equiv="X-UA-Compatible" content="ie=edge">
        <title>التقرير الخاص</title>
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
                <h1>التقرير الخاص </h1>
            </div>
            <div class="basic-info">
                <div class="item">
                    <label>تاريخ التصدير:</label>
                    <span>{{ now()->toDateString() }}</span>
                </div>

                <div class="item">
                    <label>العملة:</label>
                    <span>{{ $filter['currency'] }}</span>
                </div>

                <div class="item">
                    <label>السعر:</label>
                
                    <span>{{ $filter['price_type'] }}</span>
                
                </div>


                <div class="item">
                    <label>التصنيف:</label>
                    <span>{{ $filter['category'] }}</span>
                    
                </div>

            </div>
            <div class="details">
                <table>
                    <thead>
                        <tr>
                            <th colspan="2">البيان</th>
                            <th colspan="2">القيمة</th>
                            <th colspan="2"> سعر العملة: {{$filter['exchanges_currency']}}</th>
                            <th colspan="2">القيمة</th>
                        </tr>
                    </thead>
                    <tbody>      
                        <tr>
                            <td style="text-align: center;" colspan="2">رأس مال بداية المدة</td>
                            <td style="text-align: center;" colspan="2">{{number_format($table['first_term_capital']['value'], 3, '.', ',')}}</td>
                            <td style="text-align: center;" colspan="2">{{number_format($table['first_term_capital']['exchange'], 3, '.', ',')}}</td>
                            <td style="text-align: center;" colspan="2">{{number_format($table['first_term_capital']['final_value'], 3, '.', ',')}}</td>
                        </tr>
                         <tr>
                            <td colspan="2" style="text-align: center;">نتيجة الدخل الشهري</td>
                            <td colspan="2" style="text-align: center;">{{number_format($table['monthly_income_result']['value'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['monthly_income_result']['exchange'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['monthly_income_result']['final_value'], 3, '.', ',')}}</td>       
                        </tr>                    
                         <tr>
                            <td colspan="2" style="text-align: center;">رأس المال الحالي</td>
                            <td colspan="2" style="text-align: center;">{{number_format($table['current_capital']['value'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['current_capital']['exchange'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['current_capital']['final_value'], 3, '.', ',')}}</td>       
                        </tr>                    
                         <tr>
                            <td colspan="2" style="text-align: center;">قيمة التثبيتات</td>
                            <td colspan="2" style="text-align: center;">{{number_format($table['tathbeets']['value'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['tathbeets']['exchange'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['tathbeets']['final_value'], 3, '.', ',')}}</td>       
                        </tr>                    
                         <tr>
                            <td colspan="2" style="text-align: center;">قيمة المدفوعات</td>
                            <td colspan="2" style="text-align: center;">{{number_format($table['pay_bonds']['value'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['pay_bonds']['exchange'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['pay_bonds']['final_value'], 3, '.', ',')}}</td>       
                        </tr>                    
                         <tr>
                            <td colspan="2" style="text-align: center;">قيمة إجمالي المسحوبات</td>
                            <td colspan="2" style="text-align: center;">{{number_format($table['purchase_invoices']['value'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['purchase_invoices']['exchange'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['purchase_invoices']['final_value'], 3, '.', ',')}}</td>       
                        </tr>                    
                         <tr>
                            <td colspan="2" style="text-align: center;">الرصيد المدفوع الحقيقي</td>
                            <td colspan="2" style="text-align: center;">{{number_format($table['real_paid_balance']['value'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['real_paid_balance']['exchange'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['real_paid_balance']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                        <tr></tr>                    
                         <tr>
                            <td colspan="2" style="text-align: center;">ارصدة زبائن بضاعة برسم الأمانة</td>
                            <td colspan="2" style="text-align: center;">{{number_format($table['consignment_stock_customers_balances']['value'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['consignment_stock_customers_balances']['exchange'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['consignment_stock_customers_balances']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                         <tr>
                            <td colspan="2" style="text-align: center;">ارصدة زبائن مدينة</td>
                            <td colspan="2" style="text-align: center;">{{number_format($table['without_consignment_customers_balances']['value'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['without_consignment_customers_balances']['exchange'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['without_consignment_customers_balances']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                         <tr>
                            <td colspan="2" style="text-align: center;">قيمة بضاعة آخر مدة</td>
                            <td colspan="2" style="text-align: center;">{{number_format($table['last_term']['value'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['last_term']['exchange'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['last_term']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                         <tr>
                            <td colspan="2" style="text-align: center;">ارصدة الموردين</td>
                            <td colspan="2" style="text-align: center;">{{number_format($table['suppliers_balances']['value'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['suppliers_balances']['exchange'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['suppliers_balances']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                         <tr>
                            <td colspan="2" style="text-align: center;">ارصدة الصناديق</td>
                            <td colspan="2" style="text-align: center;">{{number_format($table['boxes_balances']['value'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['boxes_balances']['exchange'], 3, '.', ',')}}</td>       
                            <td colspan="2" style="text-align: center;">{{number_format($table['boxes_balances']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                         <tr>
                            <td colspan="2" style="text-align: center;">الاجمالي</td>
                            <td colspan="8" style="text-align: center;">{{number_format($total, 3, '.', ',')}}</td>          
                        </tr>
                         <tr>
                            <td colspan="2" style="text-align: center;">الفرق</td>
                            <td colspan="8" style="text-align: center;">{{number_format($difference, 3, '.', ',')}}</td>          
                        </tr>

                    </tbody>

                </table>
            </div>
        </div>
    </body>

    </html>
