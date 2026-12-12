<?php

use App\Core\Content\BulkContent;
use App\Core\Content\ScheduledPublisher;
use App\Core\Settings\Settings;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Models\Media;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Filament\Actions\Testing\TestAction;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamSocialShare\Auto\Channels;
use QalamSocialShare\Auto\Channels\Bluesky;
use QalamSocialShare\Auto\Channels\Webhook;
use QalamSocialShare\Auto\Composer;
use QalamSocialShare\Auto\Outbox;
use QalamSocialShare\Auto\Reshare;
use QalamSocialShare\Auto\SafeHost;
use QalamSocialShare\Auto\Sender;
use QalamSocialShare\Auto\Text;
use QalamSocialShare\Auto\XOAuth;
use QalamSocialShare\Filament\AutoPostPage;
use QalamSocialShare\Filament\PostPanel;
use QalamSocialShare\Models\Account;
use QalamSocialShare\Models\PostOption;
use QalamSocialShare\Models\Share;
use QalamSocialShare\Plugin;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

const QSAP_BOT = '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw0';

const QSAP_SIGNING = 'whsec-0123456789abcdef';

beforeEach(function () {
    Storage::fake('uploads');
    expect(app(PluginManager::class)->activate('qalam-social-share'))->toBe([]);
    Http::preventStrayRequests();
    SafeHost::resolveUsing(fn (string $host) => ['93.184.215.14']);
    Outbox::forgetRequest();
});

afterEach(function () {
    SafeHost::resolveUsing(null);
});

function qsapPlugin(): Plugin
{
    return Plugin::current();
}

function qsapAccount(string $network, array $attributes = []): Account
{
    $defaults = [
        'telegram' => ['name' => '@qalam_news', 'settings' => ['chat' => '@qalam_news'], 'secrets' => ['token' => QSAP_BOT]],
        'x' => ['name' => '@qalamcms', 'settings' => ['client_id' => 'client-id-12345', 'username' => 'qalamcms', 'user_id' => '99'], 'secrets' => ['client_secret' => 'client-secret-12345', 'access_token' => 'access-old', 'refresh_token' => 'refresh-old'], 'token_expires_at' => now()->addHour()],
        'bluesky' => ['name' => '@qalam.bsky.social', 'settings' => ['handle' => 'qalam.bsky.social'], 'secrets' => ['password' => 'abcd-efgh-ijkl-mnop']],
        'mastodon' => ['name' => 'mastodon.example', 'settings' => ['instance' => 'https://mastodon.example'], 'secrets' => ['token' => 'mastodon-token-0123456789']],
        'webhook' => ['name' => 'hooks.example', 'settings' => ['url' => 'https://hooks.example/catch/1'], 'secrets' => ['secret' => QSAP_SIGNING]],
    ];

    return Account::query()->create($attributes + $defaults[$network] + ['network' => $network, 'auto' => true, 'status' => Account::CONNECTED, 'connected_at' => now()]);
}

function qsapPublish(array $attributes = []): Post
{
    return Post::factory()->create($attributes + ['title' => 'خبر جديد من قلم', 'excerpt' => 'ملخص قصير للخبر.', 'status' => Post::PUBLISHED, 'published_at' => now()]);
}

function qsapSend(): int
{
    return (new Sender(qsapPlugin()))->run();
}

function qsapShares(Post $post): Collection
{
    return Share::query()->where('post_id', $post->id)->orderBy('id')->get();
}

function qsapCurlError(string $class, int $errno, string $error): \Illuminate\Http\Client\ConnectionException
{
    $cause = new $class('cURL error '.$errno.': '.$error.' for https://api.telegram.org/bot'.QSAP_BOT.'/sendMessage', new \GuzzleHttp\Psr7\Request('POST', 'https://api.telegram.org/'));

    return new \Illuminate\Http\Client\ConnectionException($cause->getMessage(), 0, $cause);
}

function qsapLostAnswer(): \Illuminate\Http\Client\ConnectionException
{
    return qsapCurlError(\GuzzleHttp\Exception\NetworkTimeoutException::class, 28, 'Operation timed out after 15001 milliseconds with 0 bytes received');
}

function qsapImportItem(array $item): array
{
    return $item + [
        'type' => 'post', 'old_id' => '5', 'title' => 'مقال مستورد', 'slug' => 'imported', 'html' => '<p>نص</p>', 'excerpt' => '', 'status' => 'published',
        'published_at' => null, 'old_url' => '', 'categories' => [], 'tags' => [], 'comments' => [], 'image' => null, 'author' => null,
    ];
}

function qsapTelegramOk(int $id = 77): array
{
    return ['ok' => true, 'result' => ['message_id' => $id, 'chat' => ['id' => -1001234567890, 'username' => 'qalam_news', 'type' => 'channel']]];
}

it('queues one share per connected network when a post is published, and never twice', function () {
    qsapAccount('telegram');
    qsapAccount('mastodon');
    qsapAccount('webhook', ['auto' => false]);

    $post = qsapPublish();

    expect(qsapShares($post)->pluck('network')->all())->toBe(['telegram', 'mastodon'])
        ->and(qsapShares($post)->pluck('status')->unique()->all())->toBe([Share::PENDING])
        ->and(Outbox::published($post, qsapPlugin()))->toBe(0)
        ->and(Outbox::published($post->fresh(), qsapPlugin()))->toBe(0);

    $post->update(['title' => 'عنوان معدّل']);
    $post->update(['status' => Post::DRAFT]);
    $post->update(['status' => Post::PUBLISHED]);

    expect(qsapShares($post))->toHaveCount(2);

    expect(fn () => DB::table('qalam_social_share_queue')->insert(['post_id' => $post->id, 'network' => 'telegram', 'round' => 0, 'status' => 'pending']))
        ->toThrow(QueryException::class);
});

it('queues scheduled posts only when they go live', function () {
    qsapAccount('telegram');
    $post = Post::factory()->create(['status' => Post::SCHEDULED, 'published_at' => now()->addHour()]);

    expect($post->fresh()->status)->toBe(Post::SCHEDULED)->and(Share::query()->count())->toBe(0);

    $this->travel(2)->hours();

    expect(app(ScheduledPublisher::class)->publishDue())->toBe(1)
        ->and(qsapShares($post)->pluck('network')->all())->toBe(['telegram'])
        ->and(app(ScheduledPublisher::class)->publishDue())->toBe(0)
        ->and(qsapShares($post))->toHaveCount(1);
});

it('does not queue drafts, private posts, pages, old dates, bulk content or anything on the demo', function () {
    qsapAccount('telegram');

    Post::factory()->create(['status' => Post::DRAFT]);
    Post::factory()->create(['status' => Post::PRIVATE]);
    Post::factory()->page()->published()->create();
    qsapPublish(['published_at' => now()->subDays(30)]);
    BulkContent::run(fn () => qsapPublish());

    expect(Share::query()->count())->toBe(0)->and(BulkContent::active())->toBeFalse();

    app(Settings::class)->set('plugin.qalam-social-share', ['auto_enabled' => false]);
    qsapPublish();
    expect(Share::query()->count())->toBe(0);

    app(Settings::class)->set('plugin.qalam-social-share', ['auto_enabled' => true, 'auto_types' => 'post, page']);
    config(['qalam.demo.enabled' => true]);
    $post = qsapPublish();
    expect(Share::query()->count())->toBe(0)->and(Outbox::again($post))->toBe(0);

    config(['qalam.demo.enabled' => false]);
    Post::factory()->page()->published()->create();
    expect(Share::query()->count())->toBe(1);
});

it('does not queue posts created by the importer', function () {
    expect(app(PluginManager::class)->activate('qalam-import'))->toBe([]);
    qsapAccount('telegram');

    $run = \QalamImport\Models\Run::query()->create(['source' => 'wxr']);
    $importer = new \QalamImport\Importer($run, ['locale' => 'ar', 'pages' => true, 'drafts' => false, 'images' => false, 'redirects' => false, 'comments' => false]);
    $run = $importer->run([qsapImportItem([])]);

    $imported = Post::query()->where('title', 'مقال مستورد')->first();

    expect($imported?->status)->toBe(Post::PUBLISHED, implode(' | ', (array) $run->log))->and(Share::query()->count())->toBe(0);
});

