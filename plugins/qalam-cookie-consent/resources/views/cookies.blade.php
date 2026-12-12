@if ($rows !== [])
    <details>
        <summary>{{ __('qalam-cookie-consent::messages.cookies_count', ['count' => count($rows)]) }}</summary>
        <ul>
            @foreach ($rows as $row)
                <li><code>{{ $row['name'] }}</code>@if ($row['provider'] !== '') · {{ $row['provider'] }}@endif @if ($row['purpose'] !== '')— {{ $row['purpose'] }}@endif</li>
            @endforeach
        </ul>
    </details>
@endif
