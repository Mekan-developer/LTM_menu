<?php

use App\Enums\Permission;
use App\Enums\SystemRole;
use App\Models\ActionLog;
use App\Models\Role;

it('в системе есть роли «Курьер» и «Бухгалтер», и их нельзя удалить', function () {
    foreach ([SystemRole::Courier, SystemRole::Accountant] as $role) {
        $model = Role::where('slug', $role->value)->sole();

        expect($model->is_system)->toBeTrue();

        $this->actingAs(staff(SystemRole::Owner))
            ->delete(route('roles.destroy', $model))
            ->assertSessionHasErrors('role');
    }
});

it('бухгалтер по умолчанию видит отчёты и не видит кассу', function () {
    $accountant = staff(SystemRole::Accountant);

    expect($accountant->hasPermission(Permission::Reports))->toBeTrue()
        ->and($accountant->hasPermission(Permission::AreaCashier))->toBeFalse();

    $this->actingAs($accountant)->get(route('home'))->assertRedirect(route('dashboard'));
    $this->get(route('reports.index'))->assertOk();
    $this->get(route('cashier.index'))->assertForbidden();
});

it('курьер после входа попадает на свой экран доставки', function () {
    $this->actingAs(staff(SystemRole::Courier))
        ->get(route('home'))
        ->assertRedirect(route('courier.index'));
});

it('право «Отзывы» по умолчанию у администратора зала, у официанта — нет', function () {
    expect(staff(SystemRole::HallAdmin)->hasPermission(Permission::Reviews))->toBeTrue()
        ->and(staff(SystemRole::Waiter)->hasPermission(Permission::Reviews))->toBeFalse();
});

it('в журнал попадает, какие права роли добавлены и сняты, а сохранение без изменений не пишется', function () {
    $role = Role::where('slug', SystemRole::Waiter->value)->firstOrFail();
    $before = $role->permissionKeys();
    $form = ['name_tm' => $role->name_tm, 'name_ru' => $role->name_ru];
    $this->actingAs(staff(SystemRole::Owner));

    $this->put(route('roles.update', $role), [...$form, 'permissions' => $before])->assertSessionHasNoErrors();
    expect(ActionLog::count())->toBe(0);

    $after = [...array_values(array_diff($before, ['area_waiter'])), 'stop_list'];
    $this->put(route('roles.update', $role), [...$form, 'permissions' => $after])->assertSessionHasNoErrors();

    expect(ActionLog::sole())
        ->action->toBe('role_permissions_changed')
        ->payload->toMatchArray(['role' => $role->localizedName(), 'added' => ['stop_list'], 'removed' => ['area_waiter']]);
});

it('две роли с одним названием завести нельзя', function () {
    $waiter = Role::where('slug', SystemRole::Waiter->value)->firstOrFail();

    $this->actingAs(staff(SystemRole::Owner))->post(route('roles.store'), [
        'name_tm' => 'Uly ofisiant', 'name_ru' => $waiter->name_ru, 'permissions' => ['area_waiter'],
    ])->assertSessionHasErrors('name_ru');

    expect(Role::where('name_tm', 'Uly ofisiant')->exists())->toBeFalse();
});
