<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformAuditLaravel;

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Throwable;
use VnrLabs\Beehive\PlatformContracts\FieldValue;

/** @internal Operation-local candidate snapshots. */
final class EntityAttributes
{
    /** @return array<string, mixed> */
    public function capture(Model $model, AuditPolicy $policy): array
    {
        $attributes = $model->getAttributes();
        $selected = [];
        foreach ($policy->fields as $attribute => $field) {
            if (in_array($attribute, $policy->excluded, true) || $this->sensitive($attribute) || $this->sensitive($field)) {
                continue;
            }

            if (! array_key_exists($attribute, $attributes)) {
                if ($model->isRelation($attribute)) {
                    throw new InvalidArgumentException('platform-audit-laravel::errors.relationship_field');
                }

                continue;
            }

            try {
                $value = $model->getAttributeValue($attribute);
                $normalizer = $policy->normalizers[$field] ?? null;
                if ($normalizer !== null) {
                    $value = $normalizer($value);
                }

                $selected[$field] = FieldValue::present($this->normalize($value))->value;
            } catch (Throwable $failure) {
                if (! isset($policy->masks[$field])) {
                    throw $failure;
                }

                throw new InvalidArgumentException('platform-audit-laravel::errors.invalid_value');
            }
        }

        return $selected;
    }

    private function sensitive(string $key): bool
    {
        return preg_match('/password|passwd|credential|token|secret|hash|api[_.-]?key|private[_.-]?key/i', $key) === 1;
    }

    private function normalize(mixed $value, int $depth = 0): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if (is_array($value)) {
            if ($depth >= 100) {
                throw new InvalidArgumentException('platform-audit-laravel::errors.invalid_value');
            }
            if (! array_is_list($value)) {
                $value = array_filter($value, fn (int|string $key): bool => ! is_string($key) || ! $this->sensitive($key), ARRAY_FILTER_USE_KEY);
                ksort($value, SORT_STRING);
                if (count($value) > 1 && array_is_list($value)) {
                    $value = array_reverse($value, preserve_keys: true);
                }
            }

            foreach ($value as $key => $item) {
                $value[$key] = $this->normalize($item, $depth + 1);
            }
        }

        return $value;
    }
}
