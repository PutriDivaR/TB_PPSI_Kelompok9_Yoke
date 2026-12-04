<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

class PasswordPolicy
{
    public const MIN_LENGTH = 8;

    public const MAX_LENGTH = 255;

    public const DEFAULT_USER_PASSWORD = 'Waypoint2026';

    public const HELPER_TEXT = 'Minimal 8 karakter, mengandung huruf besar, huruf kecil, dan angka.';

    public static function rule(): Password
    {
        return Password::min(self::MIN_LENGTH)
            ->max(self::MAX_LENGTH)
            ->letters()
            ->mixedCase()
            ->numbers();
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $field = 'password', string $label = 'Kata sandi'): array
    {
        return [
            "{$field}.required" => "{$label} wajib diisi.",
            "{$field}.string" => "{$label} harus berupa teks.",
            "{$field}.min" => "{$label} minimal ".self::MIN_LENGTH.' karakter.',
            "{$field}.max" => "{$label} maksimal ".self::MAX_LENGTH.' karakter.',
            "{$field}.letters" => "{$label} harus mengandung huruf.",
            "{$field}.mixed" => "{$label} harus mengandung kombinasi huruf besar dan huruf kecil.",
            "{$field}.numbers" => "{$label} harus mengandung minimal satu angka.",
            "{$field}.confirmed" => 'Konfirmasi '.mb_strtolower($label).' tidak cocok.',
        ];
    }

    public static function isValid(string $password): bool
    {
        return mb_strlen($password) >= self::MIN_LENGTH
            && mb_strlen($password) <= self::MAX_LENGTH
            && (bool) preg_match('/\pL/u', $password)
            && (bool) preg_match('/(\p{Ll}+.*\p{Lu})|(\p{Lu}+.*\p{Ll})/u', $password)
            && (bool) preg_match('/\pN/u', $password);
    }
}
