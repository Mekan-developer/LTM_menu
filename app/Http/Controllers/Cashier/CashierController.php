<?php

namespace App\Http\Controllers\Cashier;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cashier\CancelPaymentRequest;
use App\Http\Requests\Cashier\PayRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\PaymentResource;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Repositories\DeliveryRepository;
use App\Repositories\GuestRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Services\BonusService;
use App\Services\CashierService;
use App\Services\DeliveryService;
use App\Services\ReviewService;
use App\Services\SettingsService;
use App\Support\Money;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashierController extends Controller
{
    public function __construct(
        private readonly CashierService $cashier,
        private readonly OrderRepository $orders,
        private readonly PaymentRepository $payments,
        private readonly SettingsService $settings,
        private readonly ReviewService $reviews,
        private readonly DeliveryRepository $deliveries,
        private readonly DeliveryService $deliveryService,
        private readonly BonusService $bonuses,
        private readonly GuestRepository $guests,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $queue = $this->orders->activeForCashier();
        // Счёт берём только из очереди: оплаченный другим кассиром или чужой (доставка)
        // не открывается с панелью оплаты. Выбранный счёт пропал — не подменяем его другим столом.
        $requested = $request->integer('order');
        $selectedId = $requested ? ($queue->contains('id', $requested) ? $requested : null) : $queue->first()?->id;
        $selected = $selectedId ? Order::find($selectedId) : null;

        return Inertia::render('Cashier/Index', [
            'queue' => OrderResource::collection($queue),
            'selected' => $selected ? new OrderResource($this->orders->loadForScreen($selected)) : null,
            'selectedGone' => $requested > 0 && $selected === null,
            'summary' => fn () => $this->cashier->daySummary(),
            'recent' => fn () => PaymentResource::collection($this->payments->recentForCashier()),
            // Наличные, которые курьеры должны сдать (ТЗ 2.6).
            'couriers' => fn () => $this->deliveries->cashOnCouriers()->map(fn ($r) => [
                'id' => (int) $r->courier_id, 'name' => $r->name, 'amount' => (int) $r->amount, 'orders' => (int) $r->orders,
            ])->values(),
            'rules' => [
                'discount_limit_k' => $this->cashier->discountLimit(),
                'can_discount' => $user->hasPermission(Permission::DiscountUpToK) || $user->hasPermission(Permission::DiscountUnlimited),
                'can_discount_unlimited' => $user->hasPermission(Permission::DiscountUnlimited),
                'can_cancel' => $user->hasPermission(Permission::CancelPayment),
                'bonus' => $this->bonuses->rules(),
            ],
        ]);
    }

    /** Гость по телефону: имя и бонусный баланс — кассир видит, сколько можно списать. */
    public function guest(Request $request): JsonResponse
    {
        $phone = Phone::normalize($request->string('phone')->value());
        $guest = $phone ? $this->guests->findByPhone($phone) : null;

        return response()->json($guest ? ['name' => $guest->name, 'balance' => $guest->bonus_balance] : null);
    }

    /** Курьер сдал наличные за доставку — кассир отмечает (ТЗ 2.6). */
    public function receiveCash(Request $request, User $user): RedirectResponse
    {
        $amount = $this->deliveryService->receiveCash($user, $request->user());

        // Деньги уже принял другой кассир или курьер всё сдал — не пишем «принято 0».
        if ($amount === 0) {
            return back()->with('error', __('crm.cashier.nothing_to_receive'));
        }

        return back()->with('success', __('crm.delivery.cash_received', ['sum' => Money::format($amount)]));
    }

    public function pay(PayRequest $request, Order $order): RedirectResponse
    {
        $payment = $this->cashier->pay($order, $request->payData(), $request->user());

        return redirect()
            ->route('cashier.index', ['paid' => $payment->id])
            ->with('success', __('crm.cashier.paid'));
    }

    public function cancel(CancelPaymentRequest $request, Payment $payment): RedirectResponse
    {
        $this->cashier->cancel($payment, $request->string('reason')->value(), $request->user());

        return back()->with('success', __('crm.cashier.cancelled'));
    }

    /** Счёт/чек 80 мм — печать через браузер. */
    public function receipt(Order $order): Response
    {
        return Inertia::render('Cashier/Receipt', [
            'order' => new OrderResource($this->orders->loadForScreen($order)),
            'restaurant' => $this->settings->get('restaurant_name'),
            // QR на чеке ведёт на оценку: пока нет push/SMS, это основной способ попросить отзыв.
            'reviewUrl' => $this->reviews->pendingUrl($order->loadMissing('review')),
        ]);
    }
}
