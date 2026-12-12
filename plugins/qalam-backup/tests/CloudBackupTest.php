<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use App\Core\Backup\BackupConfig;
use App\Core\Backup\Backups;
use QalamBackup\Config;
use QalamBackup\Filament\CloudPage;
use QalamBackup\OAuth;
use QalamBackup\Remote\Dropbox;
use QalamBackup\Remote\GoogleDrive;
use QalamBackup\Remote\OneDrive;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('uploads');
    File::deleteDirectory(storage_path('app/qalam-backups'));
    expect(app(PluginManager::class)->activate('qalam-backup'))->toBe([]);
});

afterEach(fn () => File::deleteDirectory(storage_path('app/qalam-backups')));

function qbCloud(string $provider, array $extra = []): void
{
    Config::save(array_merge(['remote' => $provider, 'username' => 'client-123', 'password' => 'client-secret', 'folder' => 'Qalam backups'], array_intersect_key($extra, Config::defaults())));
    Config::save(['oauth_token' => 'refresh-abc', 'oauth_provider' => $provider, 'oauth_client' => 'client-123', 'oauth_connected_at' => now()->toIso8601String()]);
    BackupConfig::save(['remote' => $provider] + array_intersect_key($extra, BackupConfig::defaults()));
}

function qbFile(int $bytes): string
{
    $file = storage_path('app/qb-cloud-'.uniqid().'.zip');
    file_put_contents($file, str_repeat('Q', $bytes));

    return $file;
}

function qbNoSecretsSent(): void
{
    Http::assertNotSent(function (Request $request) {
        $url = $request->url();
        $token = str_contains($url, '/token');

        return str_contains($url, 'refresh-abc') || str_contains($url, 'client-secret') || str_contains($url, 'access-1')
            || (! $token && (str_contains($request->body(), 'refresh-abc') || str_contains($request->body(), 'client-secret')));
    });
}

function qbNotification(): array
{
    app(NotificationMailbox::class)->flush();
    $component = new Notifications;
    $component->mount();
    $component->pullNotifications();
    $last = $component->notifications->last();

    return $last ? ['title' => $last->getTitle(), 'body' => $last->getBody()] : [];
}

it('sends the administrator to the provider with a signed state and PKCE', function (string $provider, string $endpoint, array $expected) {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    $page = Livewire::test(CloudPage::class)
        ->set('data.remote', $provider)
        ->set('data.username', 'client-123')
        ->set('data.password', 'client-secret')
        ->set('data.tenant', 'contoso.onmicrosoft.com')
        ->call('connectRemote')
        ->assertRedirectContains($endpoint.'?');

    $url = $page->effects['redirect'];
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $flow = session(OAuth::SESSION);

    expect(strtok($url, '?'))->toBe($endpoint)
        ->and($url)->not->toContain('client-secret')
        ->and($query)->toMatchArray($expected + [
            'client_id' => 'client-123',
            'redirect_uri' => route('qalam-backup.oauth.callback'),
            'response_type' => 'code',
            'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '='),
        ])
        ->and($flow)->toMatchArray(['provider' => $provider, 'user' => (string) $admin->id])
        ->and(OAuth::verify($query['state'], $flow, $admin->id))->not->toBeNull()
        ->and(OAuth::verify($query['state'], $flow, $admin->id + 1))->toBeNull()
        ->and(OAuth::verify($query['state'].'x', $flow, $admin->id))->toBeNull()
        ->and(Config::get())->toMatchArray(['remote' => $provider, 'username' => 'client-123', 'password' => 'client-secret']);
})->with([
    'Google Drive' => ['gdrive', 'https://accounts.google.com/o/oauth2/v2/auth', ['scope' => 'https://www.googleapis.com/auth/drive.file', 'access_type' => 'offline', 'prompt' => 'consent']],
    'Dropbox' => ['dropbox', 'https://www.dropbox.com/oauth2/authorize', ['token_access_type' => 'offline']],
    'OneDrive' => ['onedrive', 'https://login.microsoftonline.com/contoso.onmicrosoft.com/oauth2/v2.0/authorize', ['scope' => 'offline_access Files.ReadWrite', 'response_mode' => 'query']],
]);

