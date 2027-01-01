<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'invoice_token', 'branch_id', 'unit_id', 'voucher_id', 'created_by',
    'customer_name', 'customer_phone', 'pickup_at', 'return_at',
    'daily_rate', 'half_day_rate', 'subtotal', 'discount_amount', 'dp_amount', 'total_amount', 'status', 'raw_text',
    'payment_status', 'payment_requested_at', 'paid_at', 'approved_by',
])]
class Booking extends Model
{
    protected function casts(): array
    {
        return [
            'pickup_at' => 'datetime',
            'return_at' => 'datetime',
            'payment_requested_at' => 'datetime',
            'paid_at' => 'datetime',
            'dp_amount' => 'integer',
        ];
    }

    public function remainingAmount(): int
    {
        return max(0, (int) $this->total_amount - (int) $this->dp_amount);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function moneyNotes(): HasMany
    {
        return $this->hasMany(MoneyNote::class);
    }

    public function invoiceNumber(): string
    {
        return 'INV-'.$this->created_at?->format('Y').'-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function publicInvoiceUrl(): string
    {
        return route('invoice.public', $this->invoice_token);
    }

    public function waShareUrl(): string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->customer_phone);
        if ($digits !== '') {
            if (str_starts_with($digits, '0')) {
                $digits = '62'.substr($digits, 1);
            } elseif (! str_starts_with($digits, '62')) {
                $digits = '62'.$digits;
            }
        }

        $branchName = $this->branch?->name ?? '';
        $unitName = $this->unit?->name ?? '-';
        $total = 'Rp '.number_format($this->total_amount, 0, ',', '.');
        $dp = (int) $this->dp_amount;
        $remaining = $this->remainingAmount();

        $lines = [
            "Halo {$this->customer_name}, berikut invoice penyewaan Rentalin ({$branchName}):",
            "No. Invoice: {$this->invoiceNumber()}",
            "Unit: {$unitName}",
            'Ambil: '.$this->pickup_at->format('d M Y, H:i'),
            'Kembali: '.$this->return_at->format('d M Y, H:i'),
            "Total Sewa: {$total}",
        ];

        if ($dp > 0) {
            $lines[] = 'Sudah DP: Rp '.number_format($dp, 0, ',', '.');
            $lines[] = 'Kurang Bayar: Rp '.number_format($remaining, 0, ',', '.');
        }

        $lines[] = '';
        $lines[] = 'Lihat & cetak invoice: '.$this->publicInvoiceUrl();

        $text = implode("\n", $lines);

        return $digits !== ''
            ? "https://wa.me/{$digits}?text=".rawurlencode($text)
            : 'https://wa.me/?text='.rawurlencode($text);
    }
}
