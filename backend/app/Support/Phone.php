<?php

namespace App\Support;

class Phone
{
    /** An Egyptian mobile, or a foreign number with its country code. */
    public const RULE = ['required', 'string', 'regex:/^(01[0125]\d{8}|\+\d{8,15})$/'];

    /** Accepts Arabic digits, spaces and +20, and stores Egyptian numbers as 01XXXXXXXXX. */
    public static function normalize(mixed $phone): mixed
    {
        if (!is_string($phone)) {
            return $phone;
        }
        $phone = strtr($phone, array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9)));
        $phone = preg_replace('/[\s\-()]/', '', $phone);

        return preg_replace('/^(\+|00)?20(?=1\d{9}$)/', '0', $phone);
    }
}