it('refuses to connect without a client ID and secret', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Config::save(['remote' => 'dropbox', 'username' => 'client-123']);

    expect(fn () => OAuth::start(Config::get(), 1))->toThrow(RuntimeException::class, __('qalam-backup::messages.oauth_missing_app'))
        ->and(session(OAuth::SESSION))->toBeNull();
});

it('rejects a callback with a bad, replayed or foreign state and saves nothing', function () {
    Http::fake();
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);
    Config::save(['remote' => 'gdrive', 'username' => 'client-123', 'password' => 'client-secret']);
    $url = OAuth::start(Config::get(), $admin->id);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $flow = session(OAuth::SESSION);
    $callback = route('qalam-backup.oauth.callback');

    $this->withSession([OAuth::SESSION => $flow])->get($callback.'?'.http_build_query(['state' => 'forged.'.str_repeat('0', 64), 'code' => 'abc']))
        ->assertRedirect(CloudPage::getUrl(panel: 'admin'));
    expect(qbNotification()['body'] ?? '')->toBe(__('qalam-backup::messages.oauth_state_invalid'));

    $this->actingAs(User::factory()->role('admin')->create())
        ->withSession([OAuth::SESSION => $flow])->get($callback.'?'.http_build_query(['state' => $query['state'], 'code' => 'abc']))
        ->assertRedirect(CloudPage::getUrl(panel: 'admin'));

    $this->actingAs($admin)->withSession([OAuth::SESSION => array_replace($flow, ['at' => time() - OAuth::LIFETIME - 5])])
        ->get($callback.'?'.http_build_query(['state' => $query['state'], 'code' => 'abc']));

    $this->flushSession();
    $this->get($callback.'?'.http_build_query(['state' => $query['state'], 'code' => 'abc']));

    $this->actingAs(User::factory()->role('editor')->create())->withSession([OAuth::SESSION => $flow])
        ->get($callback.'?'.http_build_query(['state' => $query['state'], 'code' => 'abc']))->assertForbidden();

    Http::assertNothingSent();
    expect(Config::connected())->toBeFalse()
        ->and(app(Settings::class)->get(Config::KEY)['oauth_token'] ?? '')->toBe('');
});

it('sends a signed-out visitor of the callback to the admin sign-in', function () {
    $this->get(route('qalam-backup.oauth.callback').'?state=x&code=y')->assertRedirectContains('/admin/login');
});

it('swaps the code for a refresh token and stores it encrypted', function () {
    Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-1', 'expires_in' => 3599, 'refresh_token' => 'refresh-new', 'token_type' => 'Bearer'])]);
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);
    Config::save(['remote' => 'gdrive', 'username' => 'client-123', 'password' => 'client-secret']);
    $url = OAuth::start(Config::get(), $admin->id);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $flow = session(OAuth::SESSION);

    $this->withSession([OAuth::SESSION => $flow])
        ->get(route('qalam-backup.oauth.callback').'?'.http_build_query(['state' => $query['state'], 'code' => 'auth-code']))
        ->assertRedirect(CloudPage::getUrl(panel: 'admin'));

    $raw = app(Settings::class)->get(Config::KEY);
    expect($raw['oauth_token'])->toStartWith('enc:')->not->toContain('refresh-new')
        ->and(Config::get())->toMatchArray(['oauth_token' => 'refresh-new', 'oauth_provider' => 'gdrive', 'oauth_client' => 'client-123'])
        ->and(Config::connected())->toBeTrue()
        ->and(qbNotification()['title'] ?? '')->toBe(__('qalam-backup::messages.oauth_connected', ['provider' => 'Google Drive']));

    Http::assertSent(fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/token' && $request->data() === [
        'grant_type' => 'authorization_code',
        'code' => 'auth-code',
        'redirect_uri' => route('qalam-backup.oauth.callback'),
        'code_verifier' => $flow['verifier'],
        'client_id' => 'client-123',
        'client_secret' => 'client-secret',
    ]);

    Livewire::test(CloudPage::class)->assertSet('data.oauth_token', null)->assertDontSee('refresh-new')->assertDontSee('client-secret')
        ->assertSet('data.redirect_uri', route('qalam-backup.oauth.callback'))
        ->assertSee(__('qalam-backup::messages.oauth_status_connected', ['provider' => 'Google Drive']))
        ->assertSee(__('qalam-backup::messages.oauth_disconnect'));
});

