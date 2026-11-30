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
            <h1>{{ $title }}</h1>
            <div class="meta"><strong>{{ $number }}</strong></div>
            @foreach ($meta as $line)
                <div class="meta muted">{{ $line }}</div>
            @endforeach
        </td>
    </tr>
</table>
