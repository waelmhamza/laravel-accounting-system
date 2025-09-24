<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Document</title>
</head>

<body dir="rtl">

    <table style="border-collapse: collapse; width: 100%">
        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">تاريخ التصدير: </th>
            <td style="text-align: center;border: 1px solid black;">{{ now()->toDateString() }} </td>
        </tr>
              <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">للعميل: </th>
            <td style="text-align: center;border: 1px solid black;">{{ $customer->name }} </td>
        </tr>

        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الاسم</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الكمية</th>

        </tr>

        @foreach ($products as $product)
            <tr>
                <td style="text-align: center;border: 1px solid black;">{{ $product->name }}</td>

            </tr>
        @endforeach

    </table>

</body>

</html>
