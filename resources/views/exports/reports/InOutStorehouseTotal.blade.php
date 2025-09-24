<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير {{$type}}</title>
</head>

<body>
        <h1>تقرير {{$type}}</h1>
    <p>تاريخ التقرير: {{ now()->format('Y-m-d') }}</p>
                <tr>
                <th style="text-align: center;  font-weight: bold;border: 1px solid black; ">التصنيف: {{ $category }}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;" >المادة: {{ $product}}</th>
                 <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">من تاريخ: {{ $fromDate}}</th>
                <th style="text-align: center;  font-weight: bold ;border: 1px solid black;">إلى تاريخ: {{ $toDate}}</th>

            </tr>
                <tr></tr>

  <table>
                <thead>
                    <tr>
                        <th  style="text-align: center; font-weight: bold;border: 1px solid black;">التاريخ</th>
                        @if ($type=='إدخال المستودع')
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;"> رقم الإدخال المستودع</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;" >مورد</th>
                              @else
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;">رقم إخراج المستودع</th>
                            <th style="text-align: center; font-weight: bold;border: 1px solid black;">زبون</th>
                             @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data as $arr)
                     <tr>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$arr['date']}}</td>
                            <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$arr['code']}}</td>
                            @if ($type=='إدخال المستودع')
                                <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$arr['supplier']['name']}}</td>
                            @else
                                <td style="text-align: center; font-weight: bold;border: 1px solid black;">{{$arr['customer']['name']}}</td>
                            @endif

                        </tr>
                    @endforeach
                </tbody>

            </table>

        </body>

</html>
