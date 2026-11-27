<?php
namespace Irbis\Common\Traits;
use InvalidArgumentException;
use BackedEnum;


trait EnsureType
{
    abstract protected static function ensureType(mixed $value): bool;

    public static function ensure(mixed $value): static
    {
        if ($value instanceof static) {
            return $value;
        }

        if (static::ensureType($value)) {
            if (is_subclass_of(static::class, BackedEnum::class)) {
                return static::from($value);
            }
            
            return new static($value);
        }

        throw new InvalidArgumentException('Invalid value type: ' . gettype($value));
    }
}