    <!DOCTYPE html>
    <html lang="ar">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta http-equiv="X-UA-Compatible" content="ie=edge">
        {{-- <title>فاتورة شراء</title> --}}
        <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet">
        <style>
            body {
                font-family: 'Cairo', sans-serif;
                direction: rtl;
                margin: 0;
                padding: 0;
                /* background-color: #ffffff; */
                color: #333333;
            }



            .basic-info {
                margin-bottom: 20px;

            }

            .basic-info table {
                width: 100%;
                border-collapse: collapse;

            }

            .basic-info td {
                padding: 5px;
                vertical-align: top;

                /* margin: 100px; */
            }
        </style>
    </head>


    <div class="basic-info">
        <table>
            <tr>
                <td>
                    @foreach ($selectedFields as $item)
                        @php
                            // dd($selectedFields);
                            $targetName = $item['name'];
                            // تحقق من العلاقة وتعيين القيمة المناسبة
                            if ($targetName == 'customer_name') {
                                $value = $data->customer->name ?? '_';
                            } elseif ($targetName == 'customer_phone') {
                                $value = $data->customer->phone ?? '_';
                            } elseif ($targetName == 'customer_address') {
                                $value = $data->customer->address ?? '_';
                            } elseif ($targetName == 'storehouse') {
                                $value = $data->storehouse->name ?? '_';
                            } elseif ($targetName == 'supplier_name') {
                                $value = $data->supplier->name ?? '_';
                            } elseif ($targetName == 'supplier_phone') {
                                $value = $data->supplier->phone ?? '_';
                            } elseif ($targetName == 'supplier_address') {
                                $value = $data->supplier->address ?? '_';
                            } elseif ($targetName == 'tathbeet_number') {
                                $value = $data->tathbeet->number ?? '_';
                            } elseif ($targetName == 'tathbeet_value') {
                                $value = $data->tathbeet->value ?? '_';
                            } elseif ($targetName == 'tathbeet_quantity') {
                                $value = $data->tathbeet->quantity ?? '_';
                            } elseif ($targetName == 'tathbeet_discount') {
                                $value = $data->tathbeet->discount ?? '_';
                            } elseif ($targetName == 'price_type') {
                                $value = $data->priceType->type ?? '_';
                            } elseif ($targetName == 'box') {
                                $value = $data->box->name ?? '_';
                            } elseif ($targetName == 'project_name') {
                                $value = $data->project->name ?? '_';
                            } elseif ($targetName == 'is_priced') {
                                if ($data->is_priced == 1) {
                                    $value = 'مسعر';
                                } else {
                                    $value = 'غير مسعر';
                                }
                            } elseif ($targetName == 'percent_discount' && $data->percent_discount) {
                                $value = $data->total_net_price / (1 + $data->percent_discount / 100);
                            } elseif ($targetName == 'const_discount' && $data->const_discount) {
                                $value = $data->total_net_price + $data->const_discount;
                            } elseif ($targetName == 'company_name') {
                                $value = $company->name;
                            } elseif ($targetName == 'sumCodeTitle') {
                                $value = $item['value'];
                            } elseif ($targetName == 'title') {
                                $value = $item['value'];
                            } else {
                                // تعيين القيمة مباشرة إذا لم تكن هناك علاقة
                                $value = $data->$targetName ?? '';
                            }
                        @endphp

                        @if ($item['index'] <= 124 && $item['index'] > 94)
                            {{-- إذا كان المؤشر من 1 إلى 8 --}}
                            @if ($item['name'] == 'qr_code')
                                <div> {!! $qrCode !!} <!-- Display the QR code -->
                                </div> <br>
                            @elseif($item['name'] == 'qr_fake_path')
                                @if ($company->qr_fake_path)
                                    <div> <img style="height: auto; width: 150px;"
                                            src="{{ public_path('files/' . $company->qr_fake_path) }}">
                                    </div> <br>
                                @else
                                    <div></div> <br>
                                @endif
                            @elseif($item['name'] == 'logo_company')
                                <div>
                                    @if ($company->logo_one)
                                        <img style="height: auto; width: 150px;"
                                            src="{{ public_path('images/' . $company->logo_one) }}">
                                        <br>
                                    @else
                                        <div></div>
                                        <br>
                                    @endif
                                </div>
                            @elseif($item['name'] == 'title' || $item['name'] == 'sumCodeTitle')
                                <h2 style="text-align: center">{{ $value }}</h2>
                            @else
                                @if ($value != '_')
                                    <div>{{ $item['value'] . ' : ' . $value . ' ' . $item['suffix'] }}</div>
                                    <br>
                                @endif
                            @endif
                        @endif

                    @endforeach
                </td>

                {{--  --}}

                <td>
                    @foreach ($selectedFields as $item)
                        @php
                            // dd($selectedFields);
                            $targetName = $item['name'];
                            // تحقق من العلاقة وتعيين القيمة المناسبة
                            if ($targetName == 'customer_name') {
                                $value = $data->customer->name ?? '_';
                            } elseif ($targetName == 'customer_phone') {
                                $value = $data->customer->phone ?? '_';
                            } elseif ($targetName == 'customer_address') {
                                $value = $data->customer->address ?? '_';
                            } elseif ($targetName == 'storehouse') {
                                $value = $data->storehouse->name ?? '_';
                            } elseif ($targetName == 'supplier_name') {
                                $value = $data->supplier->name ?? '_';
                            } elseif ($targetName == 'supplier_phone') {
                                $value = $data->supplier->phone ?? '_';
                            } elseif ($targetName == 'supplier_address') {
                                $value = $data->supplier->address ?? '_';
                            } elseif ($targetName == 'tathbeet_number') {
                                $value = $data->tathbeet->number ?? '_';
                            } elseif ($targetName == 'tathbeet_value') {
                                $value = $data->tathbeet->value ?? '_';
                            } elseif ($targetName == 'tathbeet_quantity') {
                                $value = $data->tathbeet->quantity ?? '_';
                            } elseif ($targetName == 'tathbeet_discount') {
                                $value = $data->tathbeet->discount ?? '_';
                            } elseif ($targetName == 'price_type') {
                                $value = $data->priceType->type ?? '_';
                            } elseif ($targetName == 'box') {
                                $value = $data->box->name ?? '_';
                            } elseif ($targetName == 'project_name') {
                                $value = $data->project->name ?? '_';
                            } elseif ($targetName == 'is_priced') {
                                if ($data->is_priced == 1) {
                                    $value = 'مسعر';
                                } else {
                                    $value = 'غير مسعر';
                                }
                            } elseif ($targetName == 'percent_discount' && $data->percent_discount) {
                                $value = $data->total_net_price / (1 + $data->percent_discount / 100);
                            } elseif ($targetName == 'const_discount' && $data->const_discount) {
                                $value = $data->total_net_price + $data->const_discount;
                            } elseif ($targetName == 'company_name') {
                                $value = $company->name;
                            } elseif ($targetName == 'sumCodeTitle') {
                                $value = $item['value'];
                            } elseif ($targetName == 'title') {
                                $value = $item['value'];
                            } else {
                                // تعيين القيمة مباشرة إذا لم تكن هناك علاقة
                                $value = $data->$targetName ?? '';
                            }
                        @endphp

                        @if ($item['index'] <= 154 && $item['index'] > 124)
                            {{-- إذا كان المؤشر من 1 إلى 8 --}}
                            @if ($item['name'] == 'qr_code')
                                <div> {!! $qrCode !!} <!-- Display the QR code -->
                                </div> <br>
                            @elseif($item['name'] == 'qr_fake_path')
                                @if ($company->qr_fake_path)
                                    <div> <img style="height: auto; width: 150px;"
                                            src="{{ public_path('files/' . $company->qr_fake_path) }}">
                                    </div> <br>
                                @else
                                    <div></div> <br>
                                @endif
                            @elseif($item['name'] == 'logo_company')
                                <div>
                                    @if ($company->logo_one)
                                        <img style="height: auto; width: 150px;"
                                            src="{{ public_path('images/' . $company->logo_one) }}">
                                        <br>
                                    @else
                                        <div></div>
                                        <br>
                                    @endif
                                </div>
                            @elseif($item['name'] == 'title' || $item['name'] == 'sumCodeTitle')
                                <h2 style="text-align: center">{{ $value }}</h2>
                            @else
                                @if ($value != '_')
                                    <div>{{ $item['value'] . ' : ' . $value . ' ' . $item['suffix'] }}</div>
                                    <br>
                                @endif
                            @endif
                        @endif

                    @endforeach
                </td>
                {{--  --}}

                <td>
                    @foreach ($selectedFields as $item)
                        @php
                            // dd($selectedFields);
                            $targetName = $item['name'];
                            // تحقق من العلاقة وتعيين القيمة المناسبة
                            if ($targetName == 'customer_name') {
                                $value = $data->customer->name ?? '_';
                            } elseif ($targetName == 'customer_phone') {
                                $value = $data->customer->phone ?? '_';
                            } elseif ($targetName == 'customer_address') {
                                $value = $data->customer->address ?? '_';
                            } elseif ($targetName == 'storehouse') {
                                $value = $data->storehouse->name ?? '_';
                            } elseif ($targetName == 'supplier_name') {
                                $value = $data->supplier->name ?? '_';
                            } elseif ($targetName == 'supplier_phone') {
                                $value = $data->supplier->phone ?? '_';
                            } elseif ($targetName == 'supplier_address') {
                                $value = $data->supplier->address ?? '_';
                            } elseif ($targetName == 'tathbeet_number') {
                                $value = $data->tathbeet->number ?? '_';
                            } elseif ($targetName == 'tathbeet_value') {
                                $value = $data->tathbeet->value ?? '_';
                            } elseif ($targetName == 'tathbeet_quantity') {
                                $value = $data->tathbeet->quantity ?? '_';
                            } elseif ($targetName == 'tathbeet_discount') {
                                $value = $data->tathbeet->discount ?? '_';
                            } elseif ($targetName == 'price_type') {
                                $value = $data->priceType->type ?? '_';
                            } elseif ($targetName == 'box') {
                                $value = $data->box->name ?? '_';
                            } elseif ($targetName == 'project_name') {
                                $value = $data->project->name ?? '_';
                            } elseif ($targetName == 'is_priced') {
                                if ($data->is_priced == 1) {
                                    $value = 'مسعر';
                                } else {
                                    $value = 'غير مسعر';
                                }
                            } elseif ($targetName == 'percent_discount' && $data->percent_discount) {
                                $value = $data->total_net_price / (1 + $data->percent_discount / 100);
                            } elseif ($targetName == 'const_discount' && $data->const_discount) {
                                $value = $data->total_net_price + $data->const_discount;
                            } elseif ($targetName == 'company_name') {
                                $value = $company->name;
                            } elseif ($targetName == 'sumCodeTitle') {
                                $value = $item['value'];
                            } elseif ($targetName == 'title') {
                                $value = $item['value'];
                            } else {
                                // تعيين القيمة مباشرة إذا لم تكن هناك علاقة
                                $value = $data->$targetName ?? '';
                            }
                        @endphp

                        @if ($item['index'] <= 184 && $item['index'] > 154)
                            @if ($item['name'] == 'qr_code')
                                <div> {!! $qrCode !!} <!-- Display the QR code -->
                                </div> <br>
                            @elseif($item['name'] == 'qr_fake_path')
                                @if ($company->qr_fake_path)
                                    <div> <img style="height: auto; width: 150px;"
                                            src="{{ public_path('files/' . $company->qr_fake_path) }}">
                                    </div> <br>
                                @else
                                    <div></div> <br>
                                @endif
                            @elseif($item['name'] == 'logo_company')
                                <div>
                                    @if ($company->logo_one)
                                        <img style="height: auto; width: 150px;"
                                            src="{{ public_path('images/' . $company->logo_one) }}">
                                        <br>
                                    @else
                                        <div></div>
                                        <br>
                                    @endif
                                </div>
                            @elseif($item['name'] == 'title' || $item['name'] == 'sumCodeTitle')
                                <h2 style="text-align: center">{{ $value }}</h2>
                            @else
                                @if ($value != '_')
                                    <div>{{ $item['value'] . ' : ' . $value . ' ' . $item['suffix'] }}</div>
                                    <br>
                                @endif
                            @endif
                        @endif

                    @endforeach
                </td>

                <td>
                    @foreach ($selectedFields as $item)
                        @php
                            // dd($selectedFields);
                            $targetName = $item['name'];
                            // تحقق من العلاقة وتعيين القيمة المناسبة
                            if ($targetName == 'customer_name') {
                                $value = $data->customer->name ?? '_';
                            } elseif ($targetName == 'customer_phone') {
                                $value = $data->customer->phone ?? '_';
                            } elseif ($targetName == 'customer_address') {
                                $value = $data->customer->address ?? '_';
                            } elseif ($targetName == 'storehouse') {
                                $value = $data->storehouse->name ?? '_';
                            } elseif ($targetName == 'supplier_name') {
                                $value = $data->supplier->name ?? '_';
                            } elseif ($targetName == 'supplier_phone') {
                                $value = $data->supplier->phone ?? '_';
                            } elseif ($targetName == 'supplier_address') {
                                $value = $data->supplier->address ?? '_';
                            } elseif ($targetName == 'tathbeet_number') {
                                $value = $data->tathbeet->number ?? '_';
                            } elseif ($targetName == 'tathbeet_value') {
                                $value = $data->tathbeet->value ?? '_';
                            } elseif ($targetName == 'tathbeet_quantity') {
                                $value = $data->tathbeet->quantity ?? '_';
                            } elseif ($targetName == 'tathbeet_discount') {
                                $value = $data->tathbeet->discount ?? '_';
                            } elseif ($targetName == 'price_type') {
                                $value = $data->priceType->type ?? '_';
                            } elseif ($targetName == 'box') {
                                $value = $data->box->name ?? '_';
                            } elseif ($targetName == 'project_name') {
                                $value = $data->project->name ?? '_';
                            } elseif ($targetName == 'is_priced') {
                                if ($data->is_priced == 1) {
                                    $value = 'مسعر';
                                } else {
                                    $value = 'غير مسعر';
                                }
                            } elseif ($targetName == 'percent_discount' && $data->percent_discount) {
                                $value = $data->total_net_price / (1 + $data->percent_discount / 100);
                            } elseif ($targetName == 'const_discount' && $data->const_discount) {
                                $value = $data->total_net_price + $data->const_discount;
                            } elseif ($targetName == 'company_name') {
                                $value = $company->name;
                            } elseif ($targetName == 'sumCodeTitle') {
                                $value = $item['value'];
                            } elseif ($targetName == 'title') {
                                $value = $item['value'];
                            } else {
                                // تعيين القيمة مباشرة إذا لم تكن هناك علاقة
                                $value = $data->$targetName ?? '';
                            }
                        @endphp

                        @if ($item['index'] <= 214 && $item['index'] > 184)
                            {{-- إذا كان المؤشر من 1 إلى 8 --}}
                            @if ($item['name'] == 'qr_code')
                                <div> {!! $qrCode !!} <!-- Display the QR code -->
                                </div> <br>
                            @elseif($item['name'] == 'qr_fake_path')
                                @if ($company->qr_fake_path)
                                    <div> <img style="height: auto; width: 150px;"
                                            src="{{ public_path('files/' . $company->qr_fake_path) }}">
                                    </div> <br>
                                @else
                                    <div></div> <br>
                                @endif
                            @elseif($item['name'] == 'logo_company')
                                <div>
                                    @if ($company->logo_one)
                                        <img style="height: auto; width: 150px;"
                                            src="{{ public_path('images/' . $company->logo_one) }}">
                                        <br>
                                    @else
                                        <div></div>
                                        <br>
                                    @endif
                                </div>
                            @elseif($item['name'] == 'title' || $item['name'] == 'sumCodeTitle')
                                <h2 style="text-align: center">{{ $value }}</h2>
                            @else
                                @if ($value != '_')
                                    <div>{{ $item['value'] . ' : ' . $value . ' ' . $item['suffix'] }}</div>
                                    <br>
                                @endif
                            @endif
                        @endif

                    @endforeach
                </td>

            </tr>

            <tr>
                <td>
                    @foreach ($selectedFields as $item)
                        @php
                            // dd($selectedFields);
                            $targetName = $item['name'];
                            // تحقق من العلاقة وتعيين القيمة المناسبة
                            if ($targetName == 'customer_name') {
                                $value = $data->customer->name ?? '_';
                            } elseif ($targetName == 'customer_phone') {
                                $value = $data->customer->phone ?? '_';
                            } elseif ($targetName == 'customer_address') {
                                $value = $data->customer->address ?? '_';
                            } elseif ($targetName == 'storehouse') {
                                $value = $data->storehouse->name ?? '_';
                            } elseif ($targetName == 'supplier_name') {
                                $value = $data->supplier->name ?? '_';
                            } elseif ($targetName == 'supplier_phone') {
                                $value = $data->supplier->phone ?? '_';
                            } elseif ($targetName == 'supplier_address') {
                                $value = $data->supplier->address ?? '_';
                            } elseif ($targetName == 'tathbeet_number') {
                                $value = $data->tathbeet->number ?? '_';
                            } elseif ($targetName == 'tathbeet_value') {
                                $value = $data->tathbeet->value ?? '_';
                            } elseif ($targetName == 'tathbeet_quantity') {
                                $value = $data->tathbeet->quantity ?? '_';
                            } elseif ($targetName == 'tathbeet_discount') {
                                $value = $data->tathbeet->discount ?? '_';
                            } elseif ($targetName == 'price_type') {
                                $value = $data->priceType->type ?? '_';
                            } elseif ($targetName == 'box') {
                                $value = $data->box->name ?? '_';
                            } elseif ($targetName == 'project_name') {
                                $value = $data->project->name ?? '_';
                            } elseif ($targetName == 'is_priced') {
                                if ($data->is_priced == 1) {
                                    $value = 'مسعر';
                                } else {
                                    $value = 'غير مسعر';
                                }
                            } elseif ($targetName == 'percent_discount' && $data->percent_discount) {
                                $value = $data->total_net_price / (1 + $data->percent_discount / 100);
                            } elseif ($targetName == 'const_discount' && $data->const_discount) {
                                $value = $data->total_net_price + $data->const_discount;
                            } elseif ($targetName == 'company_name') {
                                $value = $company->name;
                            } elseif ($targetName == 'sumCodeTitle') {
                                $value = $item['value'];
                            } elseif ($targetName == 'title') {
                                $value = $item['value'];
                            } else {
                                // تعيين القيمة مباشرة إذا لم تكن هناك علاقة
                                $value = $data->$targetName ?? '';
                            }
                        @endphp

                        @if ($item['index'] <= 230 && $item['index'] > 214)
                            {{-- إذا كان المؤشر من 1 إلى 8 --}}
                            @if ($item['name'] == 'qr_code')
                                <div> {!! $qrCode !!} <!-- Display the QR code -->
                                </div> <br>
                            @elseif($item['name'] == 'qr_fake_path')
                                @if ($company->qr_fake_path)
                                    <div> <img style="height: auto; width: 150px;"
                                            src="{{ public_path('files/' . $company->qr_fake_path) }}">
                                    </div> <br>
                                @else
                                    <div></div> <br>
                                @endif
                            @elseif($item['name'] == 'logo_company')
                                <div>
                                    @if ($company->logo_one)
                                        <img style="height: auto; width: 150px;"
                                            src="{{ public_path('images/' . $company->logo_one) }}">
                                        <br>
                                    @else
                                        <div></div>
                                        <br>
                                    @endif
                                </div>
                            @elseif($item['name'] == 'title' || $item['name'] == 'sumCodeTitle')
                                <h2 style="text-align: center">{{ $value }}</h2>
                            @else
                                @if ($value != '_')
                                    <div>{{ $item['value'] . ' : ' . $value . ' ' . $item['suffix'] }}</div>
                                    <br>
                                @endif
                            @endif
                        @endif

                    @endforeach
                </td>

            </tr>
        </table>

    </div>
