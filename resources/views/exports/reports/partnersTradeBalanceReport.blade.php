<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير المتاجرة</title>
</head>

<body>
    <h1> تقرير المتاجرة للشركاء </h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">عملة
                    التقرير: {{ $reportCurrency }}</th>
                <th style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">عملة
                    البيانات: {{ $dataCurrency }}</th>
                <th style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">التصنيف:
                    {{ $category }}</th>
                <th style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">السعر :
                    {{ $priceType }}</th>

            </tr>
            <tr></tr>
            <tr>
                <th colspan="2"
                    style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">مدين</th>
                <th colspan="2"
                    style="text-align: center;  font-weight: bold; border: 1px solid black; background-2f2;">دائن</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">بضاعة اول
                    مدة</td>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">
                    {{ number_format($debtor['totalFirstTermInvoices'], 3, '.', ',') }}</td>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">بضاعة اخر
                    مدة</td>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">
                    {{ number_format($lender['totalLastTerm'], 3, '.', ',') }}</td>
            </tr>

            <tr>
                @if (isset($lender['totalDifferenceBonds']))
                    <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                    <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                    <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">سندات
                        فرق حساب</td>
                    <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">
                        {{ number_format($lender['totalDifferenceBonds'], 3, '.', ',') }}</td>
                @else
                    <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">سندات
                        فرق حساب</td>
                    <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">
                        {{ number_format($debtor['totalDifferenceBonds'], 3, '.', ',') }}</td>

                    <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                    <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;"></td>
                @endif
            </tr>

            <tr>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي
                    المشتريات</td>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">
                    {{ number_format($debtor['totalPurchaseInvoices'], 3, '.', ',') }}</td>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي
                    المبيعات</td>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">
                    {{ number_format($lender['totalSaleInvoices'], 3, '.', ',') }}</td>
            </tr>

            <tr>
                <td style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي
                    مرتجع المبيعات</td>
                <td style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">
                    {{ number_format($debtor['totalreturnSaleInvoices'], 3, '.', ',') }}</td>
                <td style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي
                    مرتجع المشتريات</td>
                <td style=" text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">
                    {{ number_format($lender['totalReturnPurchaseInvoices'], 3 ,'.', ',') }}</td>
            </tr>
            <tr>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي
                    المدين</td>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">
                    {{ number_format($totalDebtor, 3, '.', ',') }}</td>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي
                    الدائن</td>
                <td style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">
                    {{ number_format($totalLender, 3, '.', ',') }}</td>
            </tr>

            <tr>

                <td colspan="2"
                    style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">إجمالي الكلي
                </td>
                <td colspan="2"
                    style="text-align: center; font-weight: bold; border: 1px solid black; background-2f2;">
                    {{ number_format($total, 3, '.', ',') }}</td>
            </tr>
        </tbody>
    </table>

    <br>

    <table>
        <thead>
            <tr>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;" colspan="5">الشركاء</th>
            </tr>
            <tr>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">الاسم</th>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">نسبة الشراكة</th>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">الحصة</th>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">المسحوبات</th>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">المسحوبات المتاحة</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($partners as $partner)
                <tr>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{ $partner->name }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{ $partner->percent_discount . '%' }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{ number_format($partner->share, 3, '.', ',') }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{ number_format($partner->expenses, 3, '.', ',') }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{ number_format($partner->available_expenses_amount, 3, '.', ',') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>

</html>
