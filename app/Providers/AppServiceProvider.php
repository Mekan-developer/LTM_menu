<?php

namespace App\Providers;

use App\Models\Attendance;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\Guest;
use App\Models\Hall;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\StockDocument;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\Sms\AndroidSmsGateway;
use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\SmsGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Настройки читаются один раз за запрос.
        $this->app->scoped(SettingsService::class);

        $this->app->bind(SmsGateway::class, fn ($app) => match (config('sms.driver')) {
            'android' => new AndroidSmsGateway(
                config('sms.android.url'),
                config('sms.android.username'),
                config('sms.android.password'),
                config('sms.android.timeout'),
            ),
            'log' => new LogSmsGateway($app->isProduction()),
            default => throw new InvalidArgumentException('Неизвестный SMS_DRIVER: '.config('sms.driver')),
        });
    }

    public function boot(): void
    {
        // migrate:fresh и подобные команды запрещены в продакшене.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        JsonResource::withoutWrapping();
        Vite::prefetch(concurrency: 3);

        Relation::enforceMorphMap([
            'user' => User::class,
            'role' => Role::class,
            'category' => Category::class,
            'dish' => Dish::class,
            'table' => DiningTable::class,
            'order' => Order::class,
            'order_item' => OrderItem::class,
            'payment' => Payment::class,
            'hall' => Hall::class,
            'guest' => Guest::class,
            'booking' => Booking::class,
            'delivery' => Delivery::class,
            'product' => Product::class,
            'stock_document' => StockDocument::class,
            'attendance' => Attendance::class,
            'shift' => Shift::class,
        ]);

        // Любое право из App\Enums\Permission можно проверять через Gate / @can.
        Gate::before(fn (User $user, string $ability) => $user->hasPermission($ability) ? true : null);

        // Вход сотрудников (пароль, PIN, отметка прихода): общий потолок на адрес поверх блокировки
        // конкретной учётной записи — перебор PIN у разных сотрудников подряд упирается в него.
        RateLimiter::for('staff-login', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        // Гость с QR: не больше 10 заказов в минуту с одного адреса.
        RateLimiter::for('guest-orders', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        // Правки заказа — отдельный счётчик на заказ: за общим Wi-Fi у всех гостей один адрес.
        RateLimiter::for('guest-order-edits', fn (Request $request) => Limit::perMinute(20)
            ->by($request->ip().'|'.$request->route('publicToken')));
        RateLimiter::for('guest-calls', fn (Request $request) => Limit::perMinute(6)
            ->by($request->ip().'|'.$request->route('publicToken')));

        // Приложение клиента. У мобильного оператора за одним адресом много людей, поэтому лимиты
        // по IP щедрые, а строгие — по клиенту. Отправку SMS ограничивает PhoneVerificationService.
        RateLimiter::for('app-public', fn (Request $request) => Limit::perMinute(300)->by($request->ip()));
        RateLimiter::for('app-auth', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('app-guest', fn (Request $request) => Limit::perMinute(60)->by($request->user()->getAuthIdentifier()));
        RateLimiter::for('app-orders', fn (Request $request) => Limit::perMinute(5)->by($request->user()->getAuthIdentifier()));
    }
}
