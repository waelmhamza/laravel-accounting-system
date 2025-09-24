<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>تقرير بضاعة آخر مدة</title>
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
            font-size: 24px;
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
            text-align: center;
            /* Light gray border */
        }

        .details th {
            background-color: #f2f2f2;
            /* Light gray header background */
            font-weight: bold;
            text-align: center;
        }

        .footer {
            text-align: center;
            margin-top: 20px;
            color: #666666;
            /* Gray footer text */
        }

        /* Style for the QR code */
        .qr-code {
            text-align: center;
            margin-top: 20px;
        }

        .qr-code img {
            width: 200px;
            /* Adjust as needed */
        }

        /* Style for the unit counts section */
        .unit-counts {
            margin-top: 20px;
            border-top: 1px solid #dddddd;
            padding-top: 20px;
        }

        .unit-counts h2 {
            font-size: 18px;
            margin-bottom: 10px;
        }

        .unit-counts ul {
            list-style-type: none;
            padding: 0;
            margin: 0;
        }

        .unit-counts li {
            margin-bottom: 5px;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>تقرير بضاعة آخر مدة </h1>
        </div>
        <div class="basic-info">
            <div class="item">
                <label>تاريخ التصدير:</label>
                <span>{{ now()->toDateString() }}</span>
            </div>

             <div class="item">
                <label>المستودع:</label>

                <span>{{ $storehouse }}</span>
            
            </div>

            <div class="item">
                <label>التصنيف:</label>
            
                <span>{{ $category }}</span>
            
            </div>
            
            <div class="item">
                <label>المادة:</label>
                <span>{{ $product }}</span>
            
            </div>

            <div class="item">
                <label>السعر:</label>
                <span>{{ $pricesTyp }}</span>
                
            </div>

            <div class="item">
                <label>العملة:</label>
                <span>{{ $currency }}</span>
                
            </div>

            <div class="item">
                <label>رقم الإيصال:</label>
                <span>{{ $exchange }}</span>
                
            </div>

        </div>
        <div class="details">
            <table>
                <thead>
                    <tr>
            
                        <th colspan="2">المادة</th>
                         <th colspan="2">الباقي</th>
                        <th colspan="2">السعر</th>
                        <th colspan="2">الإجمالي</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr>
                            <td colspan="2">{{$product['name']}}</td>
                            <td colspan="2">{{$product['rest']}}</td>
                            <td colspan="2">{{number_format($product['price'], 3, '.', ',')}}</td> 
                            <td colspan="2">{{number_format($product['totalNetPrice'], 3, '.', ',')}}</td> 
                        </tr>
                        
                    @endforeach
                </tbody>

            </table>
         
     
        </div>
         <div class="footer">
            <p>مجموع الإجمالي: {{ number_format($total, 3, '.', ',') }}</p>
             <p>تفقيط مجموع الإجمالي:{{$totalName}}</p>
        </div>

    </div>
</body>

</html>
