<?php

namespace App\Services;

use App\Enums\GuestEventType;
use App\Jobs\SendSms;
use App\Models\PhoneVerificationCode;
use App\Repositories\PhoneVerificationRepository;
use App\Services\Sms\SmsGateway;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Проверка телефона клиента кодом из SMS (ТЗ 3.2). Лимиты защищают от перебора кода
 * и от массовой рассылки: каждая SMS стоит денег, а оператор может заблокировать SIM.
 */
class PhoneVerificationService
{
    public function __construct(
        private readonly PhoneVerificationRepository $codes,
        private readonly SmsGateway $gateway,
        private readonly StaffNotificationService $notifications,
    ) {}

    /**
     * Отправить новый код. Прежний код этого номера перестаёт действовать.
     *
     * @param  string  $phone  нормализованный +993XXXXXXXX
     * @return array{resend_in: int, expires_in: int}
     */
    public function send(string $phone, ?string $ip): array
    {
        $config = config('sms.code');

        // Замок на номер: два одновременных запроса не отправят две SMS.
        $sent = Cache::lock("sms-code:{$phone}", 10)->get(function () use ($phone, $ip, $config) {
            $this->assertCanSend($phone, $ip, $config);

            $code = str_pad((string) random_int(0, 10 ** $config['length'] - 1), $config['length'], '0', STR_PAD_LEFT);
            $expiresAt = CarbonImmutable::now()->addMinutes($config['ttl_minutes']);

            $record = $this->codes->create([
                'phone' => $phone,
                'code_hash' => $this->hash($phone, $code),
                // Без шлюза код сразу виден сотруднику — не дожидаясь очереди.
                'undelivered_code' => $this->gateway->deliversToPhone() ? null : $code,
                'expires_at' => $expiresAt,
                'ip' => $ip,
            ]);

            // Самого кода в уведомлении нет: он только в «Настройках».
            if (! $this->gateway->deliversToPhone()) {
                $this->notifications->notify(GuestEventType::SmsCodeWaiting, ['phone' => $phone]);
            }

            SendSms::dispatch($record->id, $code, $phone, __('crm.app.sms_code', ['code' => $code]), $expiresAt);

            return true;
        });

        if ($sent === false) {
            $this->tooMany($config['resend_seconds'], 'crm.app.code_wait');
        }

        return ['resend_in' => $config['resend_seconds'], 'expires_in' => $config['ttl_minutes'] * 60];
    }

    /** Проверить код: подходит только последний, один раз и с ограниченным числом попыток. */
    public function verify(string $phone, string $code): void
    {
        // Исключение — после транзакции: неудачная попытка должна сохраниться.
        $valid = DB::transaction(function () use ($phone, $code) {
            $record = $this->codes->latestForLocked($phone);

            if ($record === null || $record->used_at !== null || $record->expires_at->isPast()
                || $record->attempts >= config('sms.code.max_attempts')) {
                return false;
            }

            $matches = hash_equals($record->code_hash, $this->hash($phone, $code));
            $record->update([
                'attempts' => $record->attempts + 1,
                'used_at' => $matches ? now() : null,
                ...($matches ? ['undelivered_code' => null] : []),
            ]);

            return $matches;
        });

        if (! $valid) {
            throw ValidationException::withMessages(['code' => __('crm.app.code_invalid')]);
        }
    }

    /**
     * Для «Настроек»: подключён ли шлюз и какие коды клиентам нужно передать вручную.
     *
     * @return array{gateway_ready: bool, codes: list<array{id: int, phone: string, code: string, expires_at: string}>}
     */
    public function staffOverview(): array
    {
        $codes = $this->codes->undeliveredActive((int) config('sms.code.max_attempts'));

        return [
            'gateway_ready' => $this->gateway->deliversToPhone(),
            'codes' => array_values($codes->map(fn (PhoneVerificationCode $c) => [
                'id' => $c->id,
                'phone' => $c->phone,
                'code' => (string) $c->undelivered_code,
                'expires_at' => $c->expires_at->toIso8601String(),
            ])->all()),
        ];
    }

    /** @param array<string, int> $config */
    private function assertCanSend(string $phone, ?string $ip, array $config): void
    {
        $last = $this->codes->latestFor($phone)?->created_at;
        $this->assertPassed($last, $config['resend_seconds'], 'crm.app.code_wait');

        $this->assertPassed(
            $this->codes->limitReachedSince($config['daily_per_phone'], now()->subDay(), 'phone', $phone),
            86400, 'crm.app.code_daily_limit',
        );

        if ($ip !== null) {
            $this->assertPassed(
                $this->codes->limitReachedSince($config['hourly_per_ip'], now()->subHour(), 'ip', $ip),
                3600, 'crm.app.code_busy',
            );
        }

        $this->assertPassed(
            $this->codes->limitReachedSince($config['hourly_total'], now()->subHour()),
            3600, 'crm.app.code_busy',
        );
    }

    /** С момента $since должно пройти $seconds, иначе 429. */
    private function assertPassed(?CarbonInterface $since, int $seconds, string $message): void
    {
        if ($since === null) {
            return;
        }

        $left = (int) ceil(now()->diffInSeconds($since->copy()->addSeconds($seconds), false));

        if ($left > 0) {
            $this->tooMany($left, $message);
        }
    }

    private function tooMany(int $retryAfter, string $message): never
    {
        throw new TooManyRequestsHttpException($retryAfter, __($message, ['seconds' => $retryAfter]));
    }

    private function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', "{$phone}|{$code}", (string) config('app.key'));
    }
}
