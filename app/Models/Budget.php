<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** "Presupuesto – tratamiento largo" of a patient kept by one doctor. */
#[Fillable(['patient_id', 'doctor_id', 'status', 'closed_at', 'closed_by', 'created_by'])]
class Budget extends Model
{
    public const OPEN = 'open';

    public const CLOSED = 'closed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /**
     * Totals in cents (no floating point): lines, valid abonos and the balance.
     *
     * @return array{subtotal: int, paid: int, balance: int}
     */
    public function totalsInCents(): array
    {
        $subtotal = $this->items->sum(fn (BudgetItem $item) => $item->quantity * self::cents($item->unit_price));
        $paid = $this->payments->whereNull('voided_at')->sum(fn (BudgetPayment $payment) => self::cents($payment->amount));

        return ['subtotal' => $subtotal, 'paid' => $paid, 'balance' => $subtotal - $paid];
    }

    public static function cents(string|int|float $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * @return BelongsTo<Doctor, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /**
     * @return HasMany<BudgetItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BudgetItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<BudgetPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(BudgetPayment::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
