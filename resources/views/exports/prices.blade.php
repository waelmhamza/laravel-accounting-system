<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Document</title>
</head>

<body dir="rtl">

    <table style="border-collapse: collapse; width: 100%">
        <tr>
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">اسم المنتج</th>
        @foreach ($priceTypes as $priceType)
            <th style="font-weight: bold; border: 1px solid black; background-color: #f2f2f2;">{{ $priceType }}</th>
            @endforeach
        </tr>

        {{-- <tbody> --}}
            @foreach ($prices->groupBy('product.id') as $productId => $productPrices)
                @php
                    $product = $productPrices->first()->product ?? null;
                @endphp
                <tr>
                    <td style="border: 1px solid black;">{{ $product->name ?? 'N/A' }}</td>
                    @foreach ($priceTypes as $priceType)
                        @php
                            $priceValue = $productPrices->firstWhere('priceType.name', $priceType)->value ?? null;
                        @endphp
                        <td style="border: 1px solid black;">
                            {{ $priceValue !== null ? number_format($priceValue, 3, '.', ',') : 'N/A' }}</td>
                    @endforeach
                </tr>
            @endforeach
        {{-- </tbody> --}}


    </table>

</body>

</html>
