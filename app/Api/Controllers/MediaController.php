<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiException;
use App\Api\Resources\MediaResource;
use App\Api\Support\ListQuery;
use App\Filament\Resources\Media\MediaResource as MediaLibrary;
use App\Models\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MediaController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize($request, 'viewAny', Media::class);
        $list = ListQuery::make($request, [
            'folder' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::in(['image', 'video', 'audio', 'document'])],
        ]);
        $list->includes([]);
        $list->fieldsFor(MediaResource::class);
        $query = $this->visible($request);

        if (is_string($folder = $request->query('folder')) && $folder !== '') {
            $name = Media::folderName($folder);
            $name === null
                ? $query->whereNull('folder')
                : $query->where(fn (Builder $q) => $q->where('folder', $name)->orWhere('folder', 'like', addcslashes($name, '%_\\').'/%'));
        }

        match ($request->query('type')) {
            'image', 'video', 'audio' => $query->where('mime', 'like', $request->query('type').'/%'),
            'document' => $query->where(fn (Builder $q) => $q->where('mime', 'not like', 'image/%')->where('mime', 'not like', 'video/%')->where('mime', 'not like', 'audio/%')),
            default => null,
        };

        $list->search($query, ['original_name', 'filename']);
        $list->sort($query, ['created_at', 'size', 'original_name', 'id'], '-created_at');

        return MediaResource::collection($query->paginate($list->perPage())->withQueryString());
    }

    public function show(Request $request, int $media): MediaResource
    {
        $this->authorize($request, 'viewAny', Media::class);

        return new MediaResource($this->visible($request)->whereKey($media)->first() ?? throw ApiException::notFound());
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize($request, 'create', Media::class);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.MediaLibrary::MAX_KB],
            'alt' => ['sometimes', 'nullable', $this->translatable()],
            'caption' => ['sometimes', 'nullable', $this->translatable()],
            'folder' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        $file = $request->file('file');

        try {
            $media = app(\App\Contracts\MediaLibrary::class)->store((string) $file->getRealPath(), (string) $file->getClientOriginalName(), [
                'alt' => $this->translations($data['alt'] ?? null, null),
                'caption' => $this->translations($data['caption'] ?? null, null),
                'folder' => $data['folder'] ?? null,
                'uploaded_by' => $request->user()->id,
            ]);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['file' => __('content.media.invalid_type')]);
        }

        return $this->created(new MediaResource($media), url('/api/v1/media/'.$media->id));
    }

    public function update(Request $request, int $media): MediaResource
    {
        $record = Media::query()->find($media) ?? throw ApiException::notFound();
        $this->authorize($request, 'update', $record);
        $data = $request->validate([
            'alt' => ['sometimes', 'nullable', $this->translatable()],
            'caption' => ['sometimes', 'nullable', $this->translatable()],
            'folder' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        foreach (['alt', 'caption'] as $field) {
            if (array_key_exists($field, $data)) {
                $record->{$field} = $this->translations($data[$field], $record->{$field});
            }
        }

        if (array_key_exists('folder', $data)) {
            $record->folder = Media::folderName($data['folder']);
        }

        $record->save();

        return new MediaResource($record->fresh());
    }

    public function move(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'distinct'],
            'folder' => ['present', 'nullable', 'string', 'max:120'],
        ]);
        $records = Media::query()->whereKey($data['ids'])->get();

        if ($records->count() !== count($data['ids'])) {
            throw ApiException::notFound();
        }

        $records->each(fn (Media $media) => $this->authorize($request, 'update', $media));
        $folder = Media::folderName($data['folder']);
        Media::query()->whereKey($records->modelKeys())->update(['folder' => $folder]);

        return response()->json(['data' => ['moved' => $records->count(), 'folder' => $folder]], options: JSON_UNESCAPED_UNICODE);
    }

    public function destroy(Request $request, int $media): \Illuminate\Http\Response
    {
        $record = Media::query()->find($media) ?? throw ApiException::notFound();
        $this->authorize($request, 'delete', $record);
        $record->delete();

        return $this->noContent();
    }

    private function visible(Request $request): Builder
    {
        $user = $request->user();

        return Media::query()->when(! $user->can('media.manage'), fn (Builder $q) => $q->where('uploaded_by', $user->id));
    }

    private function translatable(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            $locales = array_keys((array) config('qalam.locales'));

            if (is_string($value)) {
                return mb_strlen($value) > 1000 ? $fail(__('api.validation.too_long')) : null;
            }

            if (! is_array($value) || array_diff(array_keys($value), $locales) !== [] || collect($value)->contains(fn ($text) => ($text !== null && ! is_string($text)) || mb_strlen((string) $text) > 1000)) {
                $fail(__('api.validation.translatable', ['locales' => implode(', ', $locales)]));
            }
        };
    }

    private function translations(mixed $value, ?array $current): ?array
    {
        if ($value === null) {
            return null;
        }

        $values = is_string($value) ? [$this->defaultLocale() => $value] : (array) $value;
        $merged = array_merge($current ?? [], array_map(fn ($text) => trim(strip_tags((string) $text)), $values));
        $merged = array_filter($merged, fn ($text) => $text !== '');

        return $merged === [] ? null : $merged;
    }
}
