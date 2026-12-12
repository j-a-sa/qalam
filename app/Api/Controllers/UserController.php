<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Abilities;
use App\Api\ApiException;
use App\Api\Resources\UserResource;
use App\Api\Support\ListQuery;
use App\Api\Support\Viewer;
use App\Demo\DemoGuard;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

final class UserController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $list = ListQuery::make($request, ['role' => ['nullable', 'string', 'max:60']]);
        $list->includes([]);
        $list->fieldsFor(UserResource::class);
        $manager = $this->manager($request);
        $query = $manager ? User::query() : $this->authors();

        if ($manager && is_string($role = $request->query('role')) && $role !== '') {
            $query->role($role);
        }

        $list->search($query, $manager ? ['name', 'email', 'slug'] : ['name', 'slug']);
        $list->sort($query, ['name', 'id', 'created_at'], 'name');

        return UserResource::collection($query->paginate($list->perPage())->withQueryString());
    }

    public function show(Request $request, string $user): UserResource
    {
        $viewer = Viewer::token($request);
        $query = $this->manager($request) ? User::query() : $this->authors();
        ctype_digit($user) ? $query->whereKey((int) $user) : $query->where('slug', $user);
        $record = $query->first();

        if (! $record && $viewer && ($viewer->getKey() == $user || $viewer->slug === $user)) {
            $record = $viewer;
        }

        return new UserResource($record ?? throw ApiException::notFound());
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize($request, 'create', User::class);
        $data = $request->validate($this->rules(null));
        $this->guardRoles($request, $data['roles'] ?? null, null);

        $user = DB::transaction(function () use ($data) {
            $user = User::query()->create(array_intersect_key($data, array_flip(['name', 'email', 'password', 'locale', 'slug', 'bio'])));
            $user->syncRoles($data['roles'] ?? ['author']);

            return $user;
        });

        return $this->created(new UserResource($user->fresh()), url('/api/v1/users/'.$user->id));
    }

    public function update(Request $request, int $user): UserResource
    {
        $record = User::query()->find($user) ?? throw ApiException::notFound();
        $this->authorize($request, 'update', $record);
        $data = $request->validate($this->rules($record));
        $this->guardRoles($request, $data['roles'] ?? null, $record);

        DB::transaction(function () use ($record, $data) {
            $record->fill(array_intersect_key($data, array_flip(['name', 'email', 'password', 'locale', 'slug', 'bio'])))->save();

            if (array_key_exists('roles', $data)) {
                $record->syncRoles($data['roles']);
            }
        });

        return new UserResource($record->fresh());
    }

    public function destroy(Request $request, int $user): \Illuminate\Http\Response
    {
        $record = User::query()->find($user) ?? throw ApiException::notFound();
        $this->authorize($request, 'delete', $record);
        $record->delete();

        return $this->noContent();
    }

    private function manager(Request $request): bool
    {
        return Viewer::can($request, Abilities::USERS_READ, 'viewAny', User::class);
    }

    private function authors(): Builder
    {
        return User::query()->whereHas('posts', fn (Builder $q) => $q->published()->where('type', Post::TYPE_POST));
    }

    private function rules(?User $user): array
    {
        $required = $user ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:120'],
            'email' => [$required, 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => [$required, 'string', 'max:200', Password::defaults()],
            'locale' => ['sometimes', 'nullable', 'string', $this->localeRule()],
            'slug' => ['sometimes', 'nullable', 'string', 'max:190'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'roles' => ['sometimes', 'array', 'min:1', 'max:10'],
            'roles.*' => ['string', 'distinct', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ];
    }

    private function guardRoles(Request $request, ?array $roles, ?User $target): void
    {
        if ($roles === null) {
            return;
        }

        $actor = $request->user();
        $grantsAdmin = in_array(DemoGuard::PROTECTED_ROLE, $roles, true);
        $hadAdmin = $target?->hasRole(DemoGuard::PROTECTED_ROLE) ?? false;

        if (($grantsAdmin !== $hadAdmin) && ! DemoGuard::mayGrantAdmin($actor)) {
            throw ApiException::forbidden(__('api.problems.forbidden.admin_role'));
        }

        if ($target !== null && $target->is($actor) && $hadAdmin && ! $grantsAdmin) {
            throw ApiException::forbidden(__('api.problems.forbidden.own_admin'));
        }

        $ids = Role::query()->whereIn('name', $roles)->where('guard_name', 'web')->pluck('id')->map(fn ($id) => (string) $id)->sort()->values()->all();

        if (count($ids) !== count($roles)) {
            throw ApiException::forbidden();
        }

        $allowed = collect(DemoGuard::guardRoles($actor, $target, $ids))->map(fn ($id) => (string) $id)->unique()->sort()->values()->all();

        if ($allowed !== $ids) {
            throw ApiException::forbidden();
        }
    }
}
