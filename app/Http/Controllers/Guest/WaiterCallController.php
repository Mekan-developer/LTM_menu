<?php

namespace App\Http\Controllers\Guest;

use App\Enums\WaiterCallType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guest\WaiterCallRequest;
use App\Repositories\OrderRepository;
use App\Services\WaiterCallService;
use Illuminate\Http\Response;

/** Кнопка «Позвать официанта» на странице заказа гостя. */
class WaiterCallController extends Controller
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly WaiterCallService $calls,
    ) {}

    public function store(WaiterCallRequest $request, string $publicToken): Response
    {
        $order = $this->orders->findByPublicToken($publicToken);
        abort_if($order === null, 404);

        $this->calls->call($order, $request->enum('type', WaiterCallType::class), $request->validated('comment'));

        return response()->noContent();
    }
}