it('does not share an imported scheduled post when it goes live later, unless an editor picks networks', function () {
    expect(app(PluginManager::class)->activate('qalam-import'))->toBe([]);
    qsapAccount('telegram');

    $run = \QalamImport\Models\Run::query()->create(['source' => 'wxr']);
    $importer = new \QalamImport\Importer($run, ['locale' => 'ar', 'pages' => true, 'drafts' => true, 'images' => false, 'redirects' => false, 'comments' => false]);
    $importer->run([
        qsapImportItem(['old_id' => '6', 'title' => 'مستورد مجدول', 'slug' => 'imported-scheduled', 'status' => 'scheduled', 'published_at' => now()->addDay()->toIso8601String()]),
        qsapImportItem(['old_id' => '7', 'title' => 'مستورد مجدول ثان', 'slug' => 'imported-scheduled-2', 'status' => 'scheduled', 'published_at' => now()->addDay()->toIso8601String()]),
        qsapImportItem(['old_id' => '8', 'title' => 'مسودة مستوردة', 'slug' => 'imported-draft', 'status' => 'draft']),
    ]);

    $scheduled = Post::query()->where('title', 'مستورد مجدول')->firstOrFail();
    $picked = Post::query()->where('title', 'مستورد مجدول ثان')->firstOrFail();
    $draft = Post::query()->where('title', 'مسودة مستوردة')->firstOrFail();

    expect($scheduled->status)->toBe(Post::SCHEDULED)
        ->and(PostOption::query()->find($scheduled->id)?->networks)->toBe([])
        ->and(PostOption::query()->find($draft->id))->toBeNull()
        ->and(Outbox::chosen($scheduled))->toBe([]);

    Outbox::apply($picked, ['networks' => ['telegram']]);

    $this->travel(25)->hours();

    expect(app(ScheduledPublisher::class)->publishDue())->toBe(2)
        ->and($scheduled->fresh()->status)->toBe(Post::PUBLISHED)
        ->and(qsapShares($scheduled))->toHaveCount(0)
        ->and(qsapShares($picked)->pluck('network')->all())->toBe(['telegram']);

    $draft->update(['status' => Post::PUBLISHED]);

    expect(qsapShares($draft)->pluck('network')->all())->toBe(['telegram']);
});

it('skips waiting shares when auto-posting is turned off or the content type is removed, but still sends manual ones', function () {
    qsapAccount('telegram');
    app(Settings::class)->set('plugin.qalam-social-share', ['auto_types' => 'post, page']);
    $post = qsapPublish();
    $page = Post::factory()->page()->published()->create();
    $manual = qsapPublish();
    Share::query()->where('post_id', $manual->id)->update(['origin' => Share::MANUAL]);

    Http::fake(['api.telegram.org/*' => Http::response(qsapTelegramOk())]);
    $this->travel(1)->minutes();

    app(Settings::class)->set('plugin.qalam-social-share', ['auto_types' => 'post']);
    Share::query()->where('post_id', $post->id)->update(['due_at' => now()->addHour()]);

    expect(qsapSend())->toBe(1)
        ->and(qsapShares($page)->first()->status)->toBe(Share::SKIPPED)
        ->and(qsapShares($page)->first()->error)->toBe(__('qalam-social-share::auto.errors.type_off'))
        ->and(qsapShares($manual)->first()->status)->toBe(Share::SENT);

    app(Settings::class)->set('plugin.qalam-social-share', ['auto_enabled' => false]);
    $again = qsapPublish(['title' => 'مشاركة يدوية']);
    expect(qsapShares($again))->toHaveCount(0)->and(Outbox::again($again))->toBe(1);

    $this->travel(2)->hours();

    expect(qsapSend())->toBe(1)
        ->and(qsapShares($post)->first()->status)->toBe(Share::SKIPPED)
        ->and(qsapShares($post)->first()->error)->toBe(__('qalam-social-share::auto.errors.auto_off'))
        ->and(qsapShares($again)->first()->status)->toBe(Share::SENT);

    Http::assertSentCount(2);
});

it('leaves manual and reshare rows alone when the editor saves the post, and ignores a malformed time', function () {
    qsapAccount('telegram');
    $post = qsapPublish();
    $publish = qsapShares($post)->first();
    $due = now()->addMinutes(30)->startOfSecond();
    $manual = Share::query()->create(['post_id' => $post->id, 'network' => 'telegram', 'round' => 1, 'origin' => Share::MANUAL, 'status' => Share::PENDING, 'due_at' => $due, 'message' => 'يدوي']);
    $reshare = Share::query()->create(['post_id' => $post->id, 'network' => 'telegram', 'round' => 2, 'origin' => Share::RESHARE, 'status' => Share::PENDING, 'due_at' => $due, 'message' => null]);
    $at = now()->addHours(5)->startOfMinute();

    Outbox::apply($post, ['networks' => ['telegram'], 'message' => 'نص جديد', 'share_at' => $at->format('Y-m-d H:i:s')]);

    expect($publish->fresh()->message)->toBe('نص جديد')
        ->and($publish->fresh()->due_at->equalTo($at))->toBeTrue()
        ->and($manual->fresh()->message)->toBe('يدوي')
        ->and($manual->fresh()->due_at->equalTo($due))->toBeTrue()
        ->and($reshare->fresh()->message)->toBeNull()
        ->and($reshare->fresh()->due_at->equalTo($due))->toBeTrue();

    Outbox::apply($post, ['networks' => [], 'message' => '', 'share_at' => 'not a date ###']);
    Outbox::apply($post, ['networks' => [], 'share_at' => ['x']]);

    expect(PostOption::query()->find($post->id)->share_at)->toBeNull()
        ->and($publish->fresh()->status)->toBe(Share::SKIPPED)
        ->and($manual->fresh()->status)->toBe(Share::PENDING)
        ->and($reshare->fresh()->status)->toBe(Share::PENDING);
});

it('prunes finished shares after ninety days and keeps the ones still waiting', function () {
    qsapAccount('telegram');
    $post = qsapPublish();
    $make = fn (int $round, string $status, int $days) => tap(Share::query()->create(['post_id' => $post->id, 'network' => 'telegram', 'round' => $round, 'status' => $status, 'due_at' => now()]), fn (Share $share) => DB::table('qalam_social_share_queue')->where('id', $share->id)->update(['updated_at' => now()->subDays($days)]));

    $oldSent = $make(1, Share::SENT, 91);
    $oldSkipped = $make(2, Share::SKIPPED, 91);
    $oldFailed = $make(3, Share::FAILED, 91);
    $oldPending = $make(4, Share::PENDING, 91);
    $recentSent = $make(5, Share::SENT, 89);
    $recentFailed = $make(6, Share::FAILED, 89);

    expect((new Sender(qsapPlugin()))->prune())->toBe(3)
        ->and(Share::query()->whereKey([$oldSent->id, $oldSkipped->id, $oldFailed->id])->count())->toBe(0)
        ->and(Share::query()->whereKey([$oldPending->id, $recentSent->id, $recentFailed->id])->count())->toBe(3);

    app(Settings::class)->set('plugin.qalam-social-share', ['reshare_gap_days' => 200]);
    DB::table('qalam_social_share_queue')->where('id', $recentSent->id)->update(['updated_at' => now()->subDays(150)]);

    expect((new Sender(qsapPlugin()))->prune())->toBe(0);
});

it('does not queue the pages of a ready-made site', function () {
    qsapAccount('telegram');
    app(Settings::class)->set('plugin.qalam-social-share', ['auto_types' => 'post, page']);

    $result = app(\App\Kits\SiteKits::class)->apply('company');

    expect($result['pages'])->toBeGreaterThan(0)
        ->and(Post::query()->where('type', Post::TYPE_PAGE)->where('status', Post::PUBLISHED)->count())->toBeGreaterThan(0)
        ->and(Share::query()->count())->toBe(0);
});

