<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير تثبيت تفصيلي</title>
</head>

<body>
    <th>
        تاريخ التقرير: <?php echo date('Y-m-d'); ?></th>
    <th>تقرير تثبيت
        تفصيلي رقم : {{ $data['tathbeet']['number'] }}</th>
    <table>
        <thead>
            <tr>
                <td style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">تاريخ التثبيت
                </td>
                <td style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">نوع التثبيت
                </td>
                <td style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">قيمة التثبيت
                    :</td>
                <td style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">عملة التثبيت
                    :</td>
                <td style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">كمية التثبيت
                    :</td>
                <td style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">واحدة التثبيت
                    :</td>
                <td style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">حسم التثبيت :
                </td>
            </tr>
            <tr>
                <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">
                    <p type="text">{{ $data['tathbeet']['date'] }}</p>
                </td>
                <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">
                    @if ($data['tathbeet']['type'] == 1)
                        <p type="text">تثبيت قيمة</p>
                    @else
                        <p type="text">تثبيت كمية</p>
                    @endif
                </td>
                <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">
                    <p> {{ number_format($data['tathbeet']['value'], 3, '.', ',') }} </p>
                </td>
                <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">
                    <p type="text">{{ $data['tathbeet']['currency']['name'] }}</p>
                </td>
                <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">
                    <p type="text">{{ number_format($data['tathbeet']['quantity'], 3, '.', ',') }}</p>
                </td>
                <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">
                    <p type="text">
                        {{ $data['tathbeet']['unit']['name'] }}</p>
                </td>
                <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">
                    <p type="text">
                        {{ $data['tathbeet']['discount'] ? $data['tathbeet']['discount'] . ' %' : 'لايوجد' }}</p>
                </td>
            </tr>

            <tr>
                <th style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">التاريخ</th>
                <th style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">البيان</th>
                <th style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">مدين</th>
                <th style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">دائن</th>
                <th style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">الرصيد</th>
            </tr>

        </thead>
        <tbody style="text-align: center;font-weight: bold; border: 1px solid black; background-2f2;">
            @foreach ($data['data'] as $item)
                <tr>
                    <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2; ">{{ $item['date'] }}</td>
                    @if ($item['type'] === 'purchaseInvoice')
                        <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">
                            {{ 'فاتورة شراء رقم: ' . $item['code'] }}
                        </td>
                            @elseif ($item['type'] === 'payBond')
                        <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">
                            {{ 'سند دفع رقم: ' . $item['code'] }}
                        </td>
                        @endif
                            <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">
                                @if ($item['debtor']==0)
                                --- 
                                @else
                                    {{number_format($item['debtor'], 3, '.', ',')}}
                                @endif
                            </td>
                                              <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">
                                @if ($item['lender']==0)
                                --- 
                                @else
                                    {{number_format($item['lender'], 3, '.', ',')}}
                                @endif
                            </td>
                            <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">{{ number_format($item['balance'], 3, '.', ',') }}</td>

                </tr>
            @endforeach
                <tr>
                        <td colspan="2" style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">الإجمالي</td>
                        <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">{{ number_format($data['totalDebtor'], 3, '.', ',')}}</td> 
                        <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">{{ number_format($data['totalLender'], 3, '.', ',')}}</td>
                        <td style="text-align: center ;font-weight: bold; border: 1px solid black; background-2f2;">{{ number_format($data['totalBalance'], 3, '.', ',')}}</td>
                    </tr>
        </tbody>
    </table>
</body>

</html>
