<?php

use App\Enums\Permission;
use App\Enums\SystemRole;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;

/** Не Владелец, но с правом «Сотрудники и права». */
function staffManager(): User
{
    $role = Role::create(['name_tm' => 'Dolandyryjy', 'name_ru' => 'Управляющий', 'is_system' => false]);
    RolePermission::create(['role_id' => $role->id, 'permission' => Permission::Staff->value]);

    return User::factory()->create(['role_id' => $role->id]);
}

/** @return array<string, mixed> */
function staffForm(User $user, array $overrides = []): array
{
    return ['name' => $user->name, 'login' => $user->login, 'role_id' => $user->role_id, ...$overrides];
}

it('заблокированный сотрудник выходит из системы при следующем действии', function () {
    $waiter = staff(SystemRole::Waiter);
    $this->actingAs($waiter)->get(route('waiter.index'))->assertOk();

    $this->actingAs(staff(SystemRole::Owner))->post(route('staff.toggle', $waiter))->assertSessionHasNoErrors();
    $this->actingAs($waiter->fresh());

    $this->get(route('waiter.index'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['login' => __('crm.auth.blocked')]);
    $this->assertGuest();
});

it('Владелец не может сменить себе роль, остальные данные сохраняются', function () {
    $owner = staff(SystemRole::Owner);
    $waiterRole = Role::where('slug', SystemRole::Waiter->value)->value('id');

    $this->actingAs($owner)->put(route('staff.update', $owner), staffForm($owner, ['role_id' => $waiterRole]))
        ->assertSessionHasErrors('role_id');
    expect($owner->fresh()->isOwner())->toBeTrue();

    $this->put(route('staff.update', $owner), staffForm($owner, ['name' => 'Новое имя']))
        ->assertSessionHasNoErrors();
    expect($owner->fresh()->name)->toBe('Новое имя');
});

it('логин без учёта регистра: хранится строчным, вход с заглавной буквы работает', function () {
    $roleId = Role::where('slug', SystemRole::Waiter->value)->value('id');
    $this->actingAs(staff(SystemRole::Owner))->post(route('staff.store'), [
        'name' => 'Мердан', 'login' => ' Merdan ', 'password' => 'secret-pass', 'role_id' => $roleId,
    ])->assertSessionHasNoErrors();

    expect(User::where('login', 'merdan')->exists())->toBeTrue();

    $this->post(route('staff.store'), [
        'name' => 'Двойник', 'login' => 'MERDAN', 'password' => 'secret-pass', 'role_id' => $roleId,
    ])->assertSessionHasErrors('login');

    auth()->logout();
    $this->post(route('login.store'), ['login' => 'Merdan', 'password' => 'secret-pass'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs(User::where('login', 'merdan')->sole());
});

it('сотрудник с правом «Сотрудники» не трогает Владельца и не назначает роль Владельца', function () {
    $manager = staffManager();
    $owner = staff(SystemRole::Owner);
    $waiter = staff(SystemRole::Waiter);
    $ownerRole = Role::where('slug', SystemRole::Owner->value)->value('id');

    $this->actingAs($manager)->put(route('staff.update', $owner), staffForm($owner, ['name' => 'Взлом']));
    $this->post(route('staff.toggle', $owner));
    $this->put(route('staff.update', $waiter), staffForm($waiter, ['role_id' => $ownerRole]));

    expect($owner->fresh())->name->not->toBe('Взлом')->is_active->toBeTrue()
        ->and($waiter->fresh()->isOwner())->toBeFalse();
});
