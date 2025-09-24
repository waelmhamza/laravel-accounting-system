<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير الصندوق</title>
</head>

<body>
    <h1>تقرير الصندوق {{ $box }}</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
    <table>
        <thead>
            <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">من تاريخ:
                    {{ $fromDate }}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">إلى تاريخ:
                    {{ $toDate }}</th>
            </tr>
            <tr></tr>
            <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">التاريخ</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">البيان</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">المقبوضات</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">المدفوعات</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">الرصيد</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data as $arr)
                <tr>
                    @if (isset($arr['invoice_id']))
                        <td style="text-align: center;  background-color: #9a9898; border: 1px solid black;">
                            {{ $arr['date'] }}</td>
                    @else
                        <td style="text-align: center; border: 1px solid black;">{{ $arr['date'] }}</td>
                    @endif
                    @if (isset($arr['invoice_id']))
                        <td style="text-align: center;  background-color: #9a9898; border: 1px solid black;">
                            {{ $arr['statement'] }} :{{ $arr['code'] }}</td>
                    @else
                        <td style="text-align: center; border: 1px solid black;">{{ $arr['statement'] }}
                            :{{ $arr['code'] }}</td>
                    @endif

                    @if (isset($arr['invoice_id']))
                        <td style="text-align: center;border: 1px solid black; background-color: #9a9898;">
                            @if ($arr['receipts'] == 0)
                                ---
                            @else
                                {{ number_format($arr['receipts'], 3, '.', ',') }}
                            @endif
                        </td>
                    @else
                        <td style="text-align: center;border: 1px solid black; ">
                            @if ($arr['receipts'] == 0)
                                ---
                            @else
                                {{ number_format($arr['receipts'], 3, '.', ',') }}
                            @endif
                        </td>
                    @endif
                    @if (isset($arr['invoice_id']))
                        <td style="text-align: center;border: 1px solid black; background-color: #9a9898;">
                            @if ($arr['payments'] == 0)
                                ---
                            @else
                                {{ number_format($arr['payments'], 3, '.', ',') }}
                            @endif
                        </td>
                    @else
                        <td style="text-align: center;border: 1px solid black;">
                            @if ($arr['payments'] == 0)
                                ---
                            @else
                                {{ number_format($arr['payments'], 3, '.', ',') }}
                            @endif
                        </td>
                    @endif
                    @if (isset($arr['invoice_id']))
                        <td style="text-align: center;border: 1px solid black; background-color: #9a9898;">
                            {{ number_format($arr['balance'], 3, '.', ',') }}</td>
                    @else
                        <td style="text-align: center;border: 1px solid black;">
                            {{ number_format($arr['balance'], 3, '.', ',') }}</td>
                    @endif
                </tr>
            @endforeach

        </tbody>
    </table>
</body>

</html>