it('sends to Telegram with the featured image and stores the link to the message', function () {
    qsapAccount('telegram');
    $disk = Storage::disk('uploads');
    $image = imagecreatetruecolor(40, 20);
    ob_start();
    imagejpeg($image);
    $disk->put('2026/12/cover.jpg', ob_get_clean());
    $media = Media::query()->create(['disk' => 'uploads', 'path' => '2026/12/cover.jpg', 'filename' => 'cover.jpg', 'original_name' => 'cover.jpg', 'mime' => 'image/jpeg', 'size' => $disk->size('2026/12/cover.jpg')]);

    $post = qsapPublish(['featured_media_id' => $media->id]);
    $post->tags()->attach(Tag::query()->create(['name' => 'الذكاء الاصطناعي']));

    Http::fake(['api.telegram.org/*' => Http::response(qsapTelegramOk())]);

    expect(qsapSend())->toBe(0);

    $this->travel(1)->minutes();

    expect(qsapSend())->toBe(1);

    $share = qsapShares($post)->first();

    expect($share->status)->toBe(Share::SENT)
        ->and($share->remote_url)->toBe('https://t.me/qalam_news/77')
        ->and($share->link())->toBe('https://t.me/qalam_news/77')
        ->and($share->sent_at)->not->toBeNull();

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($post) {
        return $request->url() === 'https://api.telegram.org/bot'.QSAP_BOT.'/sendPhoto'
            && $request['chat_id'] === '@qalam_news'
            && str_contains($request['photo'], 'cover')
            && str_contains($request['caption'], 'خبر جديد من قلم')
            && str_contains($request['caption'], 'ملخص قصير للخبر.')
            && str_contains($request['caption'], url('/blog/'.rawurlencode($post->slug)))
            && str_contains($request['caption'], '#الذكاء_الاصطناعي');
    });

    expect(qsapSend())->toBe(0);
    Http::assertSentCount(1);
});

it('falls back to a text message when Telegram cannot fetch the photo', function () {
    qsapAccount('telegram');
    $media = Media::query()->createQuietly(['disk' => 'uploads', 'path' => 'a.jpg', 'filename' => 'a.jpg', 'original_name' => 'a.jpg', 'mime' => 'image/jpeg', 'size' => 10]);
    $post = qsapPublish(['featured_media_id' => $media->id]);

    Http::fake([
        'api.telegram.org/*/sendPhoto' => Http::response(['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: failed to get HTTP URL content'], 400),
        'api.telegram.org/*/sendMessage' => Http::response(qsapTelegramOk(81)),
    ]);

    $this->travel(1)->minutes();

    expect(qsapSend())->toBe(1)->and(qsapShares($post)->first()->remote_url)->toBe('https://t.me/qalam_news/81');
});

it('posts to X with a valid token and stores the post address', function () {
    qsapAccount('x');
    $post = qsapPublish();

    Http::fake(['api.x.com/2/tweets' => Http::response(['data' => ['id' => '1790000000000000001', 'text' => 'x']], 201)]);

    $this->travel(1)->minutes();

    expect(qsapSend())->toBe(1)
        ->and(qsapShares($post)->first()->remote_url)->toBe('https://x.com/qalamcms/status/1790000000000000001');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.x.com/2/tweets'
        && $request->hasHeader('Authorization', 'Bearer access-old')
        && Text::weighted($request['text']) <= 280
        && str_contains($request['text'], url('/blog/'.rawurlencode($post->slug))));
});

it('refreshes an expired X token, keeps the rotated refresh token and then posts', function () {
    $account = qsapAccount('x', ['token_expires_at' => now()->subMinute()]);
    $post = qsapPublish();

    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response(['token_type' => 'bearer', 'expires_in' => 7200, 'access_token' => 'access-new', 'refresh_token' => 'refresh-new', 'scope' => XOAuth::SCOPES]),
        'api.x.com/2/tweets' => Http::response(['data' => ['id' => '42', 'text' => 'x']], 201),
    ]);

    $this->travel(1)->minutes();

    expect(qsapSend())->toBe(1);

    $account->refresh();

    expect($account->secret('access_token'))->toBe('access-new')
        ->and($account->secret('refresh_token'))->toBe('refresh-new')
        ->and($account->token_expires_at->isFuture())->toBeTrue()
        ->and($account->status)->toBe(Account::CONNECTED)
        ->and(qsapShares($post)->first()->status)->toBe(Share::SENT);

    Http::assertSent(fn (Request $request) => $request->url() === XOAuth::TOKEN
        && $request['grant_type'] === 'refresh_token'
        && $request['refresh_token'] === 'refresh-old'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('client-id-12345:client-secret-12345')));
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.x.com/2/tweets' && $request->hasHeader('Authorization', 'Bearer access-new'));

    $raw = (string) DB::table('qalam_social_share_accounts')->where('network', 'x')->value('secrets');
    expect($raw)->not->toContain('access-new')->not->toContain('refresh-new')->not->toContain('client-secret-12345');
});

it('marks the X account as needing reconnection when the refresh token was revoked', function () {
    $account = qsapAccount('x', ['token_expires_at' => now()->subMinute()]);
    $post = qsapPublish();

    Http::fake(['api.x.com/2/oauth2/token' => Http::response(['error' => 'invalid_request', 'error_description' => 'Value passed for the token was invalid.'], 400)]);

    $this->travel(1)->minutes();

    expect(qsapSend())->toBe(0);

    $share = qsapShares($post)->first();

    expect($account->fresh()->status)->toBe(Account::RECONNECT)
        ->and($account->fresh()->usable())->toBeFalse()
        ->and($share->status)->toBe(Share::FAILED)
        ->and($share->error)->toContain('X')
        ->and(Outbox::defaults())->toBe([]);

    Http::assertSentCount(1);

    $this->actingAs(User::factory()->role('admin')->create());
    $this->get(AutoPostPage::getUrl())->assertOk()->assertSee(__('qalam-social-share::auto.status.reconnect'))->assertSee($account->fresh()->error);

    $later = qsapPublish();
    $this->travel(1)->minutes();
    qsapSend();

    expect(qsapShares($later))->toHaveCount(0);
    Http::assertSentCount(1);
});

it('marks a Telegram account for reconnection when the bot token is rejected', function () {
    $account = qsapAccount('telegram');
    $post = qsapPublish();

    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 401, 'description' => 'Unauthorized'], 401)]);

    $this->travel(1)->minutes();
    qsapSend();

    expect($account->fresh()->status)->toBe(Account::RECONNECT)
        ->and(qsapShares($post)->first()->status)->toBe(Share::FAILED)
        ->and(qsapShares($post)->first()->error)->not->toContain(QSAP_BOT)
        ->and($account->fresh()->error)->not->toContain(QSAP_BOT);
});

it('retries only when the connection was never made, and never puts the bot token into an error', function () {
    qsapAccount('telegram');
    $post = qsapPublish();

    Http::fake(fn () => throw qsapCurlError(\GuzzleHttp\Exception\ConnectException::class, 7, 'Failed to connect to api.telegram.org port 443'));

    $this->travel(1)->minutes();
    qsapSend();

    $share = qsapShares($post)->first();

    expect($share->status)->toBe(Share::PENDING)
        ->and($share->attempts)->toBe(1)
        ->and($share->error)->toBe(__('qalam-social-share::auto.errors.unreachable', ['network' => 'Telegram']))
        ->and($share->error)->not->toContain(QSAP_BOT);

    $never = fn (Throwable $e) => Channels\Channel::neverConnected($e);

    expect($never(qsapCurlError(\GuzzleHttp\Exception\ConnectException::class, 35, 'SSL connect error')))->toBeTrue()
        ->and($never(qsapCurlError(\GuzzleHttp\Exception\ConnectTimeoutException::class, 28, 'Connection timed out after 5001 milliseconds')))->toBeTrue()
        ->and($never(qsapLostAnswer()))->toBeFalse()
        ->and($never(qsapCurlError(\GuzzleHttp\Exception\NetworkException::class, 52, 'Empty reply from server')))->toBeFalse()
        ->and($never(qsapCurlError(\GuzzleHttp\Exception\NetworkException::class, 56, 'Recv failure: Connection reset by peer')))->toBeFalse()
        ->and($never(new \Illuminate\Http\Client\ConnectionException('cURL error 28')))->toBeFalse()
        ->and($never(new RuntimeException('anything')))->toBeFalse();
});

