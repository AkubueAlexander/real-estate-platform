<?php
declare(strict_types=1);

final class Validator
{
    private array $data;
    private array $errors = [];

    public function __construct(array $data) { $this->data = $data; }

    public static function make(array $data): self { return new self($data); }

    public function required(string $field, ?string $label = null): self
    {
        $label = $label ?? ucfirst(str_replace('_', ' ', $field));
        $val = $this->data[$field] ?? null;
        if ($val === null || (is_string($val) && trim($val) === '')) {
            $this->errors[$field][] = "{$label} is required.";
        }
        return $this;
    }

    public function email(string $field): self
    {
        $val = $this->data[$field] ?? '';
        if ($val !== '' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field][] = 'Please enter a valid email address.';
        }
        return $this;
    }

    public function min(string $field, int $len): self
    {
        $val = (string)($this->data[$field] ?? '');
        if (strlen($val) > 0 && strlen($val) < $len) {
            $this->errors[$field][] = ucfirst($field) . " must be at least {$len} characters.";
        }
        return $this;
    }

    public function max(string $field, int $len): self
    {
        $val = (string)($this->data[$field] ?? '');
        if (strlen($val) > $len) {
            $this->errors[$field][] = ucfirst($field) . " must not exceed {$len} characters.";
        }
        return $this;
    }

    public function numeric(string $field): self
    {
        $val = $this->data[$field] ?? null;
        if ($val !== null && $val !== '' && !is_numeric($val)) {
            $this->errors[$field][] = ucfirst($field) . ' must be a number.';
        }
        return $this;
    }

    public function in(string $field, array $allowed): self
    {
        $val = $this->data[$field] ?? null;
        if ($val !== null && $val !== '' && !in_array($val, $allowed, true)) {
            $this->errors[$field][] = 'Invalid value for ' . str_replace('_', ' ', $field) . '.';
        }
        return $this;
    }

    public function matches(string $field, string $otherField, string $label = 'Fields'): self
    {
        if (($this->data[$field] ?? null) !== ($this->data[$otherField] ?? null)) {
            $this->errors[$field][] = "{$label} do not match.";
        }
        return $this;
    }

    public function phone(string $field): self
    {
        $val = $this->data[$field] ?? '';
        if ($val !== '' && !preg_match('/^\+?[0-9]{10,15}$/', preg_replace('/[\s-]/', '', $val))) {
            $this->errors[$field][] = 'Please enter a valid phone number.';
        }
        return $this;
    }

    public function fails(): bool { return !empty($this->errors); }
    public function passes(): bool { return empty($this->errors); }
    public function errors(): array { return $this->errors; }
    public function firstError(): ?string
    {
        foreach ($this->errors as $fieldErrors) return $fieldErrors[0];
        return null;
    }
}
