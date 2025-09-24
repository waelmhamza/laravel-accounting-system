<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>تقرير إجمالي التثبيتات</title>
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
            <h1>تقرير إجمالي التثبيتات </h1>
        </div>
        <div class="basic-info">
            <div class="item">
                <label>تاريخ التصدير:</label>
                <span>{{ now()->toDateString() }}</span>
            </div>


            <div class="item">
                <label>عملة التقرير:</label>
                 
                <span>{{ $reportCurrency }}</span>
                
            </div>

             <div class="item">
                <label>عملة التثبيتات:</label>
      
                <span>{{ $tathbeetsCurrency }}</span>
            
            </div>

                <div class="item">
                <label>التصنيف:</label>
            
                <span>{{ $category }}</span>
            
            </div>



        </div>
        <div class="details">
            <table>
                <thead>
                    <tr>
                         <th colspan="2">رقم التثبيت</th>
                        <th colspan="2">تاريخ التثبيت</th>
                        <th colspan="2">كمية التثبيت</th>
                        <th colspan="2">حسم التثبيت</th>
                        <th colspan="2">قيمة التثبيت</th>
                        <th colspan="2">إجمالي قيمة المدفوعات</th>
                        <th colspan="2">إجمالي قيمة المسحوبات</th>
                        <th colspan="2">المبالغ الواجب دفعها</th>
                        <th colspan="2">الرصيد</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tathbeets as $tathbeet)
                        <tr>
                            <td colspan="2">{{$tathbeet->number}}</td> 
                            <td colspan="2">{{$tathbeet->date}}</td> 
                            <td colspan="2">{{$tathbeet->quantity}}</td> 
                            <td colspan="2">{{$tathbeet->discount}}</td> 
                            <td colspan="2">{{number_format($tathbeet->value, 3, '.', ',')}}</td> 
                            <td colspan="2">{{number_format($tathbeet->totalPayBonds, 3, '.', ',')}}</td> 
                            <td colspan="2">{{number_format($tathbeet->totalpurchaseInvoices, 3, '.', ',')}}</td> 
                            <td colspan="2">{{number_format($tathbeet->amountToBePaid, 3, '.', ',')}}</td> 
                            <td colspan="2">{{number_format($tathbeet->balance, 3, '.', ',')}}</td> 
                        </tr>
                        
                    @endforeach
                    <tr>
                        <th style="text-align: center;  font-weight: bold" colspan="10">الرصيد</th>
                        <td colspan="2">{{number_format($sumTotalPayBond, 3, '.', ',')}}</td>
                        <td colspan="2">{{number_format($sumTotalPurchase, 3, '.', ',')}}</td>
                        <td colspan="2">{{number_format($sumAmountToBePaid, 3, '.', ',')}}</td>
                        <td colspan="2">{{number_format($sumBalance, 3, '.', ',')}}</td>
                
                    </tr>
                </tbody>

            </table>
         
     
        </div>


    </div>
</body>

</html>
