<?php

use App\Filament\Resources\Posts\Pages\EditPost;
use App\Models\Post;
use App\Models\PostAutosave;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs($this->admin = User::factory()->role('admin')->create());
});

it('autosaves unsaved editor changes aside and offers them back', function () {
    $post = Post::factory()->published()->create(['title' => 'العنوان المحفوظ']);

    Livewire::test(EditPost::class, ['record' => $post->getKey()])
        ->set('data.title', 'عنوان لم يُحفظ')
        ->call('autosaveDraft');

    expect($post->fresh()->title)->toBe('العنوان المحفوظ')
        ->and(PostAutosave::query()->where('post_id', $post->id)->value('title'))->toBe('عنوان لم يُحفظ');

    $this->travel(1)->minutes();
    PostAutosave::query()->where('post_id', $post->id)->update(['updated_at' => now()]);

    Livewire::test(EditPost::class, ['record' => $post->getKey()])
        ->assertSet('hasAutosave', true)
        ->call('restoreAutosave')
        ->assertSet('data.title', 'عنوان لم يُحفظ')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($post->fresh()->title)->toBe('عنوان لم يُحفظ')
        ->and(PostAutosave::query()->where('post_id', $post->id)->exists())->toBeFalse();
});

it('does not keep an autosave when nothing changed', function () {
    $post = Post::factory()->published()->create();

    Livewire::test(EditPost::class, ['record' => $post->getKey()])->call('autosaveDraft')->assertSet('hasAutosave', false);

    expect(PostAutosave::query()->count())->toBe(0);
});
