<?php

namespace App\Http\Controllers\Staff;

use App\Enums\AdminSection;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ReadNotificationsRequest;
use App\Services\StaffNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Колокольчик в шапке: лента и отметка «прочитано». */
class NotificationController extends Controller
{
    public function __construct(private readonly StaffNotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->notifications->feed($request->user()));
    }

    public function read(ReadNotificationsRequest $request): JsonResponse
    {
        $this->notifications->markRead(
            $request->user(),
            $request->validated('id'),
            $request->enum('section', AdminSection::class),
        );

        return response()->json($this->notifications->feed($request->user()));
    }
}
