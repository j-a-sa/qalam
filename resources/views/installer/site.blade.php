@extends('installer.layout')

@section('content')
    <h1>{{ __('installer.site.heading') }}</h1>
    <p class="lead">{{ __('installer.site.lead') }}</p>

    <form method="post" action="{{ route('installer.site.save') }}">
        @csrf

        <label for="site_title">{{ __('installer.site.title') }}</label>
        <input id="site_title" name="site_title" value="{{ old('site_title') }}" required>

        <label for="site_url">{{ __('installer.site.url') }}</label>
        <input id="site_url" name="site_url" class="ltr" value="{{ old('site_url', $defaultUrl) }}" required>
        <div class="hint">{{ __('installer.site.url_hint') }}</div>

        <label for="default_locale">{{ __('installer.site.default_locale') }}</label>
        <select id="default_locale" name="default_locale">
            @foreach (config('qalam.locales') as $code => $locale)
                <option value="{{ $code }}" @selected(old('default_locale', app()->getLocale()) === $code)>{{ $locale['name'] }}</option>
            @endforeach
        </select>

        <h1 style="margin-top:28px;font-size:18px">{{ __('installer.site.admin_heading') }}</h1>

        <label for="admin_name">{{ __('installer.site.admin_name') }}</label>
        <input id="admin_name" name="admin_name" value="{{ old('admin_name') }}" required>

        <label for="admin_email">{{ __('installer.site.admin_email') }}</label>
        <input id="admin_email" name="admin_email" type="email" class="ltr" value="{{ old('admin_email') }}" required>

        <label for="admin_password">{{ __('installer.site.admin_password') }}</label>
        <input id="admin_password" name="admin_password" type="password" class="ltr" autocomplete="new-password" required>
        <div class="hint">{{ __('installer.site.password_hint') }}</div>

        <label for="admin_password_confirmation">{{ __('installer.site.admin_password_confirmation') }}</label>
        <input id="admin_password_confirmation" name="admin_password_confirmation" type="password" class="ltr" autocomplete="new-password" required>

        <p class="note" style="margin-top:24px;font-size:13px">{{ __('installer.license.notice') }} <a href="{{ __('installer.license.url') }}" target="_blank" rel="noopener">{{ __('installer.license.link') }}</a></p>

        <div class="actions">
            <span></span>
            <button class="btn" type="submit">{{ __('installer.site.finish') }}</button>
        </div>
    </form>
@endsection
