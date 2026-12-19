<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformAuditLaravel;

use Closure;
use InvalidArgumentException;

final readonly class AuditPolicy
{
    public array $fields;

    /** @param array<string, string> $fields Eloquent attribute keys mapped to stable audit field names. */
    public function __construct(array $fields = [], public array $masks = [], public array $normalizers = [], public array $excluded = [])
    {
        foreach ($fields as $attribute => $field) {
            if (! is_string($attribute) || ! preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]*\z/', $attribute)
                || ! is_string($field) || ! preg_match('/\A[a-zA-Z_][a-zA-Z0-9_.-]*\z/', $field)) {
                throw new InvalidArgumentException('platform-audit-laravel::errors.invalid_field');
            }
        }

        if (count(array_unique($fields)) !== count($fields)) {
            throw new InvalidArgumentException('platform-audit-laravel::errors.duplicate_field');
        }

        foreach ($masks as $field => $mask) {
            if (! in_array($field, $fields, true) || $mask !== true) {
                throw new InvalidArgumentException('platform-audit-laravel::errors.invalid_mask');
            }
        }

        foreach ($normalizers as $field => $normalizer) {
            if (! in_array($field, $fields, true) || ! $normalizer instanceof Closure) {
                throw new InvalidArgumentException('platform-audit-laravel::errors.invalid_normalizer');
            }
        }

        foreach ($excluded as $attribute) {
            if (! is_string($attribute) || ! array_key_exists($attribute, $fields)) {
                throw new InvalidArgumentException('platform-audit-laravel::errors.invalid_exclusion');
            }
        }

        $this->fields = $fields;
    }
}
