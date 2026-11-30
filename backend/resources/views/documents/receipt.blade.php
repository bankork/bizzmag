<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Receipt {{ $receipt['number'] }}</title>
@include('documents.partials.style')
</head>
<body>
@if ($receipt['reversed'])
    <div class="stamp">REVERSED</div>
@endif
@include('documents.partials.header', ['title' => 'RECEIPT', 'number' => $receipt['number'], 'meta' => array_filter([
    $receipt['date'],
    'Visit '.$receipt['visit'],
    $receipt['invoice'] ? 'Invoice '.$receipt['invoice'] : null,
])])

<div class="bill-to"><span class="muted">Received from</span><br><strong>{{ $receipt['customer'] }}</strong></div>
@if ($receipt['part_payment'])
    <div class="note">Part payment, visit not yet invoiced. The total below is the bill at the time of payment.</div>
@endif
@if ($receipt['reversed'])
    <div class="note">This payment was reversed on {{ $receipt['reversed_on'] }} and no longer counts towards the bill.</div>
@endif

<table class="lines">
    <thead>
        <tr>
            <th>Payment</th>
            <th>Reference</th>
            <th class="num">Amount</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>{{ $receipt['method'] }}</td>
            <td>{{ $receipt['reference'] }}</td>
            <td class="num">{{ $receipt['amount'] }}</td>
        </tr>
    </tbody>
</table>

<table class="totals">
    <tr><td>{{ $receipt['part_payment'] ? 'Bill so far' : 'Bill total' }}</td><td class="num">{{ $receipt['total'] }}</td></tr>
    <tr><td>Paid so far</td><td class="num">{{ $receipt['paid'] }}</td></tr>
    <tr class="balance"><td>Balance after this payment</td><td class="num">{{ $receipt['balance'] }}</td></tr>
</table>

@if ($business['footer'])
    <div class="footer">{{ $business['footer'] }}</div>
@endif
</body>
</html>
