<?php

namespace App\Support;

class PhoneNumber
{
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $phone = trim($phone);
        $phone = str_starts_with($phone, '00') ? '+'.substr($phone, 2) : $phone;
        $digits = preg_replace('/\D+/', '', $phone);

        return $digits === '' ? null : '+'.$digits;
    }
}
