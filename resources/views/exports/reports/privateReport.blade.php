<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التقرير الخاص</title>
</head>

<body>
        <h3>التقرير الخاص</h3>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <tr></tr>
            <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">العملة: {{ $data['filter']['currency']}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">السعر: {{ $data['filter']['price_type']}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;" colspan="2">التصنيف: {{ $data['filter']['category']}}</th>
            </tr>
        <tr></tr>
  <table>
                <thead>
                    <tr>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;">البيان</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;">القيمة</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;">سعر العملة: {{$data['filter']['exchanges_currency']}}</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;">القيمة</th>
                    </tr>
                </thead>
                <tbody>
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">رأس مال بداية المدة</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['first_term_capital']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['first_term_capital']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['first_term_capital']['final_value'], 3, '.', ',')}}</td>       
                        </tr>                    
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">نتيجة الدخل الشهري</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['monthly_income_result']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['monthly_income_result']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['monthly_income_result']['final_value'], 3, '.', ',')}}</td>       
                        </tr>                    
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">رأس المال الحالي</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['current_capital']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['current_capital']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['current_capital']['final_value'], 3, '.', ',')}}</td>       
                        </tr>                    
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">قيمة التثبيتات</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['tathbeets']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['tathbeets']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['tathbeets']['final_value'], 3, '.', ',')}}</td>       
                        </tr>                    
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">قيمة المدفوعات</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['pay_bonds']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['pay_bonds']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['pay_bonds']['final_value'], 3, '.', ',')}}</td>       
                        </tr>                    
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">قيمة إجمالي المسحوبات</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['purchase_invoices']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['purchase_invoices']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['purchase_invoices']['final_value'], 3, '.', ',')}}</td>       
                        </tr>                    
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">الرصيد المدفوع الحقيقي</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['real_paid_balance']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['real_paid_balance']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['real_paid_balance']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                        <tr></tr>                    
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">ارصدة زبائن بضاعة برسم الأمانة</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['consignment_stock_customers_balances']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['consignment_stock_customers_balances']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['consignment_stock_customers_balances']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">ارصدة زبائن مدينة</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['without_consignment_customers_balances']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['without_consignment_customers_balances']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['without_consignment_customers_balances']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">قيمة بضاعة آخر مدة</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['last_term']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['last_term']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['last_term']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">ارصدة الموردين</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['suppliers_balances']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['suppliers_balances']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['suppliers_balances']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">ارصدة الصناديق</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['boxes_balances']['value'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['boxes_balances']['exchange'], 3, '.', ',')}}</td>       
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{number_format($data['table']['boxes_balances']['final_value'], 3, '.', ',')}}</td>       
                        </tr>
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">الاجمالي</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;" colspan="3">{{number_format($data['total'], 3, '.', ',')}}</td>          
                        </tr>
                         <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">الفرق</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;" colspan="3">{{number_format($data['difference'], 3, '.', ',')}}</td>          
                        </tr>
 
               
                </tbody>

            </table>

        </body>

</html>
