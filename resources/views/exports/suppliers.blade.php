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
         
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">صنف
                المورد</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">العملة
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الشركة
                التجارية</th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">هاتف
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">موبايل
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">واتساب
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">ايميل
            </th>
            <th style="text-align: center;font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الشخص المسؤول</th>
        </tr>

        @foreach ($suppliers as $supplier)
            <tr>
                <td style="text-align: center;border: 1px solid black;">{{ $supplier->name }}</td>
                @if($supplier->category_id)
                <td style="text-align: center;border: 1px solid black;">{{ $supplier->category->name }}</td>
                @endif
                @if($supplier->currency_id)
                <td style="text-align: center;border: 1px solid black;">{{ $supplier->currency->name }}</td>
                @endif
                <td style="text-align: center;border: 1px solid black;">{{ $supplier->company }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $supplier->phone }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $supplier->mobile }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $supplier->whatsapp }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $supplier->email }}</td>
                <td style="text-align: center;border: 1px solid black;">{{ $supplier->responsible }}</td>
            </tr>
        @endforeach
    </table> <!-- Closing table tag -->

</body>

</html>
