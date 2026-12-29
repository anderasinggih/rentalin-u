<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['identifier', 'display_name', 'phone', 'segment', 'notes', 'updated_by'])]
class CustomerProfile extends Model
{
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function normalizeIdentifier(?string $phone, string $name): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (strlen($digits) >= 8) {
            if (str_starts_with($digits, '0')) {
                $digits = '62'.substr($digits, 1);
            }

            return 'tel:'.$digits;
        }

        return 'name:'.mb_strtolower(trim($name));
    }

    public static function waUrl(?string $phone, string $name): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (! $digits) {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return 'https://wa.me/'.$digits.'?text='.urlencode("Halo {$name}, terima kasih sudah menyewa di Rentalin.");
    }
}
