@php
    $accounts = [
        ['label' => __('admin.demo.as_admin'), 'note' => __('admin.demo.admin_note'), 'email' => config('qalam.demo.admin_email'), 'password' => config('qalam.demo.admin_password')],
        ['label' => __('admin.demo.as_editor'), 'note' => __('admin.demo.editor_note'), 'email' => config('qalam.demo.email'), 'password' => config('qalam.demo.password')],
    ];
@endphp
<div style="border:1px dashed rgba(128,128,128,.45);border-radius:.75rem;padding:.9rem 1rem;margin-bottom:1rem;font-size:.9rem;line-height:1.7">
    <strong>{{ __('admin.demo.title') }}</strong>
    @foreach ($accounts as $account)
        <div style="margin-top:.7rem;padding-top:.6rem;border-top:1px solid rgba(128,128,128,.25)">
            <div style="font-weight:600">{{ $account['label'] }}</div>
            <div style="opacity:.75;font-size:.82rem">{{ $account['note'] }}</div>
            <div style="margin-top:.25rem">{{ __('admin.demo.email') }}: <code dir="ltr">{{ $account['email'] }}</code></div>
            <div>{{ __('admin.demo.password') }}: <code dir="ltr">{{ $account['password'] }}</code></div>
            <button type="button"
                x-on:click="$wire.set('data.email', @js($account['email'])); $wire.set('data.password', @js($account['password']))"
                style="margin-top:.45rem;padding:.35rem .9rem;border-radius:.5rem;background:#0f3d3e;color:#fff;border:0;cursor:pointer;font:inherit">
                {{ __('admin.demo.fill') }}
            </button>
        </div>
    @endforeach
    <div style="margin-top:.6rem;opacity:.7;font-size:.82rem">{{ __('admin.demo.reset_note') }}</div>
</div>