it('does not retry a post whose answer was lost, so a network that accepted it is not posted to twice', function (string $network, string $pattern) {
    qsapAccount($network);
    $post = qsapPublish();
    $calls = 0;

    Http::fake(function (Request $request) use (&$calls, $pattern) {
        if (str_contains($request->url(), 'createSession')) {
            return Http::response(['accessJwt' => 'jwt-1', 'refreshJwt' => 'r', 'handle' => 'qalam.bsky.social', 'did' => 'did:plc:abc123']);
        }

        if (str_contains($request->url(), $pattern)) {
            $calls++;
        }

        throw qsapLostAnswer();
    });

    $this->travel(1)->minutes();
    qsapSend();

    $share = qsapShares($post)->first();

    expect($share->status)->toBe(Share::FAILED)
        ->and($share->attempts)->toBe(1)
        ->and($share->error)->toBe(__('qalam-social-share::auto.errors.unconfirmed'))
        ->and($share->error)->not->toContain(QSAP_BOT)
        ->and(Account::for($network)->status)->toBe(Account::CONNECTED);

    $this->travel(2)->days();
    qsapSend();

    expect($calls)->toBe(1);
})->with([
    'telegram' => ['telegram', 'sendMessage'],
    'x' => ['x', '/2/tweets'],
    'bluesky' => ['bluesky', 'createRecord'],
    'webhook' => ['webhook', 'hooks.example'],
]);

it('keeps retrying Mastodon after a lost answer, with the same idempotency key', function () {
    qsapAccount('mastodon');
    $post = qsapPublish();
    $keys = [];

    Http::fake(function (Request $request) use (&$keys) {
        $keys[] = $request->header('Idempotency-Key')[0];

        if (count($keys) === 1) {
            throw qsapLostAnswer();
        }

        return Http::response(['id' => '7', 'url' => 'https://mastodon.example/@qalam/7']);
    });

    $this->travel(1)->minutes();
    qsapSend();

    expect(qsapShares($post)->first()->status)->toBe(Share::PENDING)->and(qsapShares($post)->first()->attempts)->toBe(1);

    $this->travel(Sender::BACKOFF[0] + 1)->minutes();

    expect(qsapSend())->toBe(1)->and($keys)->toHaveCount(2)->and($keys[0])->toBe($keys[1]);
});

it('posts to Bluesky with clickable links, hashtags and a link card', function () {
    qsapAccount('bluesky');
    $post = qsapPublish();
    $post->tags()->attach(Tag::query()->create(['name' => 'قلم']));

    Http::fake([
        'bsky.social/xrpc/com.atproto.server.createSession' => Http::response(['accessJwt' => 'jwt-1', 'refreshJwt' => 'r', 'handle' => 'qalam.bsky.social', 'did' => 'did:plc:abc123']),
        'bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response(['uri' => 'at://did:plc:abc123/app.bsky.feed.post/3kabcxyz', 'cid' => 'bafy']),
    ]);

    $this->travel(1)->minutes();

    expect(qsapSend())->toBe(1)
        ->and(qsapShares($post)->first()->remote_url)->toBe('https://bsky.app/profile/qalam.bsky.social/post/3kabcxyz');

    $link = url('/blog/'.rawurlencode($post->slug));

    Http::assertSent(function (Request $request) use ($link) {
        if (! str_ends_with($request->url(), 'createRecord')) {
            return false;
        }

        $record = $request['record'];
        $facets = collect($record['facets']);
        $linkFacet = $facets->first(fn ($f) => $f['features'][0]['$type'] === 'app.bsky.richtext.facet#link');
        $tagFacet = $facets->first(fn ($f) => $f['features'][0]['$type'] === 'app.bsky.richtext.facet#tag');
        $slice = fn (array $f) => substr($record['text'], $f['index']['byteStart'], $f['index']['byteEnd'] - $f['index']['byteStart']);

        return $request->hasHeader('Authorization', 'Bearer jwt-1')
            && $request['repo'] === 'did:plc:abc123'
            && $request['collection'] === 'app.bsky.feed.post'
            && $record['$type'] === 'app.bsky.feed.post'
            && $record['langs'] === ['ar']
            && ! str_contains($record['text'], 'http')
            && Text::graphemes($record['text']) <= 300
            && $linkFacet['features'][0]['uri'] === $link
            && $slice($linkFacet) === Bluesky::display($link)
            && $tagFacet['features'][0]['tag'] === 'قلم'
            && $slice($tagFacet) === '#قلم'
            && $record['embed']['$type'] === 'app.bsky.embed.external'
            && $record['embed']['external']['uri'] === $link
            && $record['embed']['external']['title'] === 'خبر جديد من قلم';
    });
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'createSession') && $request['identifier'] === 'qalam.bsky.social' && $request['password'] === 'abcd-efgh-ijkl-mnop');
});

it('marks Bluesky for reconnection when the app password is refused', function () {
    $account = qsapAccount('bluesky');
    $post = qsapPublish();

    Http::fake(['bsky.social/*' => Http::response(['error' => 'AuthenticationRequired', 'message' => 'Invalid identifier or password'], 401)]);

    $this->travel(1)->minutes();
    qsapSend();

    expect($account->fresh()->status)->toBe(Account::RECONNECT)->and(qsapShares($post)->first()->status)->toBe(Share::FAILED);
});

it('posts to Mastodon with an idempotency key and stores the status address', function () {
    qsapAccount('mastodon');
    $post = qsapPublish();

    Http::fake(['mastodon.example/api/v1/statuses' => Http::response(['id' => '1099', 'url' => 'https://mastodon.example/@qalam/1099'])]);

    $this->travel(1)->minutes();

    expect(qsapSend())->toBe(1)->and(qsapShares($post)->first()->remote_url)->toBe('https://mastodon.example/@qalam/1099');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://mastodon.example/api/v1/statuses'
        && $request->hasHeader('Authorization', 'Bearer mastodon-token-0123456789')
        && strlen($request->header('Idempotency-Key')[0]) === 64
        && $request['visibility'] === 'public'
        && $request['language'] === 'ar'
        && str_contains($request['status'], 'خبر جديد من قلم'));
});

it('sends a signed webhook with the post details', function () {
    qsapAccount('webhook');
    $post = qsapPublish();

    Http::fake(['hooks.example/*' => Http::response('ok')]);

    $this->travel(1)->minutes();

    expect(qsapSend())->toBe(1)->and(qsapShares($post)->first()->status)->toBe(Share::SENT)->and(qsapShares($post)->first()->link())->toBeNull();

    Http::assertSent(function (Request $request) use ($post) {
        $payload = json_decode($request->body(), true);

        return $request->url() === 'https://hooks.example/catch/1'
            && $request->header('X-Qalam-Signature')[0] === Webhook::sign($request->header('X-Qalam-Timestamp')[0], $request->body(), QSAP_SIGNING)
            && $request->header('X-Qalam-Event')[0] === 'post.shared'
            && strlen($request->header('X-Qalam-Delivery')[0]) === 64
            && $payload['event'] === 'post.shared'
            && $payload['post']['id'] === $post->id
            && $payload['post']['title'] === 'خبر جديد من قلم'
            && $payload['post']['url'] === url('/blog/'.rawurlencode($post->slug))
            && str_contains($payload['message'], 'خبر جديد من قلم');
    });
});

it('retries a failure with growing waits and then marks it failed with the reason', function () {
    qsapAccount('telegram');
    $post = qsapPublish();

    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 502, 'description' => 'Bad Gateway'], 502)]);

    $this->travel(1)->minutes();
    $started = now()->copy();

    expect(qsapSend())->toBe(0);
    $share = qsapShares($post)->first();
    expect($share->status)->toBe(Share::PENDING)->and($share->attempts)->toBe(1)->and((int) round($started->diffInMinutes($share->due_at)))->toBe(Sender::BACKOFF[0]);

    qsapSend();
    expect(qsapShares($post)->first()->attempts)->toBe(1);
    Http::assertSentCount(1);

    $this->travel(Sender::BACKOFF[0] + 1)->minutes();
    $second = now()->copy();
    qsapSend();
    $share = qsapShares($post)->first();
    expect($share->attempts)->toBe(2)->and((int) round($second->diffInMinutes($share->due_at)))->toBe(Sender::BACKOFF[1]);

    $this->travel(Sender::BACKOFF[1] + 1)->minutes();
    qsapSend();
    expect(qsapShares($post)->first()->attempts)->toBe(3)->and(qsapShares($post)->first()->status)->toBe(Share::PENDING);

    $this->travel(Sender::BACKOFF[2] + 1)->minutes();
    qsapSend();
    $share = qsapShares($post)->first();

    expect($share->status)->toBe(Share::FAILED)
        ->and($share->attempts)->toBe(Sender::MAX_ATTEMPTS)
        ->and($share->error)->toContain('HTTP 502')->toContain('Bad Gateway')
        ->and(Account::for('telegram')->status)->toBe(Account::CONNECTED);

    $this->travel(1)->days();
    qsapSend();
    Http::assertSentCount(4);
});

