<p style="margin:.35rem 0 0" dir="ltr"><code style="white-space:pre-wrap;word-break:break-word">{{ \Illuminate\Support\Str::limit($detail['message'], 500) }}</code></p>
@if ($detail['file'])
    <p style="margin:.25rem 0 0">{{ __('plugins.error_location') }} <code dir="ltr">{{ $detail['file'] }}</code> · {{ __('plugins.error_line', ['line' => $detail['line']]) }}</p>
@endif
