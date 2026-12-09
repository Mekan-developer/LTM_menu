<?php

namespace App\Models;

use Database\Factories\GuestFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

/** Гость (ТЗ 2.1): один номер телефона — один гость. В приложении входит по SMS-коду и получает токен. */
class Guest extends Model implements AuthenticatableContract
{
    /** @use HasFactory<GuestFactory> */
    use Authenticatable, HasApiTokens, HasFactory;

    protected $fillable = ['name', 'phone', 'birthday', 'address', 'comment', 'source', 'created_by'];

    protected function casts(): array
    {
        return ['birthday' => 'date', 'bonus_balance' => 'integer'];
    }

    /** Имя-заглушка «Гость» / «Myhman»: гостя завели по одному телефону (касса, приложение). */
    public function hasPlaceholderName(): bool
    {
        return in_array($this->name, [trans('crm.guests.unnamed', [], 'ru'), trans('crm.guests.unnamed', [], 'tk')], true);
    }

    /** @return HasMany<BonusTransaction, $this> */
    public function bonusTransactions(): HasMany
    {
        return $this->hasMany(BonusTransaction::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
