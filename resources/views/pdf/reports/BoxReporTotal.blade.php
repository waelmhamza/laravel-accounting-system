    <!DOCTYPE html>
    <html lang="ar">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta http-equiv="X-UA-Compatible" content="ie=edge">
        <title>تقرير الصندوق</title>
        {{-- <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet"> --}}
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
                text-align: center;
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
                <h1>تقرير الصندوق {{$box}} </h1>
            </div>
            <div class="basic-info">
                <div class="item">
                    <label>تاريخ التصدير:</label>
                    <span>{{ now()->toDateString() }}</span>
                </div>

                
            <div class="item">
                <label>من تاريخ:</label>
                <span>{{ $fromDate }}</span>
            </div>
            <div class="item">
                <label>إلى تاريخ:</label>
                <span>{{ $toDate}}</span>
            </div>
        </div>

            <div class="details">
                <table>
                    <thead>
                        <tr>
                            <th >التاريخ</th>
                            <th >البيان</th>
                            <th >المقبوضات</th>
                            <th >المدفوعات</th>
                            <th >الرصيد</th>
                        </tr>
                    </thead>
                    <tbody>
                        
                        @foreach ($data['data'] as $arr)
              
                            <tr>
                                @if (isset($arr['invoice_id']))
                                
                                <td style="text-align: center;  background-color: #9a9898;">{{$arr['date']}}</td>
                                @else
                                <td style="text-align: center;" >{{$arr['date']}}</td>
                                @endif
                                @if (isset($arr['invoice_id']))
                                <td style="text-align: center;  background-color: #9a9898;">{{$arr['statement']}} :{{$arr['code']}}</td>
                                @else
                                <td style="text-align: center;">{{$arr['statement']}} :{{$arr['code']}}</td>
                                @endif

                                @if (isset($arr['invoice_id']))
                                <td style="text-align: center; background-color: #9a9898;" > 
                                @if ($arr['receipts']==0)
                                    ---
                                @else
                               {{number_format($arr['receipts'], 3, '.', ',')}}
                                @endif
                            </td>

                                @else
                                    <td style="text-align: center; " > 
                                @if ($arr['receipts']==0)
                                    ---
                                @else
                               {{number_format($arr['receipts'], 3, '.', ',')}}
                                @endif
                            </td>
                                @endif
                                    @if (isset($arr['invoice_id']))
                                <td style="text-align: center; background-color: #9a9898;">
                                 @if ($arr['payments']==0)
                                    ---
                                @else
                                   {{number_format($arr['payments'], 3, '.', ',')}}
                                @endif
                            </td>
                            @else
                                     <td style="text-align: center;">
                                 @if ($arr['payments']==0)
                                    ---
                                @else
                                   {{number_format($arr['payments'], 3, '.', ',')}}
                                @endif
                            </td>
                            @endif
                                    @if (isset($arr['invoice_id']))
                                <td style="text-align: center; background-color: #9a9898;">{{number_format($arr['balance'], 3, '.', ',')}}</td> 
                                @else
                                <td style="text-align: center;">{{number_format($arr['balance'], 3, '.', ',')}}</td> 
                                @endif
                            </tr>
                           
                        @endforeach
                            <tr>
                                <th >الرصيد</th>
                            <td style="text-align: center;" colspan="4">{{number_format($data['balance'], 3, '.', ','). ' '.$moneyInWords}}</td>    
                            </tr>


                    </tbody>



                </table>
            </div>


        </div>
    </body>

    </html>
