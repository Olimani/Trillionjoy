<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Server-side checks for the customer and delivery details. The same rules run in assets/checkout.js;
 * tests/fixtures/validation-cases.json is checked against both so they cannot drift apart.
 * Returns cleaned values plus an error code per field (required, too_short, too_long, invalid).
 */
final class Validator
{
    public const STATES = ['Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River', 'Delta',
        'Ebonyi', 'Edo', 'Ekiti', 'Enugu', 'Federal Capital Territory (Abuja)', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano',
        'Katsina', 'Kebbi', 'Kogi', 'Kwara', 'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau',
        'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara'];

    // Letters (any language) with their accent marks, single spaces, hyphens or apostrophes between them.
    // Letters (any language, with accent marks). Between parts: one space, hyphen or apostrophe, or a full stop
    // optionally followed by a space or hyphen (initials and titles: "Ada O. Okafor", "Dr. Ada", "J.R.R. Tolkien").
    // A name may end with a full stop ("Okafor Jr."). The same rule is in assets/checkout.js.
    public const NAME_RE = "/^\\p{L}\\p{M}*(?:(?:\\.[ \\-]?|[ '\\-])?\\p{L}\\p{M}*)*\\.?$/u";
    public const EMAIL_RE = "/^[A-Za-z0-9!#$%&'*+\\/=?^_`{|}~-]+(?:\\.[A-Za-z0-9!#$%&'*+\\/=?^_`{|}~-]+)*@(?:[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?\\.)+[A-Za-z]{2,}$/";
    private const SPACES = '[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]';

    /** Removes control and invisible formatting characters (bidi overrides, zero-width), keeping newlines if asked. */
    public static function stripInvisible(string $v, bool $keepNewlines = false): string
    {
        if ($keepNewlines) {
            $v = str_replace(["\r\n", "\r"], "\n", $v);
            $v = preg_replace('/(?!\n)[\p{Cc}\p{Cf}]/u', '', $v) ?? '';
            return preg_replace("/\n{3,}/", "\n\n", $v) ?? '';
        }
        return preg_replace('/[\p{Cf}]|(?![\t\n\r])\p{Cc}/u', '', $v) ?? '';
    }

    /** Trim and collapse every run of white space to one space (matches clean() in checkout.js). */
    public static function clean(string $v): string
    {
        $v = self::stripInvisible($v);
        $v = preg_replace('/' . self::SPACES . '+/u', ' ', $v) ?? '';
        return trim($v, ' ');
    }

    public static function normaliseName(string $v): string
    {
        if (class_exists(\Normalizer::class)) {
            $n = \Normalizer::normalize($v, \Normalizer::FORM_C);
            if (is_string($n)) { $v = $n; }
        }
        $v = self::clean($v);
        $v = preg_replace("/[\x{2018}\x{2019}\x{02BC}]/u", "'", $v) ?? '';
        return preg_replace('/[\x{2010}\x{2011}]/u', '-', $v) ?? '';
    }

    public static function nameError(string $raw): ?string
    {
        $v = self::normaliseName($raw);
        if ($v === '') { return 'required'; }
        if (mb_strlen($v) > 80) { return 'too_long'; }
        if (!preg_match(self::NAME_RE, $v)) { return 'invalid'; }
        if (preg_match_all('/\p{L}/u', $v) < 2) { return 'too_short'; }
        return null;
    }

    /** Nigerian mobile (0803…, +234 803…, 234803…) or an international number starting with + / 00. E.164 or null. */
    public static function normalisePhone(string $v): ?string
    {
        if (strlen($v) > 40) { return null; }
        $s = preg_replace('/[\s().\-]/', '', $v) ?? '';
        if (str_starts_with($s, '00')) { $s = '+' . substr($s, 2); }
        if (preg_match('/^(?:\+?234|0)([789][01]\d{8})$/', $s, $m)) { return '+234' . $m[1]; }
        if (str_starts_with($s, '+234')) { return null; }
        if (preg_match('/^\+[1-9]\d{7,14}$/', $s)) { return $s; }
        return null;
    }

