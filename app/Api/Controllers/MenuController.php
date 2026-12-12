<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiException;
use App\Api\Resources\MenuResource;
use App\Api\Support\ListQuery;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\Tag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MenuController extends ApiController
{
    private const TYPES = ['custom', 'post', 'page', 'category', 'tag'];

    private const MAX_DEPTH = 3;

    public function index(Request $request): AnonymousResourceCollection
    {
        $list = ListQuery::make($request, [
            'location' => ['nullable', 'string', 'max:60'],
            'locale' => ['nullable', 'string', $this->localeRule()],
        ]);
        $list->includes([]);
        $list->fieldsFor(MenuResource::class);
        $query = Menu::query()->with('items');

        foreach (['location', 'locale'] as $column) {
            if (is_string($value = $request->query($column)) && $value !== '') {
                $query->where($column, $value);
            }
        }

        $list->sort($query, ['name', 'id'], 'name');

        return MenuResource::collection($query->paginate($list->perPage(50))->withQueryString());
    }

    public function show(int $menu): MenuResource
    {
        return new MenuResource(Menu::query()->with('items')->find($menu) ?? throw ApiException::notFound());
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize($request, 'create', Menu::class);
        $data = $request->validate($this->rules(true));
        $items = $this->normalize($data['items'] ?? []);
        $menu = DB::transaction(function () use ($data, $items) {
            $menu = Menu::query()->create(['name' => $data['name'], 'location' => $data['location'] ?? null, 'locale' => $data['locale'] ?? $this->defaultLocale()]);
            $this->saveItems($menu, $items);

            return $menu;
        });

        return $this->created(new MenuResource($menu->fresh('items')), url('/api/v1/menus/'.$menu->id));
    }

    public function update(Request $request, int $menu): MenuResource
    {
        $record = Menu::query()->find($menu) ?? throw ApiException::notFound();
        $this->authorize($request, 'update', $record);
        $data = $request->validate($this->rules(false));
        $items = array_key_exists('items', $data) ? $this->normalize($data['items'] ?? []) : null;

        DB::transaction(function () use ($record, $data, $items) {
            $record->fill(array_intersect_key($data, array_flip(['name', 'location', 'locale'])))->save();

            if ($items !== null) {
                $record->items()->delete();
                $this->saveItems($record, $items);
            }
        });

        return new MenuResource($record->fresh('items'));
    }

    public function destroy(Request $request, int $menu): \Illuminate\Http\Response
    {
        $record = Menu::query()->find($menu) ?? throw ApiException::notFound();
        $this->authorize($request, 'delete', $record);
        DB::transaction(function () use ($record) {
            $record->items()->delete();
            $record->delete();
        });

        return $this->noContent();
    }

    private function rules(bool $creating): array
    {
        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'location' => ['sometimes', 'nullable', 'string', 'max:60'],
            'locale' => ['sometimes', 'string', $this->localeRule()],
            'items' => ['sometimes', 'nullable', 'array', 'max:500'],
        ];
    }

    private function normalize(array $items, string $path = 'items', int $depth = 1): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw ValidationException::withMessages([$path => __('api.validation.menu_depth', ['max' => self::MAX_DEPTH])]);
        }

        $clean = [];

        foreach (array_values($items) as $index => $item) {
            $key = "{$path}.{$index}";

            if (! is_array($item)) {
                throw ValidationException::withMessages([$key => __('api.validation.menu_item')]);
            }

            $type = $item['type'] ?? 'custom';
            $label = $item['label'] ?? null;
            $url = $item['url'] ?? null;
            $target = $item['target_id'] ?? null;

            if (! in_array($type, self::TYPES, true)) {
                throw ValidationException::withMessages(["{$key}.type" => __('api.validation.unknown_values', ['values' => (string) (is_scalar($type) ? $type : ''), 'allowed' => implode(', ', self::TYPES)])]);
            }

            if ($label !== null && (! is_string($label) || mb_strlen($label) > 190)) {
                throw ValidationException::withMessages(["{$key}.label" => __('api.validation.menu_item')]);
            }

            if ($type === 'custom') {
                if (! is_string($url) || mb_strlen($url) > 2048 || preg_match('/^(https?:\/\/|\/|#|mailto:|tel:)/i', $url) !== 1) {
                    throw ValidationException::withMessages(["{$key}.url" => __('api.validation.menu_url')]);
                }

                $target = null;
            } else {
                if (! is_int($target) || ! $this->targetExists($type, $target)) {
                    throw ValidationException::withMessages(["{$key}.target_id" => __('api.validation.menu_target')]);
                }

                $url = null;
            }

            $children = $item['children'] ?? [];

            if (! is_array($children)) {
                throw ValidationException::withMessages(["{$key}.children" => __('api.validation.menu_item')]);
            }

            $clean[] = [
                'type' => $type,
                'target_id' => $target,
                'label' => $label,
                'url' => $url,
                'open_new_tab' => filter_var($item['open_new_tab'] ?? false, FILTER_VALIDATE_BOOL),
                'children' => $this->normalize($children, "{$key}.children", $depth + 1),
            ];
        }

        return $clean;
    }

    private function targetExists(string $type, int $id): bool
    {
        return match ($type) {
            'post', 'page' => Post::query()->ofType($type)->whereKey($id)->exists(),
            'category' => Category::query()->whereKey($id)->exists(),
            'tag' => Tag::query()->whereKey($id)->exists(),
            default => false,
        };
    }

    private function saveItems(Menu $menu, array $items, ?int $parent = null): void
    {
        foreach ($items as $sort => $item) {
            $created = MenuItem::query()->create([
                'menu_id' => $menu->id,
                'parent_id' => $parent,
                'sort' => $sort,
                'type' => $item['type'],
                'target_id' => $item['target_id'],
                'label' => $item['label'],
                'url' => $item['url'],
                'open_new_tab' => $item['open_new_tab'],
            ]);
            $this->saveItems($menu, $item['children'], $created->id);
        }
    }
}
