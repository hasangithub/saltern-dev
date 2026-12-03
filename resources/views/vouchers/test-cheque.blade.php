<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Test Refund Cheque</title>

    <style>
        @page {
            size: 88mm 177mm;
            margin: 0;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            width: 88mm;
            height: 177mm;
            font-family: "DejaVu Sans", sans-serif;
            font-weight: bold;
            color: #000;
        }

        /*
        |--------------------------------------------------------------------------
        | PORTRAIT PAGE
        |--------------------------------------------------------------------------
        */

        .cheque-page {
            position: relative;
            width: 88mm;
            height: 177mm;
            margin: 0;
            padding: 0;
            overflow: hidden;
        }

        /*
        |--------------------------------------------------------------------------
        | LANDSCAPE CHEQUE LAYOUT
        |--------------------------------------------------------------------------
        | Original cheque dimensions:
        | Width  = 177mm
        | Height = 88mm
        |
        | Rotate clockwise 90 degrees for portrait printing.
        */

        .cheque-layout {
            position: absolute;
            top: 0;
            left: 88mm;

            width: 177mm;
            height: 88mm;

            transform-origin: top left;
            transform: rotate(90deg) scale(1);

            overflow: hidden;
            background: #fff;
        }

        /*
        |--------------------------------------------------------------------------
        | CHEQUE FIELD POSITIONS (177mm x 88mm landscape coordinates)
        |--------------------------------------------------------------------------
        */

        /* Optional cheque number */
        .cheque-number {
            position: absolute;
            top: 3.5mm;
            left: 10mm;
            width: 40mm;
            font-size: 8.5pt;
        }

        /* 8-box date row: [D][D][M][M][2][0][Y][Y] */
        .cheque-date {
            position: absolute;
            top: 8.5mm;
            right: 8.5mm;
            width: 44mm;
            font-size: 11.5pt;
            line-height: 1;
            white-space: nowrap;
        }

        .date-digit {
            display: inline-block;
            width: 5.5mm;
            text-align: center;
        }

        /* '2' and '0' are already pre-printed on the cheque leaflet */
        .date-preprinted-20 {
            visibility: hidden;
        }

        /* Payee name ("Pay ______ or Order") */
        .cheque-payee {
            position: absolute;
            top: 22.5mm;
            left: 20mm;
            width: 144mm;
            font-size: 11pt;
            white-space: nowrap;
            overflow: hidden;
        }

        /* Amount in words */
        .cheque-words {
            position: absolute;
            top: 32.5mm;
            left: 24mm;
            width: 100mm;
            font-size: 9.5pt;
            line-height: 1.45;
        }

        /* Numeric amount */
        .cheque-amount {
            position: absolute;
            top: 34.5mm;
            right: 9.5mm;
            width: 42mm;
            text-align: right;
            font-size: 11.5pt;
            white-space: nowrap;
        }

        /*
        |--------------------------------------------------------------------------
        | PDF PRINT
        |--------------------------------------------------------------------------
        */

        @media print {
            html,
            body {
                width: 88mm;
                height: 177mm;
                margin: 0;
                padding: 0;
            }

            .cheque-page {
                margin: 0;
                padding: 0;
                page-break-after: avoid;
            }
        }
    </style>
</head>

<body>

    <div class="cheque-page">

        <div class="cheque-layout">

            {{-- CHEQUE NUMBER --}}
            @if(!empty($cheque->cheque_no))
            <div class="cheque-number">
                {{ $cheque->cheque_no }}
            </div>
            @endif

            @php
                $date = \Carbon\Carbon::parse($cheque->cheque_date ?? '2026-12-03');
                $d1 = substr($date->format('d'), 0, 1);
                $d2 = substr($date->format('d'), 1, 1);
                $m1 = substr($date->format('m'), 0, 1);
                $m2 = substr($date->format('m'), 1, 1);
                $y1 = substr($date->format('y'), 0, 1); // 2
                $y2 = substr($date->format('y'), 1, 1); // 6
            @endphp

            {{-- DATE: DDMM + [20 pre-printed] + YY --}}
            <div class="cheque-date">
                <span class="date-digit date-d1">{{ $d1 }}</span><span class="date-digit date-d2">{{ $d2 }}</span><span class="date-digit date-m1">{{ $m1 }}</span><span class="date-digit date-m2">{{ $m2 }}</span><span class="date-digit date-preprinted-20">2</span><span class="date-digit date-preprinted-20">0</span><span class="date-digit date-y1">{{ $y1 }}</span><span class="date-digit date-y2">{{ $y2 }}</span>
            </div>

            {{-- PAYEE NAME --}}
            <div class="cheque-payee">
                ** {{ strtoupper($cheque->name) }} **
            </div>

            {{-- AMOUNT IN WORDS --}}
            <div class="cheque-words">
                ** {{ $amountWords }} **
            </div>

            {{-- NUMERIC AMOUNT --}}
            <div class="cheque-amount">
                ** {{ number_format((float) $cheque->amount, 2) }} **
            </div>

        </div>

    </div>

</body>

</html>