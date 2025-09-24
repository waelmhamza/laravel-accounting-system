<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير الأرباح و الخسائر</title>
</head>

<body>
    <h1>تقرير الأرباح و الخسائر </h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th colspan="2" style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">عملة التقرير: {{ $reportCurrency}}</th>
                <th colspan="2" style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">عملة البيانات: {{ $dataCurrency}}</th>
                <th colspan="2" style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">التصنيف: {{ $category }}</th>
                <th colspan="2" style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">السعر : {{ $priceType }}</th>

            </tr>
            <tr></tr>
            <tr>
                <th colspan="4"  style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">مدين</th>
                <th colspan="4" style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">دائن</th>
            </tr>
        </thead>
        <tbody>
                        <tr>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">بضاعة اول مدة</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($debtor['totalFirstTermInvoices'], 3, '.', ',')}}</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">بضاعة اخر  مدة</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($lender['totalLastTerm'], 3, '.', ',')}}</td>
                        </tr>

                        <tr>
                        @if (isset($lender['totalDifferenceBonds']))
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">سندات فرق حساب</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($lender['totalDifferenceBonds'], 3, '.', ',')}}</td>
                        @else
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">سندات فرق حساب</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($debtor['totalDifferenceBonds'], 3, '.', ',')}}</td>

                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                        @endif
                        </tr>

                         <tr>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي المشتريات</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($debtor['totalPurchaseInvoices'], 3, '.', ',')}}</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي المبيعات</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($lender['totalSaleInvoices'], 3, '.', ',')}}</td>
                        </tr>

                        <tr>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي مرتجع المبيعات</td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($debtor['totalreturnSaleInvoices'], 3, '.', ',')}}</td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي مرتجع المشتريات</td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($lender['totalReturnPurchaseInvoices'], 3, '.', ',')}}</td>
                        </tr>

                        <tr>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">حسم ممنوح</td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($debtor['GivenDiscountBonds'], 3, '.', ',')}}</td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">حسم مكتسب</td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($lender['gainDiscountBonds'], 3, '.', ',')}}</td>
                        </tr>

                        <tr>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">مصاريف مختلفة</td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($debtor['ExpensesReport'], 3, '.', ',')}}</td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                        </tr>

                        <tr>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي المدين</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($totalDebtor, 3, '.', ',')}}
                            </td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي الدائن</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($totalLender, 3, '.', ',')}}</td>
                        </tr>
                        
                        <tr>
                    
                            <td colspan="4" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي الكلي</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($total, 3, '.', ',')}}</td>
                            <td colspan="2" style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;"></td>
                        </tr>
        </tbody>
    </table>
</body>

</html>