it('gives up at once on an error that a retry cannot fix, and waits as long as the network asks', function () {
    qsapAccount('telegram');
    $post = qsapPublish();

    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->push(['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests: retry after 900', 'parameters' => ['retry_after' => 900]], 429)
        ->push(['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: <b>chat not found</b>'], 400)]);

    $this->travel(1)->minutes();
    $now = now()->copy();
    qsapSend();

    $share = qsapShares($post)->first();
    expect($share->status)->toBe(Share::PENDING)->and((int) round($now->diffInSeconds($share->due_at)))->toBeBetween(898, 900);

    $this->travel(16)->minutes();
    qsapSend();

    $share = qsapShares($post)->first();
    expect($share->status)->toBe(Share::FAILED)->and($share->attempts)->toBe(2)->and($share->error)->toBe('HTTP 400: Bad Request: chat not found');
});

it('never sends a share twice and does not resend one that was interrupted', function () {
    qsapAccount('telegram');
    $post = qsapPublish();
    $share = qsapShares($post)->first();

    $this->travel(1)->minutes();
    $share->forceFill(['status' => Share::SENDING, 'claimed_at' => now()])->save();

    Http::fake(['api.telegram.org/*' => Http::response(qsapTelegramOk())]);

    expect(qsapSend())->toBe(0);
    Http::assertNothingSent();

    $this->travel(Sender::STALE_MINUTES + 1)->minutes();

    expect(qsapSend())->toBe(0)
        ->and($share->fresh()->status)->toBe(Share::FAILED)
        ->and($share->fresh()->error)->toBe(__('qalam-social-share::auto.errors.unconfirmed'));
    Http::assertNothingSent();

    expect(Outbox::retry($share->fresh()))->toBeTrue()->and(Outbox::retry($share->fresh()))->toBeFalse()->and(qsapSend())->toBe(1);
    Http::assertSentCount(1);
});

it('skips a share when the post is no longer public at sending time', function () {
    qsapAccount('telegram');
    $draft = qsapPublish();
    $private = qsapPublish();
    $trashed = qsapPublish();
    $vetoed = qsapPublish();

    $draft->update(['status' => Post::DRAFT]);
    $private->update(['status' => Post::PRIVATE]);
    $trashed->delete();
    Hooks::filter('social_share.shareable', fn (bool $ok, Post $post) => $ok && $post->id !== $vetoed->id);

    Http::fake();
    $this->travel(1)->minutes();

    expect(Share::query()->count())->toBe(4)->and(qsapSend())->toBe(0)->and(Share::query()->pluck('status')->unique()->all())->toBe([Share::SKIPPED]);
    Http::assertNothingSent();
});

it('builds Arabic-safe hashtags', function () {
    expect(Text::hashtag('الذكاء الاصطناعي'))->toBe('#الذكاء_الاصطناعي')
        ->and(Text::hashtag('  رؤية 2030! '))->toBe('#رؤية_2030')
        ->and(Text::hashtag('تقنية، وأعمال'))->toBe('#تقنية_وأعمال')
        ->and(Text::hashtag('Open-Source (CMS)'))->toBe('#Open_Source_CMS')
        ->and(Text::hashtag('مُحَرِّك'))->toBe('#مُحَرِّك')
        ->and(Text::hashtag('2030'))->toBeNull()
        ->and(Text::hashtag('!!!'))->toBeNull()
        ->and(Text::hashtags(['قلم', 'قلم', '!!', 'نشر', 'ثالث'], 2))->toBe(['#قلم', '#نشر']);
});

it('counts length the way each network does', function () {
    $link = 'https://example.com/blog/'.rawurlencode('مقال-طويل-جداً-عن-النشر-التلقائي');

    expect(strlen($link))->toBeGreaterThan(150)
        ->and(Text::weighted('مرحبا'))->toBe(5)
        ->and(Text::weighted('مرحبا '.$link))->toBe(6 + 23)
        ->and(Text::weighted('😀'))->toBe(2)
        ->and(Text::weighted('日本'))->toBe(4)
        ->and(Text::withFixedLinks('مرحبا '.$link, 23))->toBe(6 + 23)
        ->and(Text::utf16('مرحبا😀'))->toBe(7)
        ->and(Text::graphemes('مُحَرِّك'))->toBe(4)
        ->and(Channels::get('bluesky')->length('اقرأ '.$link))->toBeLessThanOrEqual(5 + 32);
});

