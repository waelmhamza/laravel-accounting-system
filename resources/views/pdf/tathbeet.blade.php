<!DOCTYPE html>
<html lang="ar">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>tathbeet</title>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Cairo';
            direction: rtl;
            margin: 0;
            padding: 0;
            background-color: #fff;
        }

        .container {
            max-width: 800px;
            margin: auto;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
            margin-top: 20px;
        }

        .header {
            text-align: center;
            margin-bottom: 20px;
            background-color: #fff;
            color: #000;
            padding: 10px 0;
            border-radius: 5px;
        }

        .header h1 {
            font-size: 24px;
            margin: 0;
        }

        .basic-info {
            border-bottom: 1px solid #ccc;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }

        .basic-info label {
            font-weight: bold;
            color: #555;
        }

        .basic-info span {
            color: #333;
        }

        .details .item {
            margin-bottom: 10px;
            padding-bottom: 5px;
            border-bottom: 1px solid #ccc;
        }

        .details .item:last-child {
            border-bottom: none;
        }

        .details .item label {
            font-weight: bold;
            color: #555;
            margin-right: 10px;
        }

        .footer {
            text-align: center;
            margin-top: 20px;
            color: #666;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>التثبيت {{ $tathbeet->number }}</h1>
        </div>
        <div class="basic-info">
            <div class="item">
                <label>تاريخ التصدير:</label>
                <span>{{ now()->toDateString() }}</span>
            </div>
            <div class="item">
                <label>اسم الشركة:</label>
                <span>MicroTech</span>
            </div>
        </div>
        <div class="details">
            <div class="item">
                <label>تاريخ التثبيت:</label>
                <span>{{ $tathbeet->date }}</span>
            </div>
            <div class="item">
                <label>اسم المورد:</label>
                <span>{{ $tathbeet->supplier->name }}</span>
            </div>
            <div class="item">
                <label>صنف التثبيت:</label>
                <span>{{ $tathbeet->category->name }}</span>
            </div>
            <div class="item">
                <label>قيمة التثبيت:</label>
                <span>{{ number_format($tathbeet->value, 3, '.', ',') }}</span>
            </div>
            <div class="item">
                <label>عملة التثبيت:</label>
                <span>{{ $tathbeet->currency->name }}</span>
            </div>
            <div class="item">
                <label>كمية التثبيت:</label>
                <span>{{ $tathbeet->quantity }}</span>
            </div>
            <div class="item">
                <label>واحدة التثبيت:</label>
                <span>{{ $tathbeet->unit->name }}</span>
            </div>
            <div class="item">
                <label>حسم التثبيت:</label>
                <span>{{ $tathbeet->discount }}%</span>
            </div>
            <div class="item">
                <label>رقم الإيصال:</label>
                <span>{{ number_format($tathbeet->exchange, 3, '.', ',') }}</span>
            </div>
            <div class="item">
                <label>سعر البورصة:</label>
                <span>{{ number_format($tathbeet->stockExchange, 3, '.', ',') }}</span>
            </div>
            <div class="item">
                <label>اسم الزبون:</label>
                <span>{{ $tathbeet->customer->name ?? 'لا يوجد' }}</span>
            </div>
        </div>
  
    </div>
</body>

</html>
