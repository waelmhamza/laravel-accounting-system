<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير ميزانية الشركاء</title>
</head>

<body>
    <h3>تقرير ميزانية الشركاء</h3>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <tr></tr>
    <tr>
        <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">عملة التقرير: {{ $reportCurrency }}
        </th>
        <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">عملة البيانات: {{ $dataCurrency }}
        </th>
        <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">التصنيف: {{ $category }}</th>
        <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">السعر: {{ $priceType }}</th>
    </tr>
    <tr></tr>
    <table>
        <thead>
            <tr>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">البيان</th>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;"> مدين</th>
                <th style="text-align: center; font-weight: bold;border: 1px solid black;">دائن</th>
            </tr>
        </thead>
        <tbody>
            @if (isset($data['debtor']['customers']))
                <tr>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">زبائن إفرادي</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($data['debtor']['customers']['total_balance'], 3, '.', ',') }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
                </tr>
            @else
                <tr>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">زبائن إفرادي</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($data['lender']['customers']['total_balance'], 3, '.', ',') }}</td>
                </tr>
            @endif
            @if (isset($data['debtor']['suppliers']))
                <tr>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">موردين إفرادي</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($data['debtor']['suppliers']['total_balance'], 3, '.', ',') }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
                </tr>
            @else
                <tr>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">موردين إفرادي</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($data['lender']['suppliers']['total_balance'], 3, '.', ',') }}</td>
                </tr>
            @endif
            @if (isset($data['debtor']['boxes']))
                <tr>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">صناديق</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($data['debtor']['boxes']['boxes_balance'], 3, '.', ',') }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
                </tr>
            @else
                <tr>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">صناديق</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($data['lender']['boxes']['boxes_balance'], 3, '.', ',') }}</td>
                </tr>
            @endif
            <tr>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">مشتريات</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                    {{ number_format($data['debtor']['purchase_invoices']['totalNetPrice'], 3, '.', ',') }}</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
            </tr>
            <tr>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">مرتجع مشتريات</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                    {{ number_format($data['lender']['return_purchase_invoices']['totalNetPrice'], 3, '.', ',') }}</td>
            </tr>
            <tr>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">مبيعات</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                    {{ number_format($data['lender']['sale_invoices']['totalNetPrice'], 3, '.', ',') }}</td>
            </tr>
            <tr>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">مرتجع مبيعات</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                    {{ number_format($data['debtor']['return_sale_invoices']['totalNetPrice'], 3, '.', ',') }}</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
            </tr>
            <tr>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">بضاعة أول مدة</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                    {{ number_format($data['debtor']['first_term_invoices']['first_term_invoices_balance'], 3, '.', ',') }}
                </td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
            </tr>
            <tr>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">مسحوبات شخصية</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                    {{ number_format($data['debtor']['personal_expenses']['personal_expenses_balance'], 3, '.', ',') }}
                </td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
            </tr>
            @if (isset($data['debtor']['difference_bonds']))
                <tr>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">فروقات المبيعات</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($data['debtor']['difference_bonds'], 3, '.', ',') }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
                </tr>
            @else
                <tr>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">فروقات المبيعات</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($data['lender']['difference_bonds'], 3, '.', ',') }}</td>
                </tr>
            @endif
            <tr>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">حسومات ممنوحة</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                    {{ number_format($data['debtor']['given_discounts']['totalAmount'], 3, '.', ',') }}</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
            </tr>
            <tr>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">حسومات مكتسبة</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                    {{ number_format($data['lender']['gain_discounts']['totalAmount'], 3, '.', ',') }}</td>
            </tr>
            <tr>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">مصاريف مختلفة</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                    {{ number_format($data['debtor']['expenses']['totalAmount'], 3, '.', ',') }}</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;"></td>
            </tr>
            <tr>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">المجموع</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                    {{ number_format($data['debtor']['total'], 3, '.', ',') }}</td>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                    {{ number_format($data['lender']['total'], 3, '.', ',') }}</td>
            </tr>
            <tr>
                <td style="text-align: center; font-weight: bold;border: 1px solid black;">الفرق</td>
                @if ($data['difference'] > 0)
                    <td style="text-align: center; font-weight: bold;border: 1px solid black; background:#00FF00"
                        colspan="2">ربح: {{ number_format($data['difference'], 3, '.', ',') }}</td>
                @else
                    <td style="text-align: center; font-weight: bold;border: 1px solid black; background:#FF0000"
                        colspan="2">خسارة: {{ number_format($data['difference'], 3, '.', ',') }}</td>
                @endif
            </tr>
        </tbody>

    </table>
    <tr></tr>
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
            @foreach ($data['partners'] as $partner)
                <tr>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{ $partner['name'] }}
                    </td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ $partner['percent_discount'] . '%' }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($partner['share'], 3, '.', ',') }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($partner['expenses'], 3, '.', ',') }}</td>
                    <td style="text-align: center; font-weight: bold;border: 1px solid black;">
                        {{ number_format($partner['available_expenses_amount'], 3, '.', ',') }}</td>
                </tr>
            @endforeach
        </tbody>

    </table>

</body>

</html>
