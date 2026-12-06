<?php
declare(strict_types=1);

namespace App\Validators;

use PDO;

final class Validator
{
    /** @var array<int,string> */
    private array $errors = [];

    public function required(array $data, string $field, string $label): self
    {
        if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
            $this->errors[] = "{$label} is required.";
        }
        return $this;
    }

    public function numeric(string $value, string $label, float $min = 0): self
    {
        if (!is_numeric($value) || (float) $value < $min) {
            $this->errors[] = "{$label} must be a number greater than or equal to {$min}.";
        }
        return $this;
    }

    public function email(string $value, string $label): self
    {
        if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->errors[] = "{$label} is not a valid email address.";
        }
        return $this;
    }

    public function regex(string $value, string $pattern, string $label, string $message): self
    {
        if ($value !== '' && !preg_match($pattern, $value)) {
            $this->errors[] = $message ?: "{$label} is invalid.";
        }
        return $this;
    }

    /** @param array<int,string|int> $allowed */
    public function inArray(string $value, array $allowed, string $label): self
    {
        if (!in_array($value, array_map('strval', $allowed), true)) {
            $this->errors[] = "{$label} is invalid.";
        }
        return $this;
    }

    public function date(string $value, string $label, bool $required = true): self
    {
        if ($value === '') {
            if ($required) {
                $this->errors[] = "{$label} is required.";
            }
            return $this;
        }
        $parsed = date_create_from_format('Y-m-d', $value);
        if (!$parsed || $parsed->format('Y-m-d') !== $value) {
            $this->errors[] = "{$label} must be a valid date.";
        }
        return $this;
    }

    public function gstin(string $value, string $label): self
    {
        if ($value !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', strtoupper($value))) {
            $this->errors[] = "{$label} is not a valid GSTIN.";
        }
        return $this;
    }

    public function unique(PDO $pdo, string $table, string $column, string $value, string $label, int $excludeId = 0): self
    {
        if ($value === '') {
            return $this;
        }
        $sql = "SELECT COUNT(*) FROM {$table} WHERE {$column} = ?";
        $params = [$value];
        if ($excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ((int) $stmt->fetchColumn() > 0) {
            $this->errors[] = "{$label} is already in use.";
        }
        return $this;
    }

    public function add(string $message): self
    {
        $this->errors[] = $message;
        return $this;
    }

    /** @return array<int,string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function first(): string
    {
        return $this->errors[0] ?? '';
    }
}
