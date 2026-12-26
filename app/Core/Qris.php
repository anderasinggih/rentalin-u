<?php

namespace App\Core;

use InvalidArgumentException;

/**
 * Konversi QRIS statis (EMV QR, tag 01 = "11") menjadi QRIS dinamis (tag 01 = "12")
 * dengan nominal (tag 54) dan CRC16 baru (tag 63).
 */
class Qris
{
    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);

        for ($i = 0; $i < $len; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($j = 0; $j < 8; $j++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /** @return array<int, array{0: string, 1: string}> */
    public static function parse(string $payload): array
    {
        $items = [];
        $pos = 0;
        $total = strlen($payload);

        while ($pos < $total) {
            if ($pos + 4 > $total) {
                throw new InvalidArgumentException('Format QRIS tidak valid.');
            }

            $tag = substr($payload, $pos, 2);
            $lenStr = substr($payload, $pos + 2, 2);

            if (! ctype_digit($tag) || ! ctype_digit($lenStr)) {
                throw new InvalidArgumentException('Format QRIS tidak valid.');
            }

            $len = (int) $lenStr;
            if ($pos + 4 + $len > $total) {
                throw new InvalidArgumentException('Format QRIS tidak valid.');
            }

            $items[] = [$tag, substr($payload, $pos + 4, $len)];
            $pos += 4 + $len;
        }

        return $items;
    }

    public static function isValid(string $payload): bool
    {
        $payload = trim($payload);

        if (! str_starts_with($payload, '000201') || strlen($payload) < 20) {
            return false;
        }

        try {
            $items = self::parse($payload);
        } catch (InvalidArgumentException) {
            return false;
        }

        $last = end($items);
        if ($last === false || $last[0] !== '63' || strlen($last[1]) !== 4) {
            return false;
        }

        return strtoupper($last[1]) === self::crc16(substr($payload, 0, -4));
    }

    public static function merchantName(string $payload): ?string
    {
        try {
            foreach (self::parse(trim($payload)) as [$tag, $value]) {
                if ($tag === '59') {
                    return $value;
                }
            }
        } catch (InvalidArgumentException) {
            return null;
        }

        return null;
    }

    public static function toDynamic(string $staticPayload, int $amount): string
    {
        $staticPayload = trim($staticPayload);

        if (! self::isValid($staticPayload)) {
            throw new InvalidArgumentException('Kode QRIS statis tidak valid.');
        }
        if ($amount < 1) {
            throw new InvalidArgumentException('Nominal harus lebih dari 0.');
        }

        $out = [];
        $amountInserted = false;

        foreach (self::parse($staticPayload) as [$tag, $value]) {
            if ($tag === '63' || $tag === '54') {
                continue;
            }
            if ($tag === '01') {
                $value = '12';
            }

            $out[] = [$tag, $value];

            if ($tag === '53') {
                $out[] = ['54', (string) $amount];
                $amountInserted = true;
            }
        }

        if (! $amountInserted) {
            $index = null;
            foreach ($out as $i => $item) {
                if ($item[0] === '58') {
                    $index = $i;
                    break;
                }
            }

            $new = ['54', (string) $amount];
            if ($index === null) {
                $out[] = $new;
            } else {
                array_splice($out, $index, 0, [$new]);
            }
        }

        $body = '';
        foreach ($out as [$tag, $value]) {
            $body .= $tag.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
        }
        $body .= '6304';

        return $body.self::crc16($body);
    }
}
