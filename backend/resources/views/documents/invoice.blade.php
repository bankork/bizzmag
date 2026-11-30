<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Invoice {{ $invoice['number'] }}</title>
<style>
    @page { margin: 18mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #1f1a24; }
    .header { width: 100%; }
    .header td { vertical-align: top; }
    .logo { max-height: 60px; max-width: 160px; }
    .business-name { font-size: 15pt; font-weight: bold; color: #5b2a86; }
    .muted { color: #6b6474; }
    h1 { font-size: 20pt; margin: 0; color: #5b2a86; text-align: right; }
    .meta { text-align: right; margin-top: 4px; }
    .bill-to { margin: 22px 0 12px; }
    table.lines { width: 100%; border-collapse: collapse; margin-top: 8px; }
    table.lines th { background: #f2edf7; text-align: left; padding: 7px 6px; font-size: 9pt; border-bottom: 1px solid #d9cfe5; }
    table.lines td { padding: 7px 6px; border-bottom: 1px solid #eee9f2; }
    .num, table.lines th.num { text-align: right; white-space: nowrap; }
    table.totals { width: 55%; margin-left: 45%; border-collapse: collapse; margin-top: 12px; }
    table.totals td { padding: 4px 6px; }
    .grand td { font-size: 12pt; font-weight: bold; border-top: 2px solid #5b2a86; padding-top: 8px; }
    .balance td { font-weight: bold; }
    .footer { margin-top: 36px; font-size: 9pt; color: #6b6474; text-align: center; }
</style>
</head>
<body>
<table class="header">
    <tr>
        <td>
            @if ($business['logo'])
                <img class="logo" src="{{ $business['logo'] }}" alt=""><br>
            @endif
            <div class="business-name">{{ $business['name'] }}</div>
            @if ($business['address'])<div class="muted">{{ $business['address'] }}</div>@endif
            @if ($business['phone'])<div class="muted">{{ $business['phone'] }}</div>@endif
            @if ($business['email'])<div class="muted">{{ $business['email'] }}</div>@endif
        </td>
        <td>
            <h1>INVOICE</h1>
            <div class="meta"><strong>{{ $invoice['number'] }}</strong></div>
            <div class="meta muted">{{ $invoice['date'] }}</div>
            <div class="meta muted">Visit {{ $invoice['visit'] }}</div>
        </td>
    </tr>
</table>

<div class="bill-to"><span class="muted">Bill to</span><br><strong>{{ $invoice['customer'] }}</strong></div>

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
