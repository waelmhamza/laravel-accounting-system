<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>سند دفع</title>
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
            <h1>سند دفع {{ $payBond->code }}</h1>
        </div>
        <div class="basic-info">
            <div class="item">
                <label>تاريخ التصدير:</label>
                <span>{{ now()->toDateString() }}</span>
            </div>

            <div class="item">
                <label>تاريخ السند:</label>
                <span>{{ $payBond->date }}</span>
            </div>

            @if (isset($payBond->customer->name))
                <div class="item">
                    <label>اسم الزبون:</label>
                    <span>{{ $payBond->customer->name }}</span>
                </div>
                <div class="item">
                    <label>رمز الزبون:</label>
                    <span>{{ $payBond->customer->code }}</span>
                </div>
            @else
                <div class="item">
                    <label>اسم المورد:</label>
                    <span>{{ $payBond->supplier->name }}</span>
                </div>
                <div class="item">
                    <label>رمز المورد:</label>
                    <span>{{ $payBond->supplier->name }}</span>
                </div>
            @endif

            <div class="item">
                <label>عملة السند:</label>
                <span>{{ $payBond->currency->name }}</span>
            </div>
            <div class="item">
                <label>صندوق السند:</label>
                <span>{{ $payBond->box->name }}</span>
            </div>
            @if ($payBond->tathbeet)
                <div class="item">
                    <label>رقم التثبيت :</label>
                    <span>{{ $payBond->tathbeet->number }}</span>
                </div>
                <div class="item">
                    <label>كمية التثبيت :</label>
                    <span>{{ $payBond->tathbeet->quantity }}</span>
                </div>
                <div class="item">
                    <label>حسم التثبيت :</label>
                    <span>{{ $payBond->tathbeet->discount }}</span>
                </div>
            @endif

            <div class="item">
                <label>مكان التسليم:</label>
                <span>{{ $payBond->delivery_place }}</span>
            </div>
            <div class="item">
                <label>المستلم:</label>
                <span>{{ $payBond->recipient }}</span>
            </div>
            <div class="item">
                <label>المسلم:</label>
                <span>{{ $payBond->deliverer }}</span>
            </div>
            <div class="item">
                <label>المبلغ:</label>
                <span>{{ $payBond->amount }}</span>
            </div>

            <div class="item">
                <label>تفقيط المبلغ:</label>
                <span>{{ $payBond->amount_name }}</span>
            </div>

            <div class="item">
                <label> الملاحظات:</label>
                <span>{{ $payBond->note }}</span>
            </div>


        </div>

        <div class="footer">
            <!-- QR code section -->
            <div class="qr-code">
                {!! $qrCode !!} <!-- Display the QR code -->
            </div>
        </div>



    </div>
    
</body>

</html>
