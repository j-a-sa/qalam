<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use App\Models\PostAutosave;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Throwable;

/**
 * Editor autosave for posts and pages: every minute the title, summary and content the editor has
 * typed are kept aside (never in the post itself, so nothing unfinished goes live). When the post is
 * opened again with newer unsaved changes, they can be restored or discarded; saving clears them.
 * Changes typed over an older version of the post (someone else saved since) are not offered, so a
 * stale tab cannot bring back text over a colleague's newer save.
 */
trait AutosavesPosts
{
    private const AUTOSAVE_MAX_BYTES = 2_000_000;

    public bool $hasAutosave = false;

    protected function afterFill(): void
    {
        $autosave = $this->autosave();

        $current = $this->getRecord()->updated_at;

        if ($autosave && $autosave->updated_at && $autosave->updated_at->gt($current) && $this->sameVersion($autosave->based_on, $current) && $this->differs($autosave)) {
            $this->hasAutosave = true;
            Notification::make()->title(__('content.autosave.found', ['time' => $autosave->updated_at->diffForHumans()]))->warning()->persistent()->send();
        }
    }

    /** Called by the page every minute while it is open; it changes nothing on screen, so nothing is re-rendered. */
    #[\Livewire\Attributes\Renderless]
    public function autosaveDraft(): void
    {
        try {
            $state = $this->form->getRawState();
            $values = ['title' => mb_substr((string) ($state['title'] ?? ''), 0, 255), 'excerpt' => is_string($state['excerpt'] ?? null) ? mb_substr($state['excerpt'], 0, 5000) : null, 'content' => is_array($state['content'] ?? null) ? $state['content'] : null];

            if (! $this->differs((object) $values) || strlen((string) json_encode($values['content'])) > self::AUTOSAVE_MAX_BYTES) {
                return;
            }

            PostAutosave::query()->updateOrCreate(['post_id' => $this->getRecord()->getKey(), 'user_id' => auth()->id()], $values + ['based_on' => $this->getRecord()->updated_at]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function restoreAutosave(): void
    {
        $autosave = $this->autosave();

        if (! $autosave) {
            return;
        }

        $this->form->fill(array_merge($this->form->getRawState(), array_filter([
            'title' => $autosave->title,
            'excerpt' => $autosave->excerpt,
            'content' => $autosave->content,
        ], fn ($value) => $value !== null)));
        $this->hasAutosave = false;

        Notification::make()->title(__('content.autosave.restored'))->success()->send();
    }

    public function discardAutosave(): void
    {
        $this->autosave()?->delete();
        $this->hasAutosave = false;
    }

    protected function afterSave(): void
    {
        $this->autosave()?->delete();
        $this->hasAutosave = false;
    }

    protected function autosaveActions(): array
    {
        return [
            Action::make('restoreAutosave')->label(__('content.autosave.restore'))->icon('heroicon-o-arrow-uturn-left')->color('warning')
                ->visible(fn () => $this->hasAutosave)->action(fn () => $this->restoreAutosave()),
            Action::make('discardAutosave')->label(__('content.autosave.discard'))->color('gray')
                ->visible(fn () => $this->hasAutosave)->action(fn () => $this->discardAutosave()),
        ];
    }

    private function autosave(): ?PostAutosave
    {
        return PostAutosave::query()->where('post_id', $this->getRecord()->getKey())->where('user_id', auth()->id())->first();
    }

    private function sameVersion(mixed $basedOn, mixed $current): bool
    {
        return $basedOn === null || $current === null || $basedOn->equalTo($current);
    }

    private function differs(object $values): bool
    {
        $post = $this->getRecord();

        return (string) $values->title !== (string) $post->title
            || (string) $values->excerpt !== (string) $post->excerpt
            || json_encode($values->content) !== json_encode($post->content);
    }
}
