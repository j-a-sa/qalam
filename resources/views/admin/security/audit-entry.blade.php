@php($t = fn (string $key) => __('security.audit.'.$key))
<div style="display:flex;flex-direction:column;gap:1rem;font-size:.875rem">
    <dl style="display:grid;grid-template-columns:max-content 1fr;gap:.375rem 1rem;margin:0">
        <dt style="font-weight:600">{{ $t('when') }}</dt><dd style="margin:0">{{ qalam_date($entry->created_at, true) }}</dd>
        <dt style="font-weight:600">{{ $t('user') }}</dt><dd style="margin:0">{{ $entry->user_name ?: $t('system') }}</dd>
        <dt style="font-weight:600">{{ $t('source') }}</dt><dd style="margin:0">{{ __('security.audit.sources.'.($entry->source ?: 'web')) }}</dd>
        @if ($entry->subject)
            <dt style="font-weight:600">{{ $t('subject') }}</dt><dd style="margin:0;word-break:break-word">{{ $entry->subject }}</dd>
        @endif
        @if ($entry->ip)
            <dt style="font-weight:600">{{ $t('ip') }}</dt><dd style="margin:0" dir="ltr">{{ $entry->ip }}</dd>
        @endif
        @if ($entry->user_agent)
            <dt style="font-weight:600">{{ $t('agent') }}</dt><dd style="margin:0">{{ \App\Core\Security\UserAgent::describe($entry->user_agent) }}</dd>
        @endif
    </dl>

    @if (! empty($entry->properties))
        <div>
            <p style="margin:0 0 .375rem;font-weight:600">{{ $t('details') }}</p>
            <pre style="margin:0;padding:.75rem;border-radius:.5rem;background:rgba(127,127,127,.1);white-space:pre-wrap;word-break:break-word" dir="ltr">{{ json_encode($entry->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
        </div>
    @endif

    @php($before = (array) ($entry->changes['before'] ?? []))
    @php($after = (array) ($entry->changes['after'] ?? []))
    @php($show = fn ($value) => match (true) { $value === null => '—', is_bool($value) => $value ? 'true' : 'false', is_scalar($value) => (string) $value, default => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) })
    @if ($before !== [] || $after !== [])
        <div style="overflow-x:auto">
            <p style="margin:0 0 .375rem;font-weight:600">{{ $t('changes') }}</p>
            <table style="width:100%;border-collapse:collapse">
                <thead>
                    <tr>
                        <th style="text-align:start;padding:.25rem .5rem">{{ $t('field') }}</th>
                        <th style="text-align:start;padding:.25rem .5rem">{{ $t('before') }}</th>
                        <th style="text-align:start;padding:.25rem .5rem">{{ $t('after') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $field)
                        <tr style="border-top:1px solid rgba(127,127,127,.2);vertical-align:top">
                            <td style="padding:.25rem .5rem;font-family:ui-monospace,monospace" dir="ltr">{{ $field }}</td>
                            <td style="padding:.25rem .5rem;word-break:break-word">{{ array_key_exists($field, $before) ? $show($before[$field]) : '—' }}</td>
                            <td style="padding:.25rem .5rem;word-break:break-word">{{ array_key_exists($field, $after) ? $show($after[$field]) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
