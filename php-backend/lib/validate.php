<?php
// ── YE FILE KYA HAI: Form input checking. Galat field pe 422 error aur
//    {field, message} list banata hai. ────────────────────────────────────
/**
 * Validation — mirrors the express-validator chains in server/src/routes/index.js,
 * including the exact user-facing messages and the 422 payload shape:
 *   { success:false, message:'Please correct the highlighted fields and try again.',
 *     errors:[{ field, message }] }
 */

declare(strict_types=1);

final class Validator
{
    private array $value;
    private array $errors = [];

    public function __construct(array $value)
    {
        $this->value = $value;
    }

    public static function make(): self
    {
        return new self(request_body());
    }

    private function raw(string $field)
    {
        return array_key_exists($field, $this->value) ? $this->value[$field] : null;
    }

    private function text(string $field): string
    {
        $raw = $this->raw($field);
        if (is_array($raw)) {
            return '';
        }
        return trim((string) ($raw ?? ''));
    }

    public function required(string $field, string $message): self
    {
        if ($this->text($field) === '') {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function email(string $field, string $message): self
    {
        $value = $this->text($field);
        if ($value === '') {
            $this->errors[$field] = $message; // express-validator's isEmail rejects ''
            return $this;
        }
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function minLength(string $field, int $min, string $message): self
    {
        $value = $this->text($field);
        if (strlen($value) < $min) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    /** Only validates when a value is present (express's .optional()). */
    public function optionalMax(string $field, int $max, string $message): self
    {
        $value = $this->text($field);
        if ($value !== '' && strlen($value) > $max) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function lengthBetween(string $field, int $min, int $max, string $message): self
    {
        $value = $this->text($field);
        if (strlen($value) < $min || strlen($value) > $max) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        $out = [];
        foreach ($this->errors as $field => $message) {
            $out[] = ['field' => $field, 'message' => $message];
        }
        return $out;
    }

    /** 422 + the shared message, or returns cleanly. */
    public function validate(): void
    {
        if ($this->fails()) {
            fail(422, 'Please correct the highlighted fields and try again.', $this->errors());
        }
    }
}

/** Normalised lowercase email, like express-validator's normalizeEmail(). */
function normalize_email(string $email): string
{
    return strtolower(trim($email));
}