it('fills the template and shortens it to each network limit without cutting the link', function () {
    app(Settings::class)->set('plugin.qalam-social-share', ['template_telegram' => "{site}: {title}\n{excerpt}\n{hashtags}\n{link}", 'hashtags_max' => 3]);
    app(Settings::class)->set('general.site_title', 'موقع قلم');

    $post = qsapPublish(['title' => 'عنوان '.str_repeat('طويل جداً ', 20), 'excerpt' => str_repeat('هذا ملخص طويل للمقال. ', 40)]);
    foreach (['تقنية المعلومات', 'السعودية', 'رؤية 2030', 'رابع'] as $name) {
        $post->tags()->attach(Tag::query()->create(['name' => $name]));
    }
    $post->load('tags');
    $link = url('/blog/'.rawurlencode($post->slug));

    $telegram = Composer::forPost($post, Channels::get('telegram'), qsapPlugin());

    expect($telegram->text)->toStartWith('موقع قلم: عنوان')
        ->toContain('#تقنية_المعلومات #السعودية #رؤية_2030')
        ->not->toContain('#رابع')
        ->toEndWith($link)
        ->and($telegram->hashtags)->toHaveCount(3);

    foreach (Channels::all() as $key => $channel) {
        $message = Composer::forPost($post, $channel, qsapPlugin());

        expect($channel->length($message->text))->toBeLessThanOrEqual($channel->limit(), $key)
            ->and(str_contains($message->text, $link))->toBeTrue($key);
    }

    $x = Composer::forPost($post, Channels::get('x'), qsapPlugin());

    expect(Text::weighted($x->text))->toBeLessThanOrEqual(280)->toBeGreaterThan(150)
        ->and($x->text)->toContain($link);

    $tight = Composer::forPost($post, Channels::get('x'), qsapPlugin(), "{title}
{excerpt}
{hashtags}
{link}");

    expect(Text::weighted($tight->text))->toBeLessThanOrEqual(280)->toBeGreaterThan(260)
        ->and($tight->text)->toContain('…')->toEndWith($link)->not->toContain('#');

    expect(Composer::forPost($post, Channels::get('bluesky'), qsapPlugin())->text)->toContain('…');

    $custom = Composer::forPost($post, Channels::get('x'), qsapPlugin(), 'نص خاص بلا رابط');

    expect($custom->text)->toBe("نص خاص بلا رابط\n\n".$link);

    $short = qsapPublish(['title' => 'قصير', 'excerpt' => null, 'meta_description' => 'وصف من حقول SEO']);

    expect(Composer::forPost($short, Channels::get('mastodon'), qsapPlugin())->text)->toBe("قصير\n\nوصف من حقول SEO\n\n".url('/blog/'.rawurlencode($short->slug)));
});

it('lets an editor pick networks, write a message and delay the share from the post editor', function () {
    qsapAccount('telegram');
    qsapAccount('mastodon');
    $this->actingAs(User::factory()->role('admin')->create());
    $post = Post::factory()->create(['status' => Post::DRAFT]);
    $at = now()->addHours(3)->startOfMinute();

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->assertFormSet([PostPanel::STATE.'.networks' => ['telegram', 'mastodon']])
        ->fillForm([
            'status' => Post::PUBLISHED,
            PostPanel::STATE.'.networks' => ['mastodon'],
            PostPanel::STATE.'.message' => 'رسالة المحرر {link}',
            PostPanel::STATE.'.share_at' => $at->format('Y-m-d H:i:s'),
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $shares = qsapShares($post);
    $options = PostOption::query()->find($post->id);

    expect($post->fresh()->status)->toBe(Post::PUBLISHED)
        ->and($options->networks)->toBe(['mastodon'])
        ->and($shares->pluck('network')->all())->toBe(['mastodon'])
        ->and($shares->first()->status)->toBe(Share::PENDING)
        ->and($shares->firstWhere('network', 'mastodon')->message)->toBe('رسالة المحرر {link}')
        ->and($shares->firstWhere('network', 'mastodon')->due_at->equalTo($at))->toBeTrue();

    Http::fake(['mastodon.example/*' => Http::response(['id' => '5', 'url' => 'https://mastodon.example/@qalam/5'])]);

    $this->travel(1)->hours();
    expect(qsapSend())->toBe(0);

    $this->travel(3)->hours();
    expect(qsapSend())->toBe(1);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['status'] === 'رسالة المحرر '.url('/blog/'.rawurlencode($post->fresh()->slug)));

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->assertFormSet([PostPanel::STATE.'.networks' => ['mastodon'], PostPanel::STATE.'.message' => 'رسالة المحرر {link}'])
        ->assertSee(__('qalam-social-share::auto.status.sent'))
        ->assertSee('https://mastodon.example/@qalam/5')
        ->fillForm(['title' => 'تعديل لاحق'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(qsapShares($post))->toHaveCount(1)->and(qsapShares($post)->first()->status)->toBe(Share::SENT);
});

it('uses the editor choices saved on a scheduled post when it goes live', function () {
    qsapAccount('telegram');
    qsapAccount('mastodon');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CreatePost::class)
        ->fillForm([
            'title' => 'مقال مجدول',
            'status' => Post::SCHEDULED,
            'published_at' => now()->addDay()->format('Y-m-d H:i:s'),
            PostPanel::STATE.'.networks' => ['telegram'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->where('title', 'مقال مجدول')->firstOrFail();

    expect($post->status)->toBe(Post::SCHEDULED)->and(Share::query()->count())->toBe(0)->and(PostOption::query()->find($post->id)->networks)->toBe(['telegram']);

    $this->travel(2)->days();
    Outbox::forgetRequest();
    app(ScheduledPublisher::class)->publishDue();

    expect(qsapShares($post)->pluck('network')->all())->toBe(['telegram']);
});

it('shares again only when asked, in a new round', function () {
    qsapAccount('telegram');
    $this->actingAs(User::factory()->role('admin')->create());
    $post = qsapPublish();

    Http::fake(['api.telegram.org/*' => Http::sequence()->push(qsapTelegramOk(1))->push(qsapTelegramOk(2))]);

    expect(Outbox::again($post))->toBe(0);

    $this->travel(1)->minutes();
    qsapSend();

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->callAction(TestAction::make(PostPanel::AGAIN)->schemaComponent(PostPanel::ACTIONS))
        ->assertNotified();

    $shares = qsapShares($post);

    expect($shares)->toHaveCount(2)
        ->and($shares[1]->round)->toBe(1)
        ->and($shares[1]->origin)->toBe(Share::MANUAL)
        ->and($shares[1]->status)->toBe(Share::PENDING)
        ->and(Outbox::again($post))->toBe(0);

    expect(qsapSend())->toBe(1)->and(qsapShares($post)->pluck('remote_url')->all())->toBe(['https://t.me/qalam_news/1', 'https://t.me/qalam_news/2']);

    $draft = Post::factory()->create(['status' => Post::DRAFT]);
    expect(Outbox::again($draft))->toBe(0);
});

it('refuses a second manual share of the same post within ten minutes', function () {
    qsapAccount('telegram');
    $this->actingAs(User::factory()->role('admin')->create());
    $post = qsapPublish();
    $other = qsapPublish(['title' => 'مقال آخر']);

    Http::fake(['api.telegram.org/*' => Http::response(qsapTelegramOk())]);
    $this->travel(1)->minutes();
    qsapSend();

    $again = fn () => Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])->callAction(TestAction::make(PostPanel::AGAIN)->schemaComponent(PostPanel::ACTIONS));

    $again()->assertNotified(trans_choice('qalam-social-share::auto.panel.again_queued', 1, ['count' => 1]));
    qsapSend();

    expect(qsapShares($post))->toHaveCount(2)->and(Outbox::cooling($post))->toBeTrue()->and(Outbox::cooling($other))->toBeFalse();

    $again()->assertNotified(__('qalam-social-share::auto.panel.again_wait', ['minutes' => Outbox::AGAIN_MINUTES]));

    expect(Outbox::again($post))->toBe(0)->and(qsapShares($post))->toHaveCount(2)->and(Outbox::again($other))->toBe(1);

    $this->travel(Outbox::AGAIN_MINUTES + 1)->minutes();
    qsapSend();

    expect(Outbox::cooling($post))->toBeFalse();
    $again()->assertNotified(trans_choice('qalam-social-share::auto.panel.again_queued', 1, ['count' => 1]));

    expect(qsapShares($post))->toHaveCount(3);
});

it('hides the sharing controls from authors who may not publish the post', function () {
    qsapAccount('telegram');
    \Spatie\Permission\Models\Role::findOrCreate('writer')->givePermissionTo(['access admin', 'posts.view_any', 'posts.create', 'posts.edit_own']);
    $author = User::factory()->role('writer')->create();
    $post = Post::factory()->create(['status' => Post::DRAFT, 'author_id' => $author->id]);

    expect($author->can('update', $post))->toBeTrue()->and($author->can('publish', $post))->toBeFalse();

    $this->actingAs($author);

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->assertDontSee(__('qalam-social-share::auto.panel.title'))
        ->assertActionDoesNotExist(TestAction::make(PostPanel::AGAIN)->schemaComponent(PostPanel::ACTIONS))
        ->set('data.'.PostPanel::STATE, ['networks' => [], 'message' => 'محاولة', 'share_at' => null])
        ->fillForm(['title' => 'تعديل الكاتب'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($post->fresh()->title)->toBe('تعديل الكاتب')->and(PostOption::query()->count())->toBe(0)->and(PostPanel::allowed($post, Post::TYPE_POST))->toBeFalse();

    $published = qsapPublish(['author_id' => $author->id]);
    expect(PostPanel::allowed($published, Post::TYPE_POST))->toBeFalse();

    $this->actingAs(User::factory()->role('author')->create());
    expect(PostPanel::allowed($published, Post::TYPE_POST))->toBeFalse();

    $this->actingAs(User::factory()->role('editor')->create());
    expect(PostPanel::allowed($published, Post::TYPE_POST))->toBeTrue();
});

it('only lets users who manage settings open the accounts page and use its actions', function () {
    qsapAccount('telegram');
    Http::fake();

    $this->get(AutoPostPage::getUrl())->assertRedirect();
    $this->get(XOAuth::redirectUri().'?code=abc&state=x')->assertRedirect();

    $this->flushSession();
    $this->actingAs(User::factory()->role('editor')->create());
    $this->get(AutoPostPage::getUrl())->assertForbidden();
    Livewire::test(AutoPostPage::class)->assertForbidden();
    $this->get(XOAuth::redirectUri().'?code=abc&state=x')->assertForbidden();

    $this->flushSession();
    $this->actingAs(User::factory()->role('admin')->create());
    $this->get(AutoPostPage::getUrl())->assertOk()->assertSee('Telegram')->assertSee('Bluesky')->assertSee('@qalam_news')->assertDontSee(QSAP_BOT);

    config(['qalam.demo.enabled' => true]);

    Livewire::test(AutoPostPage::class)
        ->assertSee(__('qalam-social-share::auto.demo'))
        ->assertActionHidden(TestAction::make('connect')->arguments(['network' => 'telegram']))
        ->assertActionHidden(TestAction::make('test')->arguments(['network' => 'telegram']));
    $this->get(XOAuth::redirectUri().'?code=abc&state=x')->assertForbidden();

    Http::assertNothingSent();
});

it('connects an account with encrypted secrets, keeps a blank secret and never shows it back', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(AutoPostPage::class)
        ->callAction(TestAction::make('connect')->arguments(['network' => 'telegram']), ['token' => 'not-a-token', 'chat' => '@qalam_news'])
        ->assertNotified(__('qalam-social-share::auto.connect_failed'));

    expect(Account::query()->count())->toBe(0);

    Livewire::test(AutoPostPage::class)
        ->callAction(TestAction::make('connect')->arguments(['network' => 'telegram']), ['token' => QSAP_BOT, 'chat' => 'https://t.me/qalam_news', 'auto' => true])
        ->assertHasNoActionErrors();

    $account = Account::for('telegram');
    $raw = DB::table('qalam_social_share_accounts')->where('network', 'telegram')->first();

    expect($account->secret('token'))->toBe(QSAP_BOT)
        ->and($account->option('chat'))->toBe('@qalam_news')
        ->and($account->status)->toBe(Account::CONNECTED)
        ->and($raw->secrets)->not->toContain(QSAP_BOT)
        ->and(json_encode($account->toArray()))->not->toContain(QSAP_BOT);

    Livewire::test(AutoPostPage::class)
        ->mountAction(TestAction::make('connect')->arguments(['network' => 'telegram']))
        ->assertActionDataSet(['chat' => '@qalam_news', 'token' => null])
        ->assertDontSee(QSAP_BOT);

    Livewire::test(AutoPostPage::class)
        ->callAction(TestAction::make('connect')->arguments(['network' => 'telegram']), ['chat' => '@other_channel', 'token' => '', 'auto' => false])
        ->assertHasNoActionErrors();

    $account->refresh();

    expect($account->secret('token'))->toBe(QSAP_BOT)->and($account->option('chat'))->toBe('@other_channel')->and($account->auto)->toBeFalse();
});

it('sends a test post and disconnects an account', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    qsapAccount('telegram');
    $post = qsapPublish();

    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->push(qsapTelegramOk(9))
        ->push(['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot is not a member of the channel chat'], 403)]);

    Livewire::test(AutoPostPage::class)
        ->callAction(TestAction::make('test')->arguments(['network' => 'telegram']))
        ->assertNotified(__('qalam-social-share::auto.test.ok', ['network' => 'Telegram']));

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage') && str_contains($request['text'], url('/')));

    Livewire::test(AutoPostPage::class)
        ->callAction(TestAction::make('test')->arguments(['network' => 'telegram']))
        ->assertNotified(__('qalam-social-share::auto.test.failed'));

    expect(Account::for('telegram')->status)->toBe(Account::CONNECTED);

    Livewire::test(AutoPostPage::class)->callAction(TestAction::make('disconnect')->arguments(['network' => 'telegram']));

    expect(Account::query()->count())->toBe(0)->and(qsapShares($post)->first()->status)->toBe(Share::SKIPPED);
});

it('lists recent shares and retries a failed one from the table', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    qsapAccount('telegram');
    $post = qsapPublish();
    $older = collect(range(1, 12))->map(fn (int $round) => Share::query()->create(['post_id' => $post->id, 'network' => 'telegram', 'round' => $round, 'status' => Share::SENT, 'due_at' => now()]));
    $share = Share::query()->create(['post_id' => $post->id, 'network' => 'telegram', 'round' => 99, 'status' => Share::FAILED, 'attempts' => 4, 'error' => 'HTTP 502: <script>alert(1)</script>', 'due_at' => now()]);

    Livewire::test(AutoPostPage::class)
        ->assertCanSeeTableRecords([$share, $older->last()])
        ->assertCanNotSeeTableRecords([$older->first()])
        ->assertSee('خبر جديد من قلم')
        ->assertDontSee('<script>alert(1)</script>', false)
        ->callAction(TestAction::make('retry')->table($share))
        ->assertNotified(__('qalam-social-share::auto.retry_queued'));

    expect($share->fresh()->status)->toBe(Share::PENDING)->and($share->fresh()->attempts)->toBe(0)->and($share->fresh()->error)->toBeNull();
});

it('connects X with a signed state and PKCE, and refuses a forged or foreign callback', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    $component = Livewire::test(AutoPostPage::class)
        ->callAction(TestAction::make('connect')->arguments(['network' => 'x']), ['client_id' => 'client-id-12345', 'client_secret' => 'client-secret-12345', 'auto' => true])
        ->assertHasNoActionErrors();

    $url = (string) $component->effects['redirect'];
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $flow = session(XOAuth::SESSION);

    expect($url)->toStartWith('https://x.com/i/oauth2/authorize?')
        ->and($query['response_type'])->toBe('code')
        ->and($query['client_id'])->toBe('client-id-12345')
        ->and($query['redirect_uri'])->toBe(XOAuth::redirectUri())->toEndWith('/admin/qalam-social-share/oauth/x')
        ->and($query['scope'])->toBe('tweet.read tweet.write users.read offline.access')
        ->and($query['code_challenge_method'])->toBe('S256')
        ->and($query['code_challenge'])->toBe(rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '='))
        ->and($query['state'])->toBe(XOAuth::state($flow['nonce'], $admin->id))
        ->and($flow['client_secret'])->not->toContain('client-secret-12345')
        ->and(Account::query()->count())->toBe(0);

    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response(['token_type' => 'bearer', 'expires_in' => 7200, 'access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'scope' => XOAuth::SCOPES]),
        'api.x.com/2/users/me' => Http::response(['data' => ['id' => '2244994945', 'name' => 'Qalam', 'username' => 'qalamcms']]),
    ]);

    $this->withSession([XOAuth::SESSION => $flow])->get(XOAuth::redirectUri().'?code=the-code&state=forged')->assertRedirect(AutoPostPage::getUrl());
    expect(Account::query()->count())->toBe(0)->and(session(XOAuth::SESSION))->toBeNull();
    Http::assertNothingSent();

    $other = User::factory()->role('admin')->create();
    $this->flushSession();
    $this->actingAs($other)->withSession([XOAuth::SESSION => $flow])->get(XOAuth::redirectUri().'?code=the-code&state='.urlencode($query['state']))->assertRedirect(AutoPostPage::getUrl());
    expect(Account::query()->count())->toBe(0);
    Http::assertNothingSent();

    $this->flushSession();
    $this->actingAs($admin)->withSession([XOAuth::SESSION => $flow])->get(XOAuth::redirectUri().'?error=access_denied&state='.urlencode($query['state']))->assertRedirect(AutoPostPage::getUrl());
    expect(Account::query()->count())->toBe(0);
    Http::assertNothingSent();

    $this->actingAs($admin)->withSession([XOAuth::SESSION => $flow])->get(XOAuth::redirectUri().'?code=the-code&state='.urlencode($query['state']))->assertRedirect(AutoPostPage::getUrl());

    $account = Account::for('x');

    expect($account->name)->toBe('@qalamcms')
        ->and($account->option('username'))->toBe('qalamcms')
        ->and($account->secret('access_token'))->toBe('access-1')
        ->and($account->secret('refresh_token'))->toBe('refresh-1')
        ->and($account->secret('client_secret'))->toBe('client-secret-12345')
        ->and($account->usable())->toBeTrue()
        ->and((string) DB::table('qalam_social_share_accounts')->value('secrets'))->not->toContain('access-1')->not->toContain('client-secret-12345');

    Http::assertSent(fn (Request $request) => $request->url() === XOAuth::TOKEN
        && $request['grant_type'] === 'authorization_code'
        && $request['code'] === 'the-code'
        && $request['code_verifier'] === $flow['verifier']
        && $request['redirect_uri'] === XOAuth::redirectUri()
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('client-id-12345:client-secret-12345')));

    $this->get(XOAuth::redirectUri().'?code=the-code&state='.urlencode($query['state']))->assertRedirect(AutoPostPage::getUrl());
    Http::assertSentCount(2);
});

