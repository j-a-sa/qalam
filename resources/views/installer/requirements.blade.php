@extends('installer.layout')

@section('content')
    <h1>{{ __('installer.requirements.heading') }}</h1>
    <p class="lead">{{ __('installer.requirements.lead') }}</p>

    <table>
        @foreach ($groups as $group => $items)
            <tr><th colspan="2">{{ __('installer.requirements.groups.'.$group) }}</th></tr>
            @foreach ($items as $item)
                <tr>
                    <td class="ltr">{{ $item['label'] }} @if ($item['current'])<small>({{ $item['current'] }})</small>@endif</td>
                    <td style="text-align:end" class="{{ $item['ok'] ? 'ok' : 'bad' }}">{{ $item['ok'] ? '✓' : '✗' }}</td>
                </tr>
            @endforeach
        @endforeach
    </table>

    @unless ($passes)
        <p class="errors" style="margin-top:16px">{{ __('installer.requirements.failed') }}</p>
    @endunless

    <div class="actions">
        <a class="btn ghost" href="{{ route('installer.requirements') }}">{{ __('installer.recheck') }}</a>
        @if ($passes)
            <a class="btn" href="{{ route('installer.database') }}">{{ __('installer.next') }}</a>
        @else
            <button class="btn" disabled>{{ __('installer.next') }}</button>
        @endif
    </div>
@endsection
