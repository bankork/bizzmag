<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Invoice {{ $invoice['number'] }}</title>
@include('documents.partials.style')
</head>
<body>
@if ($invoice['voided'])
    <div class="stamp">VOIDED</div>
@endif
@include('documents.partials.header', ['title' => 'INVOICE', 'number' => $invoice['number'], 'meta' => array_filter([$invoice['date'], 'Visit '.$invoice['visit']])])

<div class="bill-to"><span class="muted">Bill to</span><br><strong>{{ $invoice['customer'] }}</strong></div>
@if ($invoice['voided'])
    <div class="note">This invoice was voided and is no longer due.</div>
@endif

<table class="lines">
    <thead>
        <tr>
            <th>Item</th>
            <th class="num">Qty</th>
            <th class="num">Price</th>
            <th class="num">Discount</th>
            <th class="num">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $line)
            <tr>
                <td>{{ $line['description'] }}</td>
                <td class="num">{{ $line['quantity'] }}</td>
                <td class="num">{{ $line['unit'] }}</td>
                <td class="num">{{ $line['discount'] }}</td>
                <td class="num">{{ $line['amount'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>Subtotal</td><td class="num">{{ $totals['subtotal'] }}</td></tr>
    @if ($totals['line_discounts'])
        <tr><td>Discounts on items</td><td class="num">-{{ $totals['line_discounts'] }}</td></tr>
    @endif
    @if ($totals['invoice_discount'])
        <tr><td>{{ $totals['invoice_discount_label'] }}</td><td class="num">-{{ $totals['invoice_discount'] }}</td></tr>
    @endif
    @if ($totals['tax'])
        <tr><td>{{ $totals['tax_label'] }}</td><td class="num">{{ $totals['tax'] }}</td></tr>
    @endif
    <tr class="grand"><td>Total</td><td class="num">{{ $totals['total'] }}</td></tr>
    <tr><td>Paid so far</td><td class="num">{{ $totals['paid'] }}</td></tr>
    <tr class="balance"><td>Balance</td><td class="num">{{ $totals['balance'] }}</td></tr>
</table>

@if ($business['footer'])
    <div class="footer">{{ $business['footer'] }}</div>
@endif
</body>
</html>