it('refuses Mastodon and webhook addresses that are not public HTTPS', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Http::fake();

    SafeHost::resolveUsing(fn (string $host) => match ($host) {
        'internal.example' => ['10.0.0.5'],
        'loop.example' => ['127.0.0.1'],
        'mixed.example' => ['93.184.215.14', '192.168.1.10'],
        'cgnat.example' => ['100.64.0.1'],
        'v6.example' => ['::1'],
        'nowhere.example' => [],
        default => ['93.184.215.14'],
    });

    foreach (['https://internal.example', 'https://loop.example', 'https://mixed.example', 'https://cgnat.example', 'https://v6.example', 'https://nowhere.example', 'https://127.0.0.1', 'https://169.254.169.254', 'https://[::1]', 'https://[64:ff9b::7f00:1]', 'http://good.example', 'https://user:pass@good.example', 'ftp://good.example'] as $url) {
        expect(SafeHost::allowed($url))->toBeFalse($url);
    }

    foreach (['https://good.example:8443/hook', 'https://good.example:80/hook', 'https://[fec0::1]/hook', 'https://good.example\\@loop.example/hook', "https://good.example/ho\tok", 'https://good_host.example/hook', 'https://good.example%2f@loop.example/'] as $url) {
        expect(SafeHost::allowed($url))->toBeFalse($url);
    }

    $pin = SafeHost::pin(SafeHost::target('https://good.example/hook'));

    expect(SafeHost::allowed('https://good.example/hook'))->toBeTrue()
        ->and(SafeHost::target('https://Good.Example:443/hook/a?b=c#frag'))->toBe(['host' => 'good.example', 'port' => 443, 'ip' => '93.184.215.14', 'url' => 'https://good.example/hook/a?b=c'])
        ->and(SafeHost::target('https://good.example')['url'])->toBe('https://good.example/')
        ->and($pin['curl'][CURLOPT_RESOLVE])->toBe(['good.example:443:93.184.215.14'])
        ->and($pin['curl'][CURLOPT_PROTOCOLS])->toBe(CURLPROTO_HTTPS)
        ->and($pin['allow_redirects'])->toBeFalse()
        ->and($pin['proxy'])->toBe('')
        ->and($pin['curl'][CURLOPT_XFERINFOFUNCTION](null, 0, SafeHost::MAX_BYTES + 1))->toBe(1)
        ->and($pin['curl'][CURLOPT_XFERINFOFUNCTION](null, 0, 1024))->toBe(0)
        ->and(fn () => $pin['on_headers'](new \GuzzleHttp\Psr7\Response(200, ['Content-Length' => (string) (SafeHost::MAX_BYTES + 1)])))->toThrow(RuntimeException::class);

    Livewire::test(AutoPostPage::class)
        ->callAction(TestAction::make('connect')->arguments(['network' => 'mastodon']), ['instance' => 'https://good.example:8443', 'token' => 'mastodon-token-0123456789'])
        ->assertNotified(__('qalam-social-share::auto.connect_failed'));

    Livewire::test(AutoPostPage::class)
        ->callAction(TestAction::make('connect')->arguments(['network' => 'mastodon']), ['instance' => 'internal.example', 'token' => 'mastodon-token-0123456789'])
        ->assertNotified(__('qalam-social-share::auto.connect_failed'));
    Livewire::test(AutoPostPage::class)
        ->callAction(TestAction::make('connect')->arguments(['network' => 'webhook']), ['url' => 'https://loop.example/hook', 'secret' => QSAP_SIGNING])
        ->assertNotified(__('qalam-social-share::auto.connect_failed'));
    Livewire::test(AutoPostPage::class)
        ->callAction(TestAction::make('connect')->arguments(['network' => 'webhook']), ['url' => 'http://good.example/hook', 'secret' => QSAP_SIGNING])
        ->assertNotified(__('qalam-social-share::auto.connect_failed'));

    expect(Account::query()->count())->toBe(0);

    Livewire::test(AutoPostPage::class)
        ->callAction(TestAction::make('connect')->arguments(['network' => 'mastodon']), ['instance' => 'https://Good.Example/@me', 'token' => 'mastodon-token-0123456789'])
        ->assertHasNoActionErrors();

    expect(Account::for('mastodon')->option('instance'))->toBe('https://good.example');

    qsapAccount('webhook', ['settings' => ['url' => 'https://rebind.example/hook']]);
    $post = qsapPublish();

    SafeHost::resolveUsing(fn (string $host) => ['10.0.0.5']);
    $this->travel(1)->minutes();

    expect(qsapSend())->toBe(0)
        ->and(qsapShares($post)->pluck('network')->all())->toBe(['mastodon', 'webhook'])
        ->and(qsapShares($post)->pluck('status')->unique()->all())->toBe([Share::FAILED])
        ->and(qsapShares($post)->pluck('error')->unique()->all())->toBe([__('qalam-social-share::auto.errors.address_blocked')]);

    Http::assertNothingSent();
});

