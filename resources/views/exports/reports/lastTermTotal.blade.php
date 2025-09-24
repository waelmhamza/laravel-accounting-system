<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير بضاعة آخر مدة</title>
</head>

<body>
                <tr>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;" >المستودع: {{ $storehouse}}</th>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">التصنيف: {{ $category }}</th>

                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;" >المادة: {{ $product}}</th>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">السعر: {{ $pricesTyp}}</th>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">العملة: {{ $currency}}</th>
            </tr>
  <table>
                <thead>
                    <tr>
                        <th style="text-align: center;  font-weight: bold;border: 1px solid black;">المادة</th>
                        <th style="text-align: center;  font-weight: bold;border: 1px solid black;" >الباقي</th>
                        <th style="text-align: center;  font-weight: bold;border: 1px solid black;">السعر</th>
                        <th style="text-align: center;  font-weight: bold;border: 1px solid black;">الإجمالي</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$product['name']}}</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$product['rest']}}</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$product['price']}}</td> 
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$product['totalNetPrice']}}</td> 
                        </tr>
                    @endforeach
                </tbody>

            </table>

        </body>

</html>