it('drops the token when the client ID or provider changes and on disconnect', function () {
    qbCloud('dropbox');
    expect(Config::connected())->toBeTrue();

    Config::save(['remote' => 'ftp']);
    expect(Config::get()['oauth_token'])->toBe('')->and(Config::hasPassword())->toBeFalse();

    qbCloud('dropbox');
    Config::save(['username' => 'another-client']);
    expect(Config::connected())->toBeFalse()->and(Config::get()['oauth_token'])->toBe('');

    qbCloud('onedrive');
    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(CloudPage::class)->call('disconnectRemote');
    expect(Config::connected())->toBeFalse()->and(Config::get()['oauth_token'])->toBe('');
});

it('uploads to Google Drive in resumable chunks into the backup folder', function () {
    qbCloud('gdrive');
    $session = 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id=session-1';
    Http::fake(function (Request $request) use ($session) {
        return match (true) {
            $request->url() === 'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-1', 'expires_in' => 3600]),
            $request->method() === 'GET' && str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/files?') => Http::response(['files' => []]),
            $request->method() === 'POST' && str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/files') => Http::response(['id' => 'folder-1']),
            $request->method() === 'POST' && str_starts_with($request->url(), 'https://www.googleapis.com/upload/') => Http::response('', 200, ['Location' => $session]),
            $request->method() === 'PUT' && $request->header('Content-Range')[0] === 'bytes 0-262143/300000' => Http::response('', 308, ['Range' => 'bytes=0-262143']),
            $request->method() === 'PUT' => Http::response(['id' => 'file-1'], 200),
        };
    });
    $file = qbFile(300000);

    $remote = Backups::remote();
    expect($remote)->toBeInstanceOf(GoogleDrive::class);
    $remote->chunkSize = 262144;
    $remote->put($file, 'qalam-backup-20261206-023000.zip');
    @unlink($file);

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), '/drive/v3/files') && ! str_contains($request->url(), '/upload/')
        && $request->data() === ['name' => 'Qalam backups', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root']]);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'uploadType=resumable') && $request->method() === 'POST'
        && $request->data() === ['name' => 'qalam-backup-20261206-023000.zip', 'parents' => ['folder-1']]
        && $request->header('X-Upload-Content-Length')[0] === '300000' && $request->header('Authorization')[0] === 'Bearer access-1');
    Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && $request->url() === $session && $request->header('Content-Range')[0] === 'bytes 0-262143/300000' && strlen($request->body()) === 262144);
    Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && $request->url() === $session && $request->header('Content-Range')[0] === 'bytes 262144-299999/300000' && strlen($request->body()) === 37856);
    Http::assertSentCount(6);
    qbNoSecretsSent();
});