it('reshares one old post on a chosen day, at most once per day and per gap', function () {
    qsapAccount('telegram');
    $this->travelTo(now()->next('Sunday')->setTime(11, 0));

    $old = Post::factory()->create(['status' => Post::PUBLISHED, 'published_at' => now()->subDays(60)]);
    Post::factory()->create(['status' => Post::PUBLISHED, 'published_at' => now()->subDays(5)]);
    Post::factory()->create(['status' => Post::DRAFT, 'published_at' => now()->subDays(90)]);

    expect(Reshare::run(qsapPlugin()))->toBe(0)->and(Share::query()->count())->toBe(0);

    app(Settings::class)->set('plugin.qalam-social-share', ['reshare_enabled' => true, 'reshare_days' => 'sun, mon', 'reshare_time' => '10:00', 'reshare_older_days' => 30, 'reshare_gap_days' => 90]);

    $this->travelTo(now()->setTime(9, 0));
    expect(Reshare::run(qsapPlugin()))->toBe(0);

    $this->travelTo(now()->setTime(11, 0));
    expect(Reshare::run(qsapPlugin()))->toBe(1)->and(Reshare::run(qsapPlugin()))->toBe(0);

    $share = Share::query()->sole();
    expect($share->post_id)->toBe($old->id)->and($share->origin)->toBe(Share::RESHARE)->and($share->round)->toBe(1);
    expect(Outbox::cooling($old))->toBeFalse();

    $this->travel(1)->days();
    expect(Reshare::run(qsapPlugin()))->toBe(0);

    $this->travel(1)->days();
    expect(Reshare::run(qsapPlugin()))->toBe(0)->and(Share::query()->count())->toBe(1);
});

it('never reshares a post whose editor unticked every network, and keeps to the networks saved with a post', function () {
    qsapAccount('telegram');
    qsapAccount('mastodon');
    $this->travelTo(now()->next('Sunday')->setTime(11, 0));
    app(Settings::class)->set('plugin.qalam-social-share', ['reshare_enabled' => true, 'reshare_days' => 'sun', 'reshare_time' => '10:00', 'reshare_older_days' => 30, 'reshare_gap_days' => 90]);

    $optedOut = Post::factory()->create(['status' => Post::PUBLISHED, 'published_at' => now()->subDays(60)]);
    PostOption::query()->create(['post_id' => $optedOut->id, 'networks' => []]);

    expect(Reshare::run(qsapPlugin()))->toBe(0)->and(Share::query()->count())->toBe(0);

    $partial = Post::factory()->create(['status' => Post::PUBLISHED, 'published_at' => now()->subDays(60)]);
    PostOption::query()->create(['post_id' => $partial->id, 'networks' => ['mastodon', 'webhook']]);

    expect(Reshare::run(qsapPlugin()))->toBe(1)
        ->and(qsapShares($partial)->pluck('network')->all())->toBe(['mastodon'])
        ->and(qsapShares($optedOut))->toHaveCount(0);
});

it('registers the sending job with the scheduler', function () {
    $schedule = new Schedule;
    qsapPlugin()->schedule($schedule);

    expect(collect($schedule->events())->map(fn ($event) => $event->description)->all())->toBe(['qalam-social-share:send', 'qalam-social-share:reshare', 'qalam-social-share:prune']);
});

it('keeps the sharing panel closed on a new post and open on a saved one', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $post = Post::factory()->create();

    $panel = fn (\Livewire\Features\SupportTesting\Testable $page) => collect($page->instance()->getSchema('form')->getFlatComponents(withActions: false, withHidden: true))
        ->first(fn ($component) => $component instanceof \Filament\Schemas\Components\Section && $component->getHeading() === __('qalam-social-share::auto.panel.title'));

    $new = $panel(Livewire::test(CreatePost::class));
    $saved = $panel(Livewire::test(EditPost::class, ['record' => $post->getRouteKey()]));

    expect($new)->not->toBeNull()
        ->and($new->isCollapsible())->toBeTrue()
        ->and($new->isCollapsed())->toBeTrue()
        ->and($saved->isCollapsible())->toBeTrue()
        ->and($saved->isCollapsed())->toBeFalse();
});
