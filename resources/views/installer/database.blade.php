@extends('installer.layout')

@section('content')
    <h1>{{ __('installer.database.heading') }}</h1>
    <p class="lead">{{ __('installer.database.lead') }}</p>

    <form method="post" action="{{ route('installer.database.save') }}">
        @csrf
        {{-- Rendered with the right fields visible, so they stay correct after a validation error too. --}}
        @php($sqlite = old('driver') === 'sqlite')
        <label for="driver">{{ __('installer.database.driver') }}</label>
        <select id="driver" name="driver" onchange="document.querySelectorAll('[data-mysql]').forEach(e => e.style.display = this.value === 'mysql' ? '' : 'none'); document.querySelectorAll('[data-sqlite]').forEach(e => e.style.display = this.value === 'sqlite' ? '' : 'none'); document.querySelectorAll('[data-mysql-required]').forEach(e => e.required = this.value === 'mysql')">
            <option value="mysql" @selected(old('driver', 'mysql') === 'mysql')>MySQL / MariaDB</option>
            <option value="sqlite" @selected(old('driver') === 'sqlite')>{{ __('installer.database.sqlite') }}</option>
        </select>

        <div class="row" data-mysql @style(['display: none' => $sqlite])>
            <div>
                <label for="host">{{ __('installer.database.host') }}</label>
                <input id="host" name="host" class="ltr" value="{{ old('host', 'localhost') }}" data-mysql-required @required(! $sqlite)>
            </div>
            <div>
                <label for="port">{{ __('installer.database.port') }}</label>
                <input id="port" name="port" class="ltr" value="{{ old('port', '3306') }}" inputmode="numeric" data-mysql-required @required(! $sqlite)>
            </div>
        </div>

        <label for="database">{{ __('installer.database.name') }}</label>
        <input id="database" name="database" class="ltr" value="{{ old('database') }}" required>
        <div class="hint" data-mysql @style(['display: none' => $sqlite])>{{ __('installer.database.cpanel_hint') }}</div>
        <div class="hint" data-sqlite @style(['display: none' => ! $sqlite])>{{ __('installer.database.sqlite_hint') }}</div>

        <div data-mysql @style(['display: none' => $sqlite])>
            <label for="username">{{ __('installer.database.username') }}</label>
            <input id="username" name="username" class="ltr" value="{{ old('username') }}" autocomplete="off" data-mysql-required @required(! $sqlite)>

            <label for="password">{{ __('installer.database.password') }}</label>
            <input id="password" name="password" type="password" class="ltr" autocomplete="new-password">
        </div>

        <div class="actions">
            <a class="btn ghost" href="{{ route('installer.requirements') }}">{{ __('installer.back') }}</a>
            <button class="btn" type="submit">{{ __('installer.database.submit') }}</button>
        </div>
    </form>
@endsection
