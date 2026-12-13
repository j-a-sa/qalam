@extends('installer.layout')

@section('content')
    @php($windows = PHP_OS_FAMILY === 'Windows')
    <h1>{{ __('installer.done.heading') }}</h1>
    <p class="lead">{{ $windows ? __('installer.done.lead_windows') : __('installer.done.lead') }}</p>

    <div class="note">
        <div>{{ $windows ? __('installer.done.cron_windows') : __('installer.done.cron') }}</div>
        @if ($windows)
            <code class="ltr" style="display:block;margin-top:8px;word-break:break-all">php "{{ base_path('artisan') }}" schedule:work</code>
        @else
            <code class="ltr" style="display:block;margin-top:8px;word-break:break-all">* * * * * cd {{ base_path() }} && php artisan schedule:run >> /dev/null 2>&1</code>
        @endif
    </div>

    <div class="actions">
        <a class="btn ghost" href="{{ url('/') }}">{{ __('installer.done.view_site') }}</a>
        <a class="btn" href="{{ $adminUrl }}">{{ __('installer.done.go_admin') }}</a>
    </div>
@endsection
