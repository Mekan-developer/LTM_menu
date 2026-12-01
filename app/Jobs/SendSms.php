<?php

namespace App\Jobs;

use App\Enums\GuestEventType;
use App\Repositories\PhoneVerificationRepository;
use App\Services\Sms\SmsGateway;
use App\Services\StaffNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * SMS с кодом входа уходит из очереди: клиент не ждёт телефон-шлюз. Зашифрована — внутри код.
 * Если отправить не удалось, код показывается сотруднику; удалась повторная попытка — снова скрывается.
 */
class SendSms implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $codeId,
        public readonly string $code,
        public readonly string $phone,
        public readonly string $text,
        public readonly CarbonImmutable $expiresAt,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 15];
    }

    public function handle(
        SmsGateway $gateway,
        PhoneVerificationRepository $codes,
        StaffNotificationService $notifications,
    ): void {
        $left = (int) now()->diffInSeconds($this->expiresAt, false);

        if ($left <= 0) {
            return; // код уже просрочен — слать нечего
        }

        try {
            $gateway->send($this->phone, $this->text, $left);
        } catch (Throwable $e) {
            // Уведомление — один раз, а не после каждой повторной попытки.
            if ($codes->setUndelivered($this->codeId, $this->code)) {
                $notifications->notify(GuestEventType::SmsCodeWaiting, ['phone' => $this->phone]);
            }

            throw $e;
        }

        if ($gateway->deliversToPhone()) {
            $codes->setUndelivered($this->codeId, null);
        }
    }
}
