<?php

namespace App\Services;

use App\Enums\SystemRole;
use App\Models\Role;
use App\Models\User;
use App\Repositories\StaffRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Сотрудники и роли (ТЗ 1.3). Один сотрудник = одна роль. */
class StaffService
{
    public function __construct(
        private readonly StaffRepository $staff,
        private readonly ActionLogger $logger,
    ) {}

    /** @param array<string, mixed> $data */
    public function createUser(array $data, User $actor): User
    {
        $this->assertCanAssignRole((int) $data['role_id'], $actor);

        return $this->staff->createUser([
            'name' => $data['name'],
            'login' => $data['login'],
            'password' => $data['password'],
            'pin' => $data['pin'] ?? null,
            'role_id' => $data['role_id'],
            'is_active' => true,
        ]);
    }

    /** @param array<string, mixed> $data */
    public function updateUser(User $user, array $data, User $actor): User
    {
        $this->assertCanEdit($user, $actor);
        $this->assertCanAssignRole((int) $data['role_id'], $actor);

        // Иначе Владелец мог бы снять роль с себя, и в системе не осталось бы Владельца.
        if ($user->id === $actor->id && (int) $data['role_id'] !== $user->role_id) {
            throw ValidationException::withMessages(['role_id' => __('crm.staff.own_role')]);
        }

        $payload = [
            'name' => $data['name'],
            'login' => $data['login'],
            'role_id' => $data['role_id'],
        ];

        if (filled($data['password'] ?? null)) {
            $payload['password'] = $data['password'];
        }

        if (filled($data['pin'] ?? null)) {
            $payload['pin'] = $data['pin'];
            $payload['pin_failed_attempts'] = 0;
            $payload['pin_locked_until'] = null;
        } elseif (! empty($data['clear_pin'])) {
            $payload['pin'] = null;
        }

        return $this->staff->updateUser($user, $payload);
    }

    public function toggleActive(User $user, User $actor): User
    {
        if ($user->id === $actor->id) {
            throw ValidationException::withMessages(['user' => __('crm.staff.cannot_block_self')]);
        }

        $this->assertCanEdit($user, $actor);

        return $this->staff->updateUser($user, ['is_active' => ! $user->is_active]);
    }

    /** @param list<string> $permissions */
    public function createRole(string $nameTm, string $nameRu, array $permissions, User $actor): Role
    {
        return DB::transaction(function () use ($nameTm, $nameRu, $permissions, $actor) {
            $role = $this->staff->createRole(['name_tm' => $nameTm, 'name_ru' => $nameRu, 'is_system' => false]);
            $this->changePermissions($role, $permissions, $actor);

            return $role;
        });
    }

    /** @param list<string> $permissions */
    public function updateRole(Role $role, string $nameTm, string $nameRu, array $permissions, User $actor): Role
    {
        return DB::transaction(function () use ($role, $nameTm, $nameRu, $permissions, $actor) {
            if (! $role->is_system) {
                $role->update(['name_tm' => $nameTm, 'name_ru' => $nameRu]);
            }

            // У роли «Владелец» все права есть всегда и не снимаются.
            if (! $role->isOwner()) {
                $this->changePermissions($role, $permissions, $actor);
            }

            return $role;
        });
    }

    /**
     * В журнал — только если права правда изменились, и что именно: добавлено и снято.
     *
     * @param  list<string>  $permissions
     */
    private function changePermissions(Role $role, array $permissions, User $actor): void
    {
        $before = $role->exists ? $role->permissionKeys() : [];
        $after = array_values(array_unique($permissions));
        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));

        if ($added === [] && $removed === []) {
            return;
        }

        $this->staff->syncPermissions($role, $after);
        $this->logger->log(ActionLogger::ROLE_PERMISSIONS_CHANGED, $role, [
            'role' => $role->localizedName(),
            'added' => $added,
            'removed' => $removed,
        ], $actor);
    }

    /** Роли из ТЗ удалить нельзя; роль с сотрудниками тоже. */
    public function deleteRole(Role $role): void
    {
        if ($role->is_system) {
            throw ValidationException::withMessages(['role' => __('crm.staff.role_system')]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => __('crm.staff.role_has_users')]);
        }

        $role->delete();
    }

    /** Пароль Владельца в интерфейсе меняет только сам Владелец; сбрасывает Исполнитель командой. */
    private function assertCanEdit(User $user, User $actor): void
    {
        if ($user->isOwner() && $user->id !== $actor->id) {
            throw new AuthorizationException(__('crm.staff.owner_protected'));
        }
    }

    private function assertCanAssignRole(int $roleId, User $actor): void
    {
        $role = Role::findOrFail($roleId);

        if ($role->slug === SystemRole::Owner->value && ! $actor->isOwner()) {
            throw new AuthorizationException(__('crm.staff.owner_protected'));
        }
    }
}
