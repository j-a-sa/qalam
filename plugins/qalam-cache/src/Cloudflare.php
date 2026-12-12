<?php

namespace QalamCache;

use Illuminate\Support\Facades\Http;
use Throwable;

final class Cloudflare
{
    public function __construct(private string $zone, private string $token) {}

    public static function fromConfig(): ?self
    {
        $c = Config::get();

        return $c['cloudflare'] && preg_match('/^[a-f0-9]{32}$/', (string) $c['cf_zone']) && trim((string) $c['cf_token']) !== ''
            ? new self((string) $c['cf_zone'], trim((string) $c['cf_token']))
            : null;
    }

    public function verify(): array
    {
        try {
            $response = Http::withToken($this->token)->acceptJson()->timeout(10)->get('https://api.cloudflare.com/client/v4/zones/'.$this->zone);

            return $response->json('success')
                ? ['ok' => true, 'message' => (string) $response->json('result.name')]
                : ['ok' => false, 'message' => (string) ($response->json('errors.0.message') ?? $response->status())];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function purgeEverything(): bool
    {
        return $this->purge(['purge_everything' => true]);
    }

    public function purgeFiles(array $urls): bool
    {
        $ok = true;

        foreach (array_chunk(array_values(array_unique($urls)), 30) as $chunk) {
            $ok = $this->purge(['files' => $chunk]) && $ok;
        }

        return $ok;
    }

    private function purge(array $payload): bool
    {
        try {
            return (bool) Http::withToken($this->token)->acceptJson()->timeout(10)
                ->post('https://api.cloudflare.com/client/v4/zones/'.$this->zone.'/purge_cache', $payload)
                ->json('success');
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
