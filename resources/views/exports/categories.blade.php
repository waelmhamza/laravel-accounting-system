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
            <th style="text-align: center; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">تاريخ التصدير: </th>
            <!-- Data cell displaying the current date with border -->
            <td style="text-align: center; border: 1px solid black;">{{ now()->toDateString() }} </td>
        </tr>

        <!-- Row for displaying the column headers -->
        <tr>
            <!-- Header cell for "Name" with bold font weight, border, and background color -->
            <th style="text-align: center; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الاسم</th>
            <!-- Header cell for "Manufacturer" with bold font weight, border, and background color -->
            <th style="text-align: center; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الشركة المصنعة</th>
            <!-- Header cell for "Parent Category" with bold font weight, border, and background color -->
            <th style="text-align: center; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">الأب</th>
            <!-- Header cell for "Currency" with bold font weight, border, and background color -->
            <th style="text-align: center; font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">العملة</th>
        </tr>

        <!-- Loop through categories to display data in table rows -->
        @foreach ($categories as $category)
            <tr>
                <!-- Data cell displaying the category name with border -->
                <td style="text-align: center; border: 1px solid black;">{{ $category->name }}</td>
                <!-- Data cell displaying the manufacturer with border -->
                <td style="text-align: center; border: 1px solid black;">{{ $category->manufacturer }}</td>
                <!-- Data cell displaying the parent category name, if available, with border -->
                <td style="text-align: center; border: 1px solid black;">{{ $category->parent ? $category->parent->name : '' }}</td>
                <!-- Data cell displaying the currency name with border -->
                <td style="text-align: center; border: 1px solid black;">{{ $category->currency ? $category->currency->name : '' }}</td>
            </tr>
        @endforeach
    </table> <!-- Closing table tag -->

</body>

</html>
