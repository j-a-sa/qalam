<?php

use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use QalamCache\DatabaseCleanup;
use QalamCache\Filament\CachePage;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-cache'))->toBe([]);
});

it('removes only rows that pile up and keeps the activity log', function () {
    $user = User::factory()->create();
    $post = Post::factory()->create();
    DB::table('post_autosaves')->insert([
        ['post_id' => $post->id, 'user_id' => $user->id, 'content' => '{}', 'updated_at' => now()->subDays(40)],
    ]);
    $fresh = User::factory()->create();
    DB::table('post_autosaves')->insert(['post_id' => $post->id, 'user_id' => $fresh->id, 'content' => '{}', 'updated_at' => now()]);
    DB::table('tool_runs')->insert([
        ['tool' => 'x', 'status' => 'done', 'created_at' => now()->subDays(100), 'updated_at' => now()->subDays(100)],
        ['tool' => 'x', 'status' => 'running', 'created_at' => now()->subDays(100), 'updated_at' => now()->subDays(100)],
        ['tool' => 'x', 'status' => 'done', 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('failed_jobs')->insert(['uuid' => 'a1', 'connection' => 'db', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()->subDays(40)]);
    DB::table('sessions')->insert([
        ['id' => 'old', 'user_id' => null, 'ip_address' => null, 'user_agent' => null, 'payload' => 'x', 'last_activity' => now()->subDays(2)->getTimestamp()],
        ['id' => 'new', 'user_id' => null, 'ip_address' => null, 'user_agent' => null, 'payload' => 'x', 'last_activity' => now()->getTimestamp()],
    ]);
    $logged = DB::table('activity_log')->count();

    expect(DatabaseCleanup::counts())->toBe(['autosaves' => 1, 'tool_runs' => 1, 'failed_jobs' => 1, 'job_batches' => 0, 'sessions' => 1]);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(CachePage::class)->callAction('cleanDatabase')->assertNotified();

    expect(DB::table('post_autosaves')->count())->toBe(1)
        ->and(DB::table('tool_runs')->pluck('status')->sort()->values()->all())->toBe(['done', 'running'])
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(DB::table('sessions')->pluck('id')->all())->not->toContain('old')
        ->and(DB::table('activity_log')->count())->toBeGreaterThanOrEqual($logged)
        ->and(array_sum(DatabaseCleanup::counts()))->toBe(0);
});
