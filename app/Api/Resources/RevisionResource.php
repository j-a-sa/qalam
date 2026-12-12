<?php

declare(strict_types=1);

namespace App\Api\Resources;

use App\Models\PostAutosave;
use Illuminate\Http\Request;

final class RevisionResource extends ApiResource
{
    protected function resourceName(): string
    {
        return $this->resource instanceof PostAutosave ? 'autosave' : 'revision';
    }

    protected function payload(Request $request): array
    {
        $record = $this->resource;
        $listing = $request->attributes->get('api.listing') === true;

        return [
            'id' => $record->id,
            'post_id' => $record->post_id,
            'user_id' => $record->user_id,
            'title' => $record->title,
            'excerpt' => $record->excerpt,
            'content' => $this->when(! $listing, fn () => $record->content),
            'based_on' => $this->when($record instanceof PostAutosave, fn () => self::date($record->based_on)),
            'created_at' => self::date($record->created_at),
            'updated_at' => self::date($record->updated_at),
        ];
    }
}
