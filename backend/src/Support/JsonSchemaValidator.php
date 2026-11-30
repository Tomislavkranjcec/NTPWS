<?php
declare(strict_types=1);

namespace App\Support;

use stdClass;

/**
 * Validator za podskup JSON Scheme (draft 2020-12) dovoljan za sheme u /schemas:
 * type, properties, required, additionalProperties(false), enum, const,
 * minLength, maxLength, pattern, format(email), minimum, maximum, items, minItems, maxItems.
 *
 * Vraća listu pogrešaka u obliku ["/putanja" => "poruka"]. Prazna lista = valjano.
 */
final class JsonSchemaValidator
{
    private array $errors = [];

    public static function validateFile(mixed $data, string $schemaFile): array
    {
        $schema = json_decode((string) file_get_contents($schemaFile), false, 64, JSON_THROW_ON_ERROR);
        return (new self())->validate($data, $schema);
    }

    public function validate(mixed $data, stdClass $schema): array
    {
        $this->errors = [];
        $this->check($data, $schema, '');
        return $this->errors;
    }

    private function check(mixed $value, stdClass $schema, string $path): void
    {
        $where = $path === '' ? '/' : $path;

        if (isset($schema->type)) {
            $types = (array) $schema->type;
            $ok = false;
            foreach ($types as $type) {
                if ($this->isType($value, $type)) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok) {
                $this->errors[$where] = 'Očekivani tip: ' . implode(' ili ', $types) . '.';
                return;
            }
        }

        if (isset($schema->const) && $value !== $schema->const) {
            $this->errors[$where] = 'Vrijednost mora biti ' . json_encode($schema->const) . '.';
        }

        if (isset($schema->enum) && !in_array($value, $schema->enum, true)) {
            $this->errors[$where] = 'Dopuštene vrijednosti: ' . implode(', ', array_map('json_encode', $schema->enum)) . '.';
        }

        if (is_string($value)) {
            $len = mb_strlen($value);
            if (isset($schema->minLength) && $len < $schema->minLength) {
                $this->errors[$where] = "Najmanje {$schema->minLength} znakova.";
            }
            if (isset($schema->maxLength) && $len > $schema->maxLength) {
                $this->errors[$where] = "Najviše {$schema->maxLength} znakova.";
            }
            if (isset($schema->pattern) && !preg_match('/' . str_replace('/', '\/', $schema->pattern) . '/u', $value)) {
                $this->errors[$where] = 'Vrijednost nije u ispravnom obliku.';
            }
            if (($schema->format ?? null) === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                $this->errors[$where] = 'Neispravna e-mail adresa.';
            }
        }

        if (is_int($value) || is_float($value)) {
            if (isset($schema->minimum) && $value < $schema->minimum) {
                $this->errors[$where] = "Najmanja dopuštena vrijednost je {$schema->minimum}.";
            }
            if (isset($schema->maximum) && $value > $schema->maximum) {
                $this->errors[$where] = "Najveća dopuštena vrijednost je {$schema->maximum}.";
            }
        }

        if (is_array($value)) {
            $count = count($value);
            if (isset($schema->minItems) && $count < $schema->minItems) {
                $this->errors[$where] = "Najmanje {$schema->minItems} elemenata.";
            }
            if (isset($schema->maxItems) && $count > $schema->maxItems) {
                $this->errors[$where] = "Najviše {$schema->maxItems} elemenata.";
            }
            if (isset($schema->items) && $schema->items instanceof stdClass) {
                foreach ($value as $i => $item) {
                    $this->check($item, $schema->items, $path . '/' . $i);
                }
            }
        }

        if ($value instanceof stdClass) {
            $props = get_object_vars($value);
            foreach ((array) ($schema->required ?? []) as $name) {
                if (!array_key_exists($name, $props)) {
                    $this->errors[$path . '/' . $name] = 'Obavezno polje nedostaje.';
                }
            }
            $defined = isset($schema->properties) ? get_object_vars($schema->properties) : [];
            foreach ($props as $name => $propValue) {
                if (isset($defined[$name])) {
                    $this->check($propValue, $defined[$name], $path . '/' . $name);
                } elseif (($schema->additionalProperties ?? true) === false) {
                    $this->errors[$path . '/' . $name] = 'Polje nije dopušteno.';
                }
            }
        }
    }

    private function isType(mixed $value, string $type): bool
    {
        return match ($type) {
            'object'  => $value instanceof stdClass,
            'array'   => is_array($value) && array_is_list($value),
            'string'  => is_string($value),
            'integer' => is_int($value) || (is_float($value) && floor($value) === $value),
            'number'  => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'null'    => $value === null,
            default   => false,
        };
    }
}