it('uploads to Dropbox through an upload session', function () {
    qbCloud('dropbox', ['folder' => '/Sites//مدونة/']);
    Http::fake([
        'https://api.dropboxapi.com/oauth2/token' => Http::response(['access_token' => 'access-1', 'expires_in' => 14400]),
        'https://content.dropboxapi.com/2/files/upload_session/start' => Http::response(['session_id' => 'sess-1']),
        'https://content.dropboxapi.com/2/files/upload_session/append_v2' => Http::response('null'),
        'https://content.dropboxapi.com/2/files/upload_session/finish' => Http::response(['name' => 'qalam-backup-20261206-023000.zip']),
    ]);
    $file = qbFile(250);

    $remote = Backups::remote();
    expect($remote)->toBeInstanceOf(Dropbox::class);
    $remote->chunkSize = 100;
    $remote->put($file, 'qalam-backup-20261206-023000.zip');
    @unlink($file);

    $arg = fn (Request $request) => json_decode($request->header('Dropbox-API-Arg')[0] ?? '', true);
    $path = '/Sites/مدونة/qalam-backup-20261206-023000.zip';

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/start') && $request->body() === '' && $arg($request) === ['close' => false]);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/append_v2') && strlen($request->body()) === 100 && $arg($request)['cursor'] === ['session_id' => 'sess-1', 'offset' => 0]);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/append_v2') && strlen($request->body()) === 100 && $arg($request)['cursor'] === ['session_id' => 'sess-1', 'offset' => 100]);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/finish') && strlen($request->body()) === 50
        && $arg($request) === ['cursor' => ['session_id' => 'sess-1', 'offset' => 200], 'commit' => ['path' => $path, 'mode' => 'overwrite', 'autorename' => false, 'mute' => true]]
        && mb_check_encoding($request->header('Dropbox-API-Arg')[0], 'ASCII'));
    Http::assertSentCount(5);
    qbNoSecretsSent();
});

it('uploads to OneDrive through a Graph upload session without sending the token to the upload URL', function () {
    qbCloud('onedrive');
    $upload = 'https://my.microsoftpersonalcontent.com/up/session-1?tempauth=xyz';
    Http::fake(function (Request $request) use ($upload) {
        return match (true) {
            str_starts_with($request->url(), 'https://login.microsoftonline.com/common/oauth2/v2.0/token') => Http::response(['access_token' => 'access-1', 'expires_in' => 3600]),
            str_ends_with($request->url(), ':/createUploadSession') => Http::response(['uploadUrl' => $upload]),
            $request->header('Content-Range')[0] === 'bytes 0-327679/400000' => Http::response(['nextExpectedRanges' => ['327680-']], 202),
            default => Http::response(['id' => 'item-1', 'name' => 'qalam-backup-20261206-023000.zip'], 201),
        };
    });
    $file = qbFile(400000);

    $remote = Backups::remote();
    expect($remote)->toBeInstanceOf(OneDrive::class);
    $remote->chunkSize = 327680;
    $remote->put($file, 'qalam-backup-20261206-023000.zip');
    @unlink($file);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.microsoft.com/v1.0/me/drive/root:/Qalam%20backups/qalam-backup-20261206-023000.zip:/createUploadSession'
        && $request->header('Authorization')[0] === 'Bearer access-1' && $request->data()['item']['@microsoft.graph.conflictBehavior'] === 'replace');
    Http::assertSent(fn (Request $request) => $request->url() === $upload && $request->header('Content-Range')[0] === 'bytes 0-327679/400000' && strlen($request->body()) === 327680);
    Http::assertSent(fn (Request $request) => $request->url() === $upload && $request->header('Content-Range')[0] === 'bytes 327680-399999/400000' && strlen($request->body()) === 72320);
    Http::assertNotSent(fn (Request $request) => $request->url() === $upload && $request->hasHeader('Authorization'));
    Http::assertSentCount(4);
});

