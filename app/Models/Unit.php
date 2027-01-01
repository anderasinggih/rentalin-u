<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable(['branch_id', 'name', 'daily_rate', 'half_day_rate', 'status'])]
class Unit extends Model
{
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Urutkan unit dari seri/tarif terkecil ke terbesar (mis. XR -> 11 -> 12 -> 13 -> 14 -> 15 -> Pro Max),
     * lalu natural sort berdasarkan nama (#1, #2, ..., #10).
     *
     * @param  Collection<int, self>  $units
     * @return Collection<int, self>
     */
    public static function sortForDisplay(Collection $units, bool $groupByBranch = true): Collection
    {
        return $units->sort(function (self $a, self $b) use ($groupByBranch): int {
            if ($groupByBranch && $a->branch_id !== $b->branch_id) {
                return $a->branch_id <=> $b->branch_id;
            }

            $cmp = self::modelRank($a) <=> self::modelRank($b);
            if ($cmp !== 0) {
                return $cmp;
            }

            $cmp = strnatcasecmp($a->name, $b->name);

            return $cmp !== 0 ? $cmp : ($a->id <=> $b->id);
        })->values();
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private static function modelRank(self $unit): array
    {
        $low = strtolower($unit->name);

        // Deteksi seri iPhone / model angka (SE=9, X/XR/XS=10, 11..99)
        $series = 999;
        if (preg_match('/\biphone\s*se\b|\bse\b/', $low)) {
            $series = 9;
        } elseif (preg_match('/\b(?:iphone\s*)?(xr|xs|x)\b/', $low, $m)) {
            $series = 10;
        } elseif (preg_match('/\b(?:iphone\s*)?(\d{1,2})\b/', $low, $m)) {
            $series = (int) $m[1];
        }

        // Sub-varian dalam seri yang sama: mini < standar < plus < air < pro < pro max
        $variant = 2;
        if (str_contains($low, 'xr')) {
            $variant = 1;
        } elseif (str_contains($low, 'xs max')) {
            $variant = 5;
        } elseif (str_contains($low, 'xs')) {
            $variant = 3;
        } elseif (str_contains($low, 'mini')) {
            $variant = 1;
        } elseif (str_contains($low, 'pro max')) {
            $variant = 5;
        } elseif (str_contains($low, 'pro')) {
            $variant = 4;
        } elseif (str_contains($low, 'plus') || str_contains($low, 'air')) {
            $variant = 3;
        }

        // Kapasitas storage jika tertulis di nama (64GB < 128GB < 256GB < 512GB < 1TB)
        $storage = 0;
        if (preg_match('/(\d+)\s*tb\b/', $low, $m)) {
            $storage = (int) $m[1] * 1024;
        } elseif (preg_match('/(\d+)\s*gb\b/', $low, $m)) {
            $storage = (int) $m[1];
        }

        return [$series, $variant, $storage, (int) $unit->daily_rate];
    }
}
