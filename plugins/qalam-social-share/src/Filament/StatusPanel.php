<?php

namespace QalamSocialShare\Filament;

use App\Models\Post;
use Filament\Schemas\Components\Component;
use QalamSocialShare\Auto\Channels;
use QalamSocialShare\Models\Share;

/** Shows, in the post editor, where the post was shared: the latest share per network with its state. */
class StatusPanel extends Component
{
    protected string $view = 'qalam-social-share::post-status';

    public static function make(): static
    {
        $static = app(static::class);
        $static->configure();

        return $static;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->key('qalamSocialShareStatus');
    }

    /** @return list<array{network: string, status: string, url: ?string, error: ?string, at: ?string}> */
    public function getRows(): array
    {
        return (array) $this->evaluate(function (?Post $record) {
            if (! $record?->exists) {
                return [];
            }

            return Share::query()->where('post_id', $record->getKey())->orderByDesc('id')->limit(60)->get()
                ->unique('network')
                ->map(fn (Share $share) => [
                    'network' => Channels::get($share->network)?->label() ?? $share->network,
                    'status' => $share->status,
                    'url' => $share->status === Share::SENT ? $share->link() : null,
                    'error' => in_array($share->status, [Share::FAILED, Share::SKIPPED, Share::PENDING], true) ? $share->error : null,
                    'at' => ($share->status === Share::SENT ? $share->sent_at : $share->due_at)?->diffForHumans(),
                ])
                ->values()->all();
        });
    }
}
