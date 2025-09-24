<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>تقرير فروقات المواد</title>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
         font-family: 'Cairo';
            direction: rtl;
            margin: 0;
            padding: 0;
            background-color: #ffffff;
            /* White background */
            color: #333333;
            /* Dark gray text */
        }

        .container {
            max-width: 800px;
            margin: auto;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
            margin-top: 20px;
            background-color: #f9f9f9;
            /* Light gray container background */
        }

        .header {
            text-align: center;
            margin-bottom: 20px;
            padding: 20px 0;
            /* Increased padding */
            background-color: #ffffff;
            /* White header background */
            color: #333333;
            /* Dark gray text */
            border-radius: 10px;
        }

        .header h1 {
            font-size: 18px;
            margin: 0;
        }

        .basic-info {
            margin-bottom: 20px;
        }

        .basic-info label {
            font-weight: bold;
            color: #555555;
            /* Dark gray label text */
        }

        .basic-info span {
            color: #333333;
            /* Dark gray span text */
        }

        .details {
            margin-bottom: 20px;
        }

        .details table {
            width: 100%;
            border-collapse: collapse;
        }

        .details th,
        .details td {
            padding: 8px;
            border: 1px solid #dddddd;
            /* Light gray border */
        }

        .details th {
            background-color: #f2f2f2;
            /* Light gray header background */
            font-weight: bold;
            text-align: center;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>تقرير فروقات طلبيات و شراء المواد</h1>
        </div>
        <div class="basic-info">
            <div class="item">
                <label>تاريخ التصدير:</label>
                <span>{{ now()->toDateString() }}</span>
            </div>
            <div class="item">
                <label>الصنف:</label>
                <span>{{$category }}</span>
            </div>
            <div class="item">
                <label>من تاريخ:</label>
                <span>{{ $fromDate}}</span>
            </div>
            <div class="item">
                <label>إلى تاريخ:</label>
                <span>{{ $toDate }}</span>
            </div>
        </div>
        <div class="details">
            <table>
                <thead>
                    <tr>
                        <th>التاريخ</th>
                        <th>المادة</th>
                        <th>الواحدة</th>
                        <th>الكمية المطلوية</th>
                        <th>الكمية المشتراة</th>
                        <th>الفرق</th>
                    </tr>
                </thead>
                <tbody>
                      <tbody>
            @foreach ($products as $product)
            <tr>
                <td >{{$product['date']}}</td>
                <td >{{$product['name']}}</td>
                <td >{{$product['unit']}}</td>
                <td  >{{  number_format($product['ordered_quantity'], 3, '.', ',')}}</td>     
                <td  >{{  number_format($product['purchased_quantity'], 3, '.', ',')}}</td>        
                <td  >{{  number_format($product['difference_quantity'], 3, '.', ',')}}</td>        
            </tr>
            @endforeach
        </tbody>
                </tbody>
            </table>
        </div>
</body>

</html>
