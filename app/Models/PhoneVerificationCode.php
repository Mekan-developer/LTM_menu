<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * SMS-код входа клиента. Строки нужны и для лимитов на отправку, поэтому живут ещё двое суток.
 * undelivered_code заполнен, только пока SMS не ушла: без него код нигде не хранится открытым.
 */
class PhoneVerificationCode extends Model
{
    use MassPrunable;

    protected $fillable = ['phone', 'code_hash', 'undelivered_code', 'attempts', 'expires_at', 'used_at', 'ip'];

    protected $hidden = ['code_hash', 'undelivered_code'];

    protected $attributes = ['attempts' => 0];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'undelivered_code' => 'encrypted',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(2));
    }
}