it('refreshes the access token when the provider answers 401 and keeps a rotated refresh token encrypted', function () {
    qbCloud('onedrive');
    $tokens = 0;
    $lists = 0;
    Http::fake(function (Request $request) use (&$tokens, &$lists) {
        if (str_contains($request->url(), '/oauth2/v2.0/token')) {
            $tokens++;

            return Http::response(['access_token' => 'access-'.$tokens, 'expires_in' => 3600, 'refresh_token' => 'refresh-rotated-'.$tokens]);
        }

        $lists++;

        return $lists === 1
            ? Http::response(['error' => ['code' => 'InvalidAuthenticationToken', 'message' => 'Access token has expired.']], 401)
            : Http::response(['value' => [['name' => 'qalam-backup-20261201-023000.zip', 'file' => []], ['name' => 'notes.txt', 'file' => []], ['name' => 'qalam-backup-20261202-023000.zip', 'folder' => []]]]);
    });

    expect(Backups::remote()->list())->toBe(['qalam-backup-20261201-023000.zip'])
        ->and($tokens)->toBe(2);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/token') && $request['grant_type'] === 'refresh_token' && $request['refresh_token'] === 'refresh-abc' && $request['scope'] === 'offline_access Files.ReadWrite');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/token') && $request['refresh_token'] === 'refresh-rotated-1');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), ':/children') && $request->header('Authorization')[0] === 'Bearer access-2');
    expect(Config::get()['oauth_token'])->toBe('refresh-rotated-2')
        ->and(app(Settings::class)->get(Config::KEY)['oauth_token'])->toStartWith('enc:')->not->toContain('refresh-rotated')
        ->and(Config::connected())->toBeTrue();
});

it('keeps only the newest backups on Google Drive after a scheduled backup', function () {
    qbCloud('gdrive', ['keep_remote' => 2, 'include_uploads' => false]);
    $files = [
        ['id' => 'id-1', 'name' => 'qalam-backup-20261201-023000.zip'],
        ['id' => 'id-2', 'name' => 'qalam-backup-20261202-023000.zip'],
        ['id' => 'id-3', 'name' => 'qalam-backup-20261203-023000.zip'],
    ];
    Http::fake(function (Request $request) use (&$files) {
        $url = $request->url();

        return match (true) {
            str_starts_with($url, 'https://oauth2.googleapis.com/token') => Http::response(['access_token' => 'access-1', 'expires_in' => 3600]),
            $request->method() === 'GET' && str_contains(urldecode($url), "mimeType = 'application/vnd.google-apps.folder'") => Http::response(['files' => [['id' => 'folder-1']]]),
            $request->method() === 'GET' => Http::response(['files' => $files]),
            $request->method() === 'POST' => Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id=s']),
            $request->method() === 'PUT' => (function () use (&$files) {
                $files[] = ['id' => 'id-new', 'name' => 'qalam-backup-20261206-120000.zip'];

                return Http::response(['id' => 'id-new']);
            })(),
            $request->method() === 'DELETE' => Http::response('', 204),
        };
    });

    Backups::create();

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === 'https://www.googleapis.com/drive/v3/files/id-1');
    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === 'https://www.googleapis.com/drive/v3/files/id-2');
    Http::assertNotSent(fn (Request $request) => $request->method() === 'DELETE' && (str_ends_with($request->url(), 'id-3') || str_ends_with($request->url(), 'id-new')));
    Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && $request->data() === ['name' => 'Qalam backups', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root']]);
    expect(BackupConfig::get())->last_status->toBe('ok')->last_message->toContain(__('backups.sent_remote'));
    qbNoSecretsSent();
});

