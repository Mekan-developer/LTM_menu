<?php

namespace App\Http\Controllers\Api;

use App\Enums\GuestEventType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SendCodeRequest;
use App\Http\Requests\Api\VerifyCodeRequest;
use App\Services\GuestService;
use App\Services\PhoneVerificationService;
use App\Services\StaffNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Вход клиента в приложении: SMS-код → токен. Паролей нет. */
class AuthController extends Controller
{
    public function __construct(
        private readonly PhoneVerificationService $verification,
        private readonly GuestService $guests,
        private readonly StaffNotificationService $notifications,
    ) {}

    public function sendCode(SendCodeRequest $request): JsonResponse
    {
        return response()->json(
            $this->verification->send($request->validated('phone'), $request->ip()),
        );
    }

    public function verify(VerifyCodeRequest $request): JsonResponse
    {
        $phone = $request->validated('phone');
        $this->verification->verify($phone, $request->validated('code'));

        [$guest, $token] = DB::transaction(function () use ($request, $phone) {
            $guest = $this->guests->findOrCreateByPhone($phone, $request->validated('name'), 'app');
            $token = $guest->createToken($request->validated('device_name') ?? 'app');

            return [$guest, $token->plainTextToken];
        });

        if ($guest->wasRecentlyCreated) {
            $this->notifications->notify(GuestEventType::GuestRegistered, [
                'guest_id' => $guest->id, 'name' => $guest->name, 'phone' => $guest->phone,
            ]);
        }

        return response()->json([
            'token' => $token,
            'guest' => ['name' => $guest->name, 'phone' => $guest->phone, 'address' => $guest->address],
        ]);
    }

    /** Выход: перестаёт действовать токен только этого телефона. */
    public function logout(Request $request): Response
    {
        $request->user('app')->currentAccessToken()->delete();

        return response()->noContent();
    }
}
