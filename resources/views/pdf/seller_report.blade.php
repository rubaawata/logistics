<!DOCTYPE html>
<html dir="rtl" lang="ar">

<head>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: "Arial", sans-serif;
            direction: rtl;
            text-align: right;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            font-size: 14px;
        }

        th,
        td {
            border: 1px solid #444;
            padding: 6px 8px;
            vertical-align: middle;
            text-align: center;
        }

        th {
            background-color: #f2f2f2;
            font-weight: bold;
        }

        .header-table td {
            border: none;
        }

        .logo {
            width: 160px;
            height: auto;
        }

        .total-row td {
            font-weight: bold;
        }

        .summary-table {
            margin-top: 20px;
            width: 50%;
            float: left;
        }

        .summary-table td {
            text-align: center;
            border: 1px solid #444;
        }

        .summary-table .label {
            background-color: #f9f9f9;
            font-weight: bold;
        }
    </style>
</head>

<body>
    <table class="header-table" style="width:100%; margin-bottom: 10px;">
        <tr>
            <td style="width:25%;"><strong>اسم التاجر / المسوق :</strong> {{ $seller_name }}</td>
            <td style="width:25%;"><strong>التاريخ :</strong> {{ $report_date  }}</td>
            <td style="width:25%;" rowspan="2" align="center">
                <img src="{{ asset('lading-logo.PNG') }}" class="logo" alt="Logo">
            </td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th>اسم الزبون</th>
                <th>منطقة التوصيل</th>
                <th>وصف الشحنة</th>
                <th>الحالة</th>
                <th>السبب</th>
                <th>عدد المنتجات</th>
                <th>عدد المنتجات الموصلة</th>
                <th>جهة تحمّل تكلفة التوصيل</th>
                
                <th>المبلغ المستحق</th>
                <th>أجور التوصيل</th>
            </tr>
        </thead>
        <tbody>
            @php
                $total_delivery_cost = 0;
            @endphp
            @foreach($packages as $package)
                <tr>
                    <td>{{ $package->Customer->name ?? '' }}</td>
                    <td>{{ $package->area->name ?? '' }}</td>
                    <td>{{ $package->description ?: '---' }}</td>
                    <td>{{ $package->postponed_row ? $package->postponedLabel() : (getPackageStatus($package->status, $package->delivery_date) ?? '---') }}</td>
                    <td>{{ $package->reportReason() }}</td>
                    <td>{{ $package->pieces_count ?? '---' }}</td>
                    <td>{{ $package->delivered_pieces_count ?? '---' }}</td>
                    <td>{{ $package->postponed_row ? '---' : (getDeliveryFeePayer($package->delivery_fee_payer, $package->status, $package->failure_reason) ?? '---') }}</td>
                    <td>
                        @if($package->status == 1)
                            {{ number_format($package->paid_amount - $package->delivery_cost ?? 0) }}
                        @elseif($package->postponed_row)
                            0
                        @endif
                    </td>
                    
                    <td>
                        @if($package->status == 1 || ($package->status == 3 && $package->failure_reason == 'client_refuse_to_accept_order'))
                            {{ number_format($package->delivery_cost ?? 0) }}
                            @php
                                $total_delivery_cost += $package->delivery_cost;
                            @endphp
                        @elseif($package->postponed_row)
                            0
                        @endif
                    </td>
                </tr>
            @endforeach

            <tr class="total-row">
                <td colspan="8">المجموع</td>
                <td>{{ number_format($packages->where('status', 1)->sum(fn($p) => $p->paid_amount - $p->delivery_cost)) }}</td>
                <td>{{ number_format($total_delivery_cost) }}</td>
            </tr>
        </tbody>
    </table>

    {{--@php
        $total_package_cost = $packages->sum('package_cost');
        $total_delivery_cost = $packages->sum('delivery_cost');
        $grand_total = $total_package_cost + $total_delivery_cost;
    @endphp

    <table class="summary-table">
        <tr>
            <td class="label">إجمالي المبالغ المستحقة</td>
            <td>{{ number_format($total_package_cost) }}</td>
        </tr>
        <tr>
            <td class="label">إجمالي أجور التوصيل</td>
            <td>{{ number_format($total_delivery_cost) }}</td>
        </tr>
        <tr>
            <td class="label">المجموع الكلي</td>
            <td><strong>{{ number_format($grand_total) }}</strong></td>
        </tr>
    </table>--}}

</body>
</html>
