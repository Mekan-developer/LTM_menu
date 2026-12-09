<?php

use App\Enums\SystemRole;
use App\Models\DishPhoto;
use App\Models\PhoneVerificationCode;
use App\Models\User;
use App\Services\BackupService;
use App\Services\OrderLifecycleService;
use App\Services\StaffNotificationService;
use App\Support\DishPhotoImage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
| Пароль Владельца сбрасывает Исполнитель (ТЗ 1.3):
| php artisan crm:owner-password owner
*/
Artisan::command('crm:owner-password {login} {password?}', function (string $login, ?string $password = null) {
    $user = User::query()->where('login', $login)->first();

    if ($user === null || ! $user->isOwner()) {
        $this->error('Владелец с таким логином не найден.');

        return 1;
    }

    $password ??= Str::password(12, symbols: false);
    $user->forceFill([
        'password' => $password,
        'is_active' => true,
    ])->save();

    $this->info("Новый пароль владельца {$login}: {$password}");

    return 0;
})->purpose('Сбросить пароль Владельца');

Artisan::command('crm:roles', function () {
    $this->table(['slug', 'RU'], collect(SystemRole::cases())->map(fn ($r) => [$r->value, $r->nameRu()]));
})->purpose('Показать системные роли');

/*
| Резервная копия базы (ТЗ 3.1): php artisan crm:backup
| Каждый день в BACKUP_AT (по умолчанию 03:00 по Ашхабаду), хранятся BACKUP_KEEP (14) последних.
| Расписание выполняет сервис scheduler (php artisan schedule:work).
*/
Artisan::command('crm:backup {--list : Показать копии и не создавать новую}', function (BackupService $backups) {
    if ($this->option('list')) {
        $this->table(['Файл', 'Размер, МБ', 'Создан'], array_map(fn ($f) => [
            $f['name'], number_format($f['size'] / 1048576, 2), $f['created_at']->format('d.m.Y H:i'),
        ], $backups->files()));

        return 0;
    }

    try {
        $path = $backups->run();
    } catch (Throwable $e) {
        Log::error('Резервная копия не создана: '.$e->getMessage());
        $this->error('Резервная копия не создана: '.$e->getMessage());

        return 1;
    }

    $this->info('Резервная копия: '.$path);

    return 0;
})->purpose('Резервная копия базы данных');

Schedule::command('crm:backup')
    ->dailyAt((string) config('restaurant.backup.at'))
    ->withoutOverlapping()
    ->onFailure(fn () => Log::error('Плановая резервная копия завершилась с ошибкой'));

/*
| Корзина заказов: пролежавшие дольше restaurant.trash_days удаляются окончательно.
| php artisan crm:orders-purge — то же самое вручную.
*/
Artisan::command('crm:orders-purge', function (OrderLifecycleService $orders) {
    $this->info('Удалено из корзины окончательно: '.$orders->purgeExpired());

    return 0;
})->purpose('Окончательно удалить старые заказы из корзины');

/*
| Превью 400×400 для фото блюд, загруженных до появления превью: php artisan crm:dish-thumbs
| Делается один раз после обновления; повторный запуск пропускает фото, у которых превью уже есть.
*/
Artisan::command('crm:dish-thumbs', function () {
    $made = 0;
    $failed = 0;

    DishPhoto::query()->whereNotNull('path')->whereNull('thumb_path')->lazyById()
        ->each(function (DishPhoto $photo) use (&$made, &$failed) {
            $disk = Storage::disk('public');
            $image = $disk->exists((string) $photo->path) ? DishPhotoImage::fromString((string) $disk->get((string) $photo->path)) : null;

            if ($image === null) {
                $this->warn("Фото #{$photo->id} ({$photo->path}) не прочитано — пропущено.");
                $failed++;

                return;
            }

            $thumb = preg_replace('/\.webp$/', '', (string) $photo->path).'-thumb.webp';
            $disk->put($thumb, $image->thumbnail());
            $photo->update(['thumb_path' => $thumb]);
            $made++;
        });

    $this->info("Превью сделано: {$made}, пропущено: {$failed}.");

    return 0;
})->purpose('Сделать превью 400×400 для старых фото блюд');

// Старые SMS-коды входа в приложение (лимиты отправки считаются не дольше суток).
Schedule::command('model:prune', ['--model' => [PhoneVerificationCode::class]])->daily();

// Уведомления сотрудникам старше месяца больше не нужны.
Schedule::call(fn (StaffNotificationService $notifications) => $notifications->prune())
    ->name('prune-staff-notifications')
    ->daily();

Schedule::command('crm:orders-purge')
    ->dailyAt('04:00')
    ->withoutOverlapping()
    ->onFailure(fn () => Log::error('Очистка корзины заказов завершилась с ошибкой'));