    public static function normaliseEmail(string $v): string
    {
        return strtolower(self::clean($v));
    }

    public static function emailError(string $raw): ?string
    {
        $v = self::normaliseEmail($raw);
        if ($v === '') { return 'required'; }
        if (strlen($v) > 254 || !preg_match(self::EMAIL_RE, $v) || filter_var($v, FILTER_VALIDATE_EMAIL) === false) { return 'invalid'; }
        return null;
    }

    /**
     * @param array<string,mixed> $customer  {full_name, email, phone}
     * @param array<string,mixed> $delivery  {state, city_lga, address, instructions}
     * @return array{values: array<string,string|null>, errors: array<string,string>}
     */
    public static function validate(array $customer, array $delivery): array
    {
        $errors = [];
        $values = [];
        $get = static fn (array $a, string $k): ?string => !array_key_exists($k, $a) || $a[$k] === null ? '' : (is_string($a[$k]) ? $a[$k] : null);

        // name
        $name = $get($customer, 'full_name');
        if ($name === null) { $errors['name'] = 'invalid'; } elseif (($e = self::nameError($name)) !== null) { $errors['name'] = $e; }
        $values['name'] = $name === null ? '' : self::normaliseName($name);

        // email
        $email = $get($customer, 'email');
        if ($email === null) { $errors['email'] = 'invalid'; } elseif (($e = self::emailError($email)) !== null) { $errors['email'] = $e; }
        $values['email'] = $email === null ? '' : self::normaliseEmail($email);

        // phone
        $phone = $get($customer, 'phone');
        $e164 = $phone === null ? null : self::normalisePhone($phone);
        if ($phone !== null && self::clean($phone) === '') { $errors['phone'] = 'required'; }
        elseif ($e164 === null) { $errors['phone'] = 'invalid'; }
        $values['phone'] = $e164 ?? '';

        // state
        $state = $get($delivery, 'state');
        if ($state === null || $state === '') { $errors['state'] = $state === '' ? 'required' : 'invalid'; }
        elseif (!in_array($state, self::STATES, true)) { $errors['state'] = 'invalid'; }
        $values['state'] = $state ?? '';

        // city / LGA
        $city = $get($delivery, 'city_lga');
        $c = $city === null ? null : self::clean($city);
        if ($c === null) { $errors['city'] = 'invalid'; }
        elseif ($c === '') { $errors['city'] = 'required'; }
        elseif (mb_strlen($c) < 2) { $errors['city'] = 'too_short'; }
        elseif (mb_strlen($c) > 80) { $errors['city'] = 'too_long'; }
        elseif (!preg_match('/[A-Za-z]/', $c)) { $errors['city'] = 'invalid'; }
        $values['city'] = $c ?? '';

        // address
        $addr = $get($delivery, 'address');
        $a = $addr === null ? null : self::clean($addr);
        if ($a === null) { $errors['address'] = 'invalid'; }
        elseif ($a === '') { $errors['address'] = 'required'; }
        elseif (mb_strlen($a) < 10 || !preg_match('/[A-Za-z]/', $a)) { $errors['address'] = 'too_short'; }
        elseif (mb_strlen($a) > 300) { $errors['address'] = 'too_long'; }
        $values['address'] = $a ?? '';

        // instructions (optional)
        $notes = $get($delivery, 'instructions');
        $n = $notes === null ? null : trim(self::stripInvisible($notes, true));
        if ($n === null) { $errors['notes'] = 'invalid'; }
        elseif (mb_strlen($n) > 500) { $errors['notes'] = 'too_long'; }
        $values['notes'] = ($n === null || $n === '') ? null : $n;

        return ['values' => $values, 'errors' => $errors];
    }
}
