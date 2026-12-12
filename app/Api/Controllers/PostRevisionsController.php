<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiException;
use App\Api\ApiSettings;
use App\Api\Resources\PostResource;
use App\Api\Resources\RevisionResource;
use App\Models\Post;
use App\Models\PostAutosave;
use App\Models\PostRevision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\URL;

final class PostRevisionsController extends ApiController
{
    public function index(Request $request, string $id, string $type): AnonymousResourceCollection
    {
        $post = ContentController::findPost($type, $id);
        $this->authorize($request, 'update', $post);
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $request->attributes->set('api.listing', true);

        return RevisionResource::collection($post->revisions()->orderByDesc('id')->paginate(max(1, min(100, (int) $request->query('per_page', '20')))));
    }

    public function show(Request $request, int $revision): RevisionResource
    {
        $record = $this->revision($request, $revision);

        return new RevisionResource($record);
    }

    public function restore(Request $request, int $revision): PostResource
    {
        $record = $this->revision($request, $revision);
        $record->post->restoreRevision($record);

        return new PostResource($record->post->fresh());
    }

    public function autosave(Request $request, string $id, string $type): RevisionResource
    {
        $post = ContentController::findPost($type, $id);
        $this->authorize($request, 'update', $post);

        return new RevisionResource(
            PostAutosave::query()->where('post_id', $post->id)->where('user_id', $request->user()->id)->first() ?? throw ApiException::notFound()
        );
    }

    public function saveAutosave(Request $request, string $id, string $type): RevisionResource
    {
        $post = ContentController::findPost($type, $id);
        $this->authorize($request, 'update', $post);
        $data = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'excerpt' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'content' => ['sometimes', 'nullable', 'array'],
            'content.type' => ['required_with:content', 'in:doc'],
        ]);

        $data = $this->withDocument($request, $data);
        $autosave = PostAutosave::query()->updateOrCreate(
            ['post_id' => $post->id, 'user_id' => $request->user()->id],
            array_intersect_key($data, array_flip(['title', 'excerpt', 'content'])) + ['based_on' => $post->updated_at],
        );

        return new RevisionResource($autosave->fresh());
    }

    public function deleteAutosave(Request $request, string $id, string $type): \Illuminate\Http\Response
    {
        $post = ContentController::findPost($type, $id);
        $this->authorize($request, 'update', $post);
        PostAutosave::query()->where('post_id', $post->id)->where('user_id', $request->user()->id)->delete();

        return $this->noContent();
    }

    public function previewLink(Request $request, string $id, string $type): JsonResponse
    {
        $post = ContentController::findPost($type, $id);
        $this->authorize($request, 'update', $post);
        $expires = now()->addMinutes(ApiSettings::previewMinutes());

        return response()->json(['data' => [
            'url' => URL::temporarySignedRoute('api.preview', $expires, ['post' => $post->id]),
            'expires_at' => $expires->format(DATE_ATOM),
        ]], options: JSON_UNESCAPED_SLASHES);
    }

    public function preview(Request $request, int $post): PostResource
    {
        $record = Post::query()->findOrFail($post);
        $request->attributes->set('api.preview', (int) $record->id);

        return new PostResource($record->load(['author', 'categories', 'tags', 'featuredMedia']));
    }

    private function revision(Request $request, int $id): PostRevision
    {
        $revision = PostRevision::query()->with('post')->find($id);

        if (! $revision || ! $revision->post) {
            throw ApiException::notFound();
        }

        $this->authorize($request, 'update', $revision->post);

        return $revision;
    }
}
