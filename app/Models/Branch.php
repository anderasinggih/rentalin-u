<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code', 'name', 'qris_static', 'is_active',
    'pic_name', 'pic_phone', 'monthly_fee', 'billing_status', 'next_billing_at', 'crm_notes',
])]
class Branch extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'next_billing_at' => 'date',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function assignedOwners(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'branch_user');
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function moneyNotes(): HasMany
    {
        return $this->hasMany(MoneyNote::class);
    }

    public function vouchers(): BelongsToMany
    {
        return $this->belongsToMany(Voucher::class, 'branch_voucher');
    }

    public function picWaUrl(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->pic_phone);
        if (! $digits) {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        $due = $this->next_billing_at ? $this->next_billing_at->format('d M Y') : '-';
        $fee = 'Rp '.number_format((int) $this->monthly_fee, 0, ',', '.');
        $text = "Halo {$this->pic_name}, pengingat langganan Rentalin cabang {$this->name} ({$fee}, jatuh tempo {$due}). Terima kasih!";

        return 'https://wa.me/'.$digits.'?text='.urlencode($text);
    }
}
