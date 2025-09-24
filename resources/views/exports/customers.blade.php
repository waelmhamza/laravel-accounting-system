<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Document</title>
</head>

<body>

    <!-- Opening table tag with styles for border collapse and width -->
    <table style="border-collapse: collapse; width: 100%">
        <!-- Row for displaying the date exported -->
        <tr>
            <!-- Header cell for "Date Exported" with bold font weight, border, and background color -->
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">تاريخ
                التصدير: </th>
            <!-- Data cell displaying the current date with border -->
            <td style="text-align: center;border: 1px solid black;">{{ now()->toDateString() }} </td>
        </tr>

        <!-- Row for displaying the column headers -->
        <tr>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الاسم
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">نوع
                الزبون</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">صنف
                الزبون</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الرصيد الاعظمي</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">مدة الاستحقاق</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">هاتف
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">موبايل
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">واتساب
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">ايميل
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">البلد
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">
                المدينة</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الشارع
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الشخص
                المسؤول</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">العملة
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الفرع
            </th>
        </tr>

        @foreach ($customers as $customer)
            <tr>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['name'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['price_type']['name'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['category']['name'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['max_balance'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['pay_term'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['phone'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['mobile'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['whatsapp'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['email'] }}</td>

                <td style="text-align: center;border: 1px solid black;">{{ $customer['state'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['city']['name'] }}</td>

                <td style="text-align: center;border: 1px solid black;">{{ $customer['street'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['responsible'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['currency']['name'] }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $customer['branch']['name'] ?? null }}</td>
            </tr>
        @endforeach
    </table> <!-- Closing table tag -->

</body>

</html>
