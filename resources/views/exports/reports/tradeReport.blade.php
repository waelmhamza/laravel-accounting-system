<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير المتاجرة</title>
</head>

<body>
    <h1>تقرير المتاجرة </h1>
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
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{$debtor['totalFirstTermInvoices']}}</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">بضاعة اخر  مدة</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{$lender['totalLastTerm']}}</td>
                        </tr>

                        <tr>
                        @if (isset($lender['totalDifferenceBonds']))
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">سندات فرق حساب</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{$lender['totalDifferenceBonds']}}</td>
                        @else
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">سندات فرق حساب</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{$debtor['totalDifferenceBonds']}}</td>

                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                        @endif
                        </tr>

                         <tr>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي المشتريات</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{$debtor['totalPurchaseInvoices']}}</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي المبيعات</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{$lender['totalSaleInvoices']}}</td>
                        </tr>

                        <tr>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي مرتجع المبيعات</td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{$debtor['totalreturnSaleInvoices']}}</td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي مرتجع المشتريات</td>
                            <td colspan="2" style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{$lender['totalReturnPurchaseInvoices']}}</td>
                        </tr>
                             <tr>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي المدين</td>
                            <td colspan="2" style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">{{number_format($totalDebtor, 3, '.', ',')}}</td>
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
