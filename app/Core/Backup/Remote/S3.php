<?php

declare(strict_types=1);

namespace App\Core\Backup\Remote;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * S3-compatible object storage (Amazon S3, Cloudflare R2, Wasabi, DigitalOcean Spaces, MinIO...)
 * with AWS Signature Version 4, written out here because plugins cannot ship Composer packages.
 * Amazon endpoints use virtual-hosted URLs (bucket.s3.region.amazonaws.com); others use
 * path-style URLs (endpoint/bucket/key), which every S3-compatible service accepts.
 */
class S3 implements Remote
{
    private string $endpoint;

    private string $bucket;

    private string $region;

    private string $prefix;

    public function __construct(private array $config)
    {
        $this->endpoint = strtolower(preg_replace('~^https?://~i', '', rtrim(trim((string) $config['host']), '/')) ?? '');
        $this->bucket = trim((string) ($config['bucket'] ?? ''));
        $this->region = trim((string) ($config['region'] ?? '')) ?: 'us-east-1';
        $this->prefix = trim((string) $config['path'], '/');

        if ($this->endpoint === '' || $this->bucket === '' || (string) $config['username'] === '' || (string) $config['password'] === '') {
            throw new RuntimeException(__('backups.remote_login_failed'));
        }
    }

    public function put(string $localFile, string $name): void
    {
        $stream = fopen($localFile, 'rb');

        if ($stream === false) {
            throw new RuntimeException(__('backups.remote_upload_failed'));
        }

        $response = $this->send('PUT', $this->key($name), [], Utils::streamFor($stream), (string) hash_file('sha256', $localFile), ['content-type' => 'application/zip']);

        if (! $response->successful()) {
            throw new RuntimeException(__('backups.remote_upload_failed').' (HTTP '.$response->status().')');
        }
    }

    public function list(): array
    {
        $names = [];
        $token = null;

        do {
            $query = ['list-type' => '2', 'prefix' => ($this->prefix === '' ? '' : $this->prefix.'/').'qalam-backup-'];

            if ($token !== null) {
                $query['continuation-token'] = $token;
            }

            $response = $this->send('GET', '', $query);

            if (! $response->successful()) {
                throw new RuntimeException(__('backups.remote_login_failed').' (HTTP '.$response->status().')');
            }

            $xml = @simplexml_load_string($response->body());

            if ($xml === false) {
                throw new RuntimeException(__('backups.remote_login_failed'));
            }

            foreach ($xml->Contents ?? [] as $object) {
                $names[] = basename((string) $object->Key);
            }

            $token = (string) ($xml->IsTruncated ?? '') === 'true' ? (string) $xml->NextContinuationToken : null;
        } while ($token !== null && $token !== '');

        return collect($names)->filter(fn ($f) => str_starts_with($f, 'qalam-backup-') && str_ends_with($f, '.zip'))->unique()->sort()->values()->all();
    }

    public function delete(string $name): void
    {
        $this->send('DELETE', $this->key($name));
    }

    public function get(string $name, string $localFile): void
    {
        $response = $this->send('GET', $this->key($name), [], null, null, [], $localFile);

        if (! $response->successful()) {
            @unlink($localFile);

            throw new RuntimeException(__('backups.remote_download_failed'));
        }
    }

    public function close(): void {}

    /** Signature Version 4 for one request; public so it can be checked against AWS's examples. */
    public static function sign(string $method, string $host, string $path, array $query, array $headers, string $payloadHash, string $accessKey, string $secret, string $region, string $amzDate): string
    {
        $date = substr($amzDate, 0, 8);
        ksort($query, SORT_STRING);
        $canonicalQuery = implode('&', array_map(fn ($k, $v) => rawurlencode((string) $k).'='.rawurlencode((string) $v), array_keys($query), $query));
        $headers = array_change_key_case($headers + ['host' => $host], CASE_LOWER);
        ksort($headers, SORT_STRING);
        $canonicalHeaders = implode('', array_map(fn ($k, $v) => $k.':'.preg_replace('/\s+/', ' ', trim((string) $v))."\n", array_keys($headers), $headers));
        $signedHeaders = implode(';', array_keys($headers));
        $canonical = implode("\n", [$method, $path, $canonicalQuery, $canonicalHeaders, $signedHeaders, $payloadHash]);
        $scope = $date.'/'.$region.'/s3/aws4_request';
        $toSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonical)]);
        $key = hash_hmac('sha256', 'aws4_request', hash_hmac('sha256', 's3', hash_hmac('sha256', $region, hash_hmac('sha256', $date, 'AWS4'.$secret, true), true), true), true);

        return 'AWS4-HMAC-SHA256 Credential='.$accessKey.'/'.$scope.', SignedHeaders='.$signedHeaders.', Signature='.hash_hmac('sha256', $toSign, $key);
    }

    private function send(string $method, string $key, array $query = [], $body = null, ?string $payloadHash = null, array $headers = [], ?string $sink = null): Response
    {
        $virtual = str_ends_with($this->endpoint, 'amazonaws.com');
        $host = $virtual ? $this->bucket.'.'.$this->endpoint : $this->endpoint;
        $path = '/'.implode('/', array_map('rawurlencode', array_filter([$virtual ? null : $this->bucket, ...($key === '' ? [] : explode('/', $key))], fn ($s) => $s !== null && $s !== '')));
        $path = $key === '' && ! $virtual ? $path.'/' : $path;
        $amzDate = gmdate('Ymd\THis\Z');
        $payloadHash ??= hash('sha256', '');
        $headers += ['x-amz-content-sha256' => $payloadHash, 'x-amz-date' => $amzDate];
        $headers['authorization'] = self::sign($method, $host, $path, $query, $headers, $payloadHash, (string) $this->config['username'], (string) $this->config['password'], $this->region, $amzDate);
        unset($headers['host']);

        $url = 'https://'.$host.$path.($query === [] ? '' : '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        $request = Http::withHeaders($headers)->connectTimeout(15)->timeout($method === 'PUT' || $sink ? 3600 : 60)->withoutRedirecting();

        if ($sink !== null) {
            $request = $request->withOptions(['sink' => $sink]);
        }

        if ($body !== null) {
            $request = $request->withBody($body, (string) ($headers['content-type'] ?? 'application/octet-stream'));
        }

        try {
            return $request->send($method, $url);
        } catch (Throwable $e) {
            throw new RuntimeException(__('backups.remote_login_failed').' ('.$e->getMessage().')', 0, $e);
        }
    }

    private function key(string $name): string
    {
        return ($this->prefix === '' ? '' : $this->prefix.'/').basename($name);
    }
}
