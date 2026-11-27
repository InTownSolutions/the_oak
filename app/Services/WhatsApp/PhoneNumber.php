<?php

namespace App\Services\WhatsApp;

class PhoneNumber
{
    public static function normalize(?string $value): ?string
    {
        $value = trim($value ?? '');
        if ($value === '' || ! preg_match('/^\+?[0-9 ()-]+$/', $value)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $value);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (! str_starts_with($value, '+') && preg_match('/^[6-9][0-9]{9}$/', $digits)) {
            $digits = '91'.$digits;
        } elseif (! str_starts_with($value, '+') && ! preg_match('/^91[6-9][0-9]{9}$/', $digits)) {
            return null;
        }

        return preg_match('/^[1-9][0-9]{7,14}$/', $digits) ? $digits : null;
    }
}
