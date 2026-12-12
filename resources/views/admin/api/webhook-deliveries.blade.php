@if ($deliveries->isEmpty())
    <p style="font-size:.875rem">{{ __('api.admin.webhooks.no_deliveries') }}</p>
@else
    <div style="overflow-x:auto">
        <table style="width:100%;font-size:.8125rem;border-collapse:collapse">
            <thead>
                <tr style="text-align:start">
                    <th style="padding:.5rem;text-align:start">{{ __('api.admin.webhooks.event') }}</th>
                    <th style="padding:.5rem;text-align:start">{{ __('api.admin.webhooks.status') }}</th>
                    <th style="padding:.5rem;text-align:start">{{ __('api.admin.webhooks.response') }}</th>
                    <th style="padding:.5rem;text-align:start">{{ __('api.admin.webhooks.attempts') }}</th>
                    <th style="padding:.5rem;text-align:start">{{ __('api.admin.webhooks.time') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($deliveries as $delivery)
                    <tr style="border-top:1px solid rgba(127,127,127,.2)">
                        <td style="padding:.5rem" dir="ltr">{{ $delivery->event }}</td>
                        <td style="padding:.5rem">{{ __('api.admin.webhooks.statuses.'.$delivery->status) }}</td>
                        <td style="padding:.5rem" dir="ltr" title="{{ $delivery->response_body }}">{{ $delivery->response_code ?? '-' }} @if ($delivery->duration_ms !== null)<span style="opacity:.6">({{ $delivery->duration_ms }} ms)</span>@endif</td>
                        <td style="padding:.5rem">{{ $delivery->attempts }}</td>
                        <td style="padding:.5rem">{{ qalam_admin_date($delivery->created_at) }}</td>
                        <td style="padding:.5rem">
                            <x-filament::link tag="button" wire:click="redeliver({{ $delivery->id }})" size="sm">{{ __('api.admin.webhooks.redeliver') }}</x-filament::link>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
