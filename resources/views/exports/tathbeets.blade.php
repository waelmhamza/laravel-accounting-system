<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>tathbeet</title>
</head>

<body dir="rtl">

    <table style="border-collapse: collapse; width: 100%">
        <tr>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">تاريخ التصدير: </th>
            <td style="border: 1px solid black;">{{ now()->toDateString() }} </td>
        </tr>

        <tr>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">كود التثبيت</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">تاريخ التثبيت</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">اسم المورد</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">صنف التثبيت</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">قيمة التثبيت</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">عملة التثبيت</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">كمية التثبيت :</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">واحدة التثبيت</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">حسم التثبيت</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">رقم الإيصال</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">سعر البورصة</th>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">اسم الزبون</th>
        </tr>

        @foreach ($tathbeets as $tathbeet)
            <tr>
                <td style="border: 1px solid black;">{{ $tathbeet->number }}</td>
                <td style="border: 1px solid black;">{{ $tathbeet->date }}</td>
                <td style="border: 1px solid black;">{{ $tathbeet->supplier->name }}</td>
                <td style="border: 1px solid black;">{{ $tathbeet->category->name }}</td>
                <td style="border: 1px solid black;">{{ $tathbeet->value }}</td>
                <td style="border: 1px solid black;">{{ $tathbeet->currency->name }}</td>
                <td style="border: 1px solid black;">{{ $tathbeet->quantity }}</td>
                <td style="border: 1px solid black;">{{ $tathbeet->unit->name }}</td>
                <td style="border: 1px solid black;">{{ $tathbeet->discount }}</td>
                <td style="border: 1px solid black;">{{ $tathbeet->exchange }}</td>
                <td style="border: 1px solid black;">{{ $tathbeet->stockExchange }}</td>
                <td style="border: 1px solid black;">{{ $tathbeet->customer->name ?? '' }}</td>
            </tr>
        @endforeach

    </table>

</body>

</html>
