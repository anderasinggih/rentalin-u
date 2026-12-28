<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code', 'name', 'discount_type', 'discount_value', 'max_discount',
    'min_duration_hours', 'quota', 'used_count', 'starts_at', 'ends_at',
    'apply_all_branches', 'is_active', 'is_multiple',
])]
class Voucher extends Model
{
    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'apply_all_branches' => 'boolean',
            'is_active' => 'boolean',
            'is_multiple' => 'boolean',
        ];
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_voucher');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function appliesToBranch(int $branchId): bool
    {
        if ($this->apply_all_branches) {
            return true;
        }

        return $this->branches->contains('id', $branchId);
    }

    public function valueLabel(): string
    {
        $mult = $this->is_multiple ? ' (kelipatan)' : '';

        if ($this->discount_type === 'fixed') {
            return 'Potongan Rp '.number_format($this->discount_value, 0, ',', '.').$mult;
        }
        if ($this->discount_type === 'percent') {
            $max = $this->max_discount ? ' (maks Rp '.number_format($this->max_discount, 0, ',', '.').$mult.')' : '';

            return "Diskon {$this->discount_value}%{$max}";
        }

        return "Gratis {$this->discount_value} jam{$mult}";
    }

    /**
     * Hitung kelipatan voucher yang berlaku untuk durasi sewa tertentu.
     */
    public function multiplierForHours(int $hours): int
    {
        if (! $this->is_multiple) {
            return 1;
        }

        $base = $this->min_duration_hours ?: 24;
        $step = $this->discount_type === 'free_duration'
            ? $base + (int) $this->discount_value
            : $base;

        return $step > 0 ? max(1, intdiv($hours, $step)) : 1;
    }

    public function calculateDiscount(int $subtotal, int $dailyRate, int $hours): int
    {
        if (! $this->is_active) {
            return 0;
        }
        if ($this->quota !== null && $this->used_count >= $this->quota) {
            return 0;
        }
        if ($this->min_duration_hours && $hours < $this->min_duration_hours) {
            return 0;
        }

        $multiplier = $this->multiplierForHours($hours);

        if ($this->discount_type === 'fixed') {
            return min($subtotal, $multiplier * (int) $this->discount_value);
        }

        if ($this->discount_type === 'percent') {
            $disc = (int) round($subtotal * ($this->discount_value / 100));
            $maxCap = $this->max_discount ? $multiplier * (int) $this->max_discount : null;

            return $maxCap ? min($disc, $maxCap) : $disc;
        }

        $freeHours = min($hours, $multiplier * (int) $this->discount_value);

        return (int) (round((($dailyRate / 24) * $freeHours) / 500) * 500);
    }
}