it('prunes and downloads backups on Dropbox and OneDrive', function () {
    qbCloud('dropbox');
    Http::fake([
        'https://api.dropboxapi.com/oauth2/token' => Http::response(['access_token' => 'access-1', 'expires_in' => 14400]),
        'https://api.dropboxapi.com/2/files/list_folder' => Http::response(['entries' => [['.tag' => 'file', 'name' => 'qalam-backup-20261202-023000.zip'], ['.tag' => 'folder', 'name' => 'qalam-backup-x.zip']], 'cursor' => 'c1', 'has_more' => true]),
        'https://api.dropboxapi.com/2/files/list_folder/continue' => Http::response(['entries' => [['.tag' => 'file', 'name' => 'qalam-backup-20261201-023000.zip']], 'cursor' => 'c2', 'has_more' => false]),
        'https://api.dropboxapi.com/2/files/delete_v2' => Http::response(['metadata' => []]),
        'https://content.dropboxapi.com/2/files/download' => Http::response('PK-dropbox'),
    ]);
    $remote = Backups::remote();
    $target = storage_path('app/qb-dl-'.uniqid().'.zip');

    expect($remote->list())->toBe(['qalam-backup-20261201-023000.zip', 'qalam-backup-20261202-023000.zip']);
    $remote->delete('../qalam-backup-20261201-023000.zip');
    $remote->get('qalam-backup-20261202-023000.zip', $target);
    expect(file_get_contents($target))->toBe('PK-dropbox');
    @unlink($target);

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/delete_v2') && $request->data() === ['path' => '/Qalam backups/qalam-backup-20261201-023000.zip']);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/download') && json_decode($request->header('Dropbox-API-Arg')[0], true) === ['path' => '/Qalam backups/qalam-backup-20261202-023000.zip']);

    qbCloud('onedrive');
    $download = 'https://public.dm.files.1drv.com/y4m-download?tempauth=abc';
    Http::fake([
        'https://login.microsoftonline.com/*' => Http::response(['access_token' => 'access-1', 'expires_in' => 3600]),
        'https://graph.microsoft.com/v1.0/me/drive/root:/Qalam%20backups/qalam-backup-20261202-023000.zip?*' => Http::response(['id' => 'i', '@microsoft.graph.downloadUrl' => $download]),
        'https://graph.microsoft.com/v1.0/me/drive/root:/Qalam%20backups/*' => Http::response('', 204),
        $download => Http::response('PK-onedrive'),
    ]);
    $remote = Backups::remote();
    $remote->delete('qalam-backup-20261201-023000.zip');
    $remote->get('qalam-backup-20261202-023000.zip', $target);
    expect(file_get_contents($target))->toBe('PK-onedrive');
    @unlink($target);

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === 'https://graph.microsoft.com/v1.0/me/drive/root:/Qalam%20backups/qalam-backup-20261201-023000.zip');
    Http::assertNotSent(fn (Request $request) => $request->url() === $download && $request->hasHeader('Authorization'));
});

it('returns an empty list when the cloud folder does not exist yet', function () {
    qbCloud('dropbox');
    Http::fake([
        'https://api.dropboxapi.com/oauth2/token' => Http::response(['access_token' => 'access-1']),
        'https://api.dropboxapi.com/2/files/list_folder' => Http::response(['error_summary' => 'path/not_found/..', 'error' => ['.tag' => 'path']], 409),
    ]);

    expect(Backups::remote()->list())->toBe([]);
});

it('shows a clear message when the connection test fails', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    qbCloud('gdrive');
    Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)]);

    Livewire::test(CloudPage::class)->call('testRemote');

    $notification = qbNotification();
    expect($notification['title'])->toBe(__('qalam-backup::messages.remote_failed'))
        ->and($notification['body'])->toBe(__('qalam-backup::messages.oauth_expired', ['provider' => 'Google Drive']).' (Token has been expired or revoked.)')
        ->and($notification['body'])->not->toContain('refresh-abc')->not->toContain('client-secret');

    Config::save(['remote' => 'dropbox', 'username' => 'other-client', 'password' => 'other-secret']);
    Livewire::test(CloudPage::class)->call('testRemote');
    expect(qbNotification()['body'])->toBe(__('qalam-backup::messages.oauth_not_connected', ['provider' => 'Dropbox']));
});

it('reports a provider error during upload without leaking the upload URL', function () {
    qbCloud('onedrive');
    Http::fake([
        'https://login.microsoftonline.com/*' => Http::response(['access_token' => 'access-1', 'expires_in' => 3600]),
        'https://graph.microsoft.com/*' => Http::response(['error' => ['code' => 'quotaLimitReached', 'message' => 'Insufficient Space Available']], 507),
    ]);
    $file = qbFile(10);

    expect(fn () => Backups::remote()->put($file, 'qalam-backup-20261206-023000.zip'))
        ->toThrow(RuntimeException::class, __('qalam-backup::messages.remote_upload_failed').' OneDrive: Insufficient Space Available (HTTP 507)');
    @unlink($file);
});
