<?php

declare(strict_types=1);

namespace App\Marketplace;

use App\Core\Settings\Settings;
use App\Releases\ReleaseVerifier;
use Illuminate\Validation\ValidationException;

/**
 * Where plugins and themes come from: Qalam Market plus up to MAX extra sources that speak the same
 * protocol (GET {url}/market/items, {url}/market/items/{slug}, POST {url}/market/updates) and sign their
 * releases with their own Ed25519 key. Each install remembers its source, so updates come from it too.
 */
class MarketSources
{
    public const DEFAULT = 'qalam';

    public const SETTING = 'market.sources';

    public const ORIGINS = 'market.origins';

    public const MAX = 5;

    public function __construct(private readonly Settings $settings) {}

    /** @return array<string, array{key: string, name: string, url: string, public_key: ?string}> Qalam Market first */
    public function all(): array
    {
        $sources = [self::DEFAULT => ['key' => self::DEFAULT, 'name' => __('market.sources.default'), 'url' => (string) config('qalam.market_api'), 'public_key' => null]];

        foreach ($this->extra() as $source) {
            $sources[$source['key']] = $source;
        }

        return $sources;
    }

    /** @return list<array{key: string, name: string, url: string, public_key: string}> */
    public function extra(): array
    {
        $sources = [];

        foreach ((array) $this->settings->get(self::SETTING, []) as $row) {
            if (is_array($row) && ($source = self::normalize($row)) !== null) {
                $sources[$source['key']] = $source;
            }
        }

        return array_values(array_slice($sources, 0, self::MAX));
    }

    public function find(?string $key): ?array
    {
        return $this->all()[$key ?? self::DEFAULT] ?? null;
    }

    /**
     * @param  list<array{name?: string, url?: string, public_key?: string}>  $rows
     *
     * @throws ValidationException naming the first row that is not a valid source
     */
    public function save(array $rows): void
    {
        $sources = [];

        foreach (array_values($rows) as $i => $row) {
            $source = is_array($row) ? self::normalize($row) : null;

            if ($source === null) {
                throw ValidationException::withMessages(['sources' => __('market.sources.invalid', ['number' => $i + 1])]);
            }

            $sources[$source['key']] = $source;
        }

        if (count($sources) > self::MAX) {
            throw ValidationException::withMessages(['sources' => __('market.sources.too_many', ['max' => self::MAX])]);
        }

        $this->settings->set(self::SETTING, array_values($sources));
    }

    public function client(string $key): MarketClient
    {
        $client = app(MarketClient::class);

        return $key === self::DEFAULT ? $client : $client->at((string) ($this->find($key)['url'] ?? ''));
    }

    public function verifier(string $key): ReleaseVerifier
    {
        return $key === self::DEFAULT ? app(ReleaseVerifier::class) : new ReleaseVerifier((string) ($this->find($key)['public_key'] ?? ''));
    }

    /** The source an installed plugin or theme came from (Qalam Market unless recorded otherwise). */
    public function origin(string $type, string $slug): string
    {
        return (string) (((array) $this->settings->get(self::ORIGINS, []))[$type.':'.$slug] ?? self::DEFAULT);
    }

    public function remember(string $type, string $slug, string $key): void
    {
        $origins = (array) $this->settings->get(self::ORIGINS, []);

        if ($key === self::DEFAULT) {
            unset($origins[$type.':'.$slug]);
        } else {
            $origins[$type.':'.$slug] = $key;
        }

        $this->settings->set(self::ORIGINS, $origins);
    }

    /** A valid extra source with its stable key, or null: an https URL and a 32-byte base64 Ed25519 public key. */
    public static function normalize(array $row): ?array
    {
        $name = mb_substr(trim((string) ($row['name'] ?? '')), 0, 60);
        $url = rtrim(trim((string) ($row['url'] ?? '')), '/');
        $key = trim((string) ($row['public_key'] ?? ''));
        $parts = parse_url($url);
        $decoded = base64_decode($key, true);

        if ($name === '' || ! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || strlen($url) > 255) {
            return null;
        }

        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return null;
        }

        if (rtrim((string) config('qalam.market_api'), '/') === $url) {
            return null;
        }

        return ['key' => 'src-'.substr(hash('sha256', strtolower($url)), 0, 10), 'name' => $name, 'url' => $url, 'public_key' => $key];
    }
}
