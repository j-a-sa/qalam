@extends('installer.layout')

@section('content')
    <h1>{{ __('installer.welcome.heading') }}</h1>
    <p class="lead">{{ __('installer.welcome.lead') }}</p>

    <ul>
        <li>{{ __('installer.welcome.need_db') }}</li>
        <li>{{ __('installer.welcome.need_nothing') }}</li>
        <li>{{ __('installer.welcome.need_cron') }}</li>
    </ul>

    <div class="actions">
        <span></span>
        <a class="btn" href="{{ route('installer.requirements') }}">{{ __('installer.start') }}</a>
    </div>
@endsection
