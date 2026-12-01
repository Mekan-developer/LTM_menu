<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreOrderRequest;
use App\Http\Resources\ClientOrderResource;
use App\Models\Order;
use App\Repositories\DeliveryRepository;
use App\Services\DeliveryService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/** Заказы клиента из приложения: оформить, посмотреть, отменить. Только свои. */
class OrderController extends Controller
{
    public function __construct(
        private readonly DeliveryService $service,
        private readonly DeliveryRepository $deliveries,
        private readonly SettingsService $settings,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ClientOrderResource::collection($this->deliveries->ordersOfGuest($request->user('app')));
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        if (! $this->settings->get('online_delivery')) {
            throw ValidationException::withMessages(['order' => __('crm.delivery.online_off')]);
        }

        [$order, $created] = $this->service->createFromApp($request->validated(), $request->user('app'));

        return ClientOrderResource::make($order->load(['items', 'delivery.courier:id,name']))
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }

    public function show(Request $request, string $publicToken): ClientOrderResource
    {
        return ClientOrderResource::make($this->find($request, $publicToken));
    }

    public function cancel(Request $request, string $publicToken): ClientOrderResource
    {
        $order = $this->find($request, $publicToken);
        $this->service->cancelByGuest($order->delivery->setRelation('order', $order));

        return ClientOrderResource::make($this->find($request, $publicToken));
    }

    private function find(Request $request, string $publicToken): Order
    {
        $order = $this->deliveries->orderOfGuest($request->user('app'), $publicToken);
        abort_if($order === null, 404);

        return $order;
    }
}
