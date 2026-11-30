<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Provjera korisničkog unosa na poslužitelju. Skuplja sve pogreške po poljima
 * i baca HttpException::validation s porukama na hrvatskom.
 *
 * Primjer:
 *   $v = new Validator($data);
 *   $title = $v->string('title', 'Naslov', min: 5, max: 200);
 *   $v->throwIfFailed();
 */
final class Validator
{
    private array $errors = [];

    public function __construct(private readonly array $data)
    {
    }

    public function has(string $field): bool
    {
        return array_key_exists($field, $this->data);
    }

    public function string(string $field, string $label, int $min = 0, int $max = 255, bool $required = true, bool $trim = true): ?string
    {
        if (!$this->has($field) || $this->data[$field] === null || $this->data[$field] === '') {
            if ($required) {
                $this->errors[$field] = "Polje „{$label}” je obavezno.";
            }
            return null;
        }
        $value = $this->data[$field];
        if (!is_string($value)) {
            $this->errors[$field] = "Polje „{$label}” mora biti tekst.";
            return null;
        }
        if (!mb_check_encoding($value, 'UTF-8')) {
            $this->errors[$field] = "Polje „{$label}” sadrži neispravne znakove.";
            return null;
        }
        $value = $trim ? trim($value) : $value;
        // uklanjanje kontrolnih znakova osim novog reda i taba
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        $len = mb_strlen($value);
        if ($required && $len === 0) {
            $this->errors[$field] = "Polje „{$label}” je obavezno.";
            return null;
        }
        if ($len < $min) {
            $this->errors[$field] = "Polje „{$label}” mora imati najmanje {$min} znakova.";
            return null;
        }
        if ($len > $max) {
            $this->errors[$field] = "Polje „{$label}” smije imati najviše {$max} znakova.";
            return null;
        }
        return $value;
    }

    public function email(string $field, string $label = 'E-mail'): ?string
    {
        $value = $this->string($field, $label, 3, 190);
        if ($value === null) {
            return null;
        }
        $value = mb_strtolower($value);
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->errors[$field] = 'Unesite ispravnu e-mail adresu.';
            return null;
        }
        return $value;
    }

    public function password(string $field, string $label = 'Lozinka'): ?string
    {
        $value = $this->string($field, $label, 8, 72, trim: false);
        if ($value === null) {
            return null;
        }
        if (!preg_match('/[A-Za-zČĆŽŠĐčćžšđ]/u', $value) || !preg_match('/\d/', $value)) {
            $this->errors[$field] = 'Lozinka mora sadržavati barem jedno slovo i jednu znamenku.';
            return null;
        }
        return $value;
    }

    public function int(string $field, string $label, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX, bool $required = true): ?int
    {
        if (!$this->has($field) || $this->data[$field] === null || $this->data[$field] === '') {
            if ($required) {
                $this->errors[$field] = "Polje „{$label}” je obavezno.";
            }
            return null;
        }
        $value = $this->data[$field];
        if (is_string($value) && preg_match('/^-?\d+$/', $value)) {
            $value = (int) $value;
        }
        if (!is_int($value)) {
            $this->errors[$field] = "Polje „{$label}” mora biti cijeli broj.";
            return null;
        }
        if ($value < $min || $value > $max) {
            $this->errors[$field] = "Polje „{$label}” mora biti između {$min} i {$max}.";
            return null;
        }
        return $value;
    }

    public function float(string $field, string $label, float $min, float $max, bool $required = true): ?float
    {
        if (!$this->has($field) || $this->data[$field] === null || $this->data[$field] === '') {
            if ($required) {
                $this->errors[$field] = "Polje „{$label}” je obavezno.";
            }
            return null;
        }
        $value = $this->data[$field];
        if (is_string($value) && is_numeric($value)) {
            $value = (float) $value;
        }
        if (!is_int($value) && !is_float($value)) {
            $this->errors[$field] = "Polje „{$label}” mora biti broj.";
            return null;
        }
        $value = (float) $value;
        if ($value < $min || $value > $max) {
            $this->errors[$field] = "Polje „{$label}” mora biti između {$min} i {$max}.";
            return null;
        }
        return $value;
    }

    public function bool(string $field, string $label, bool $default = false): bool
    {
        if (!$this->has($field) || $this->data[$field] === null) {
            return $default;
        }
        $value = $this->data[$field];
        if (is_bool($value)) {
            return $value;
        }
        if (in_array($value, [0, 1, '0', '1', 'true', 'false'], true)) {
            return in_array($value, [1, '1', 'true'], true);
        }
        $this->errors[$field] = "Polje „{$label}” mora biti true ili false.";
        return $default;
    }

    /** @param string[] $allowed */
    public function in(string $field, string $label, array $allowed, bool $required = true): ?string
    {
        if (!$this->has($field) || $this->data[$field] === null || $this->data[$field] === '') {
            if ($required) {
                $this->errors[$field] = "Polje „{$label}” je obavezno.";
            }
            return null;
        }
        $value = $this->data[$field];
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            $this->errors[$field] = "Polje „{$label}” ima nedopuštenu vrijednost. Dopušteno: " . implode(', ', $allowed) . '.';
            return null;
        }
        return $value;
    }

    public function addError(string $field, string $message): void
    {
        $this->errors[$field] = $message;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function failed(): bool
    {
        return $this->errors !== [];
    }

    public function throwIfFailed(): void
    {
        if ($this->failed()) {
            throw HttpException::validation($this->errors);
        }
    }

    /** Odbija polja koja nisu predviđena – sprječava npr. slanje "role" pri registraciji. */
    public function onlyAllowed(array $allowedFields): void
    {
        foreach (array_keys($this->data) as $field) {
            if (!in_array($field, $allowedFields, true)) {
                $this->errors[(string) $field] = 'Polje nije dopušteno u ovom zahtjevu.';
            }
        }
    }
}
