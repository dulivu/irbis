<?php
namespace Irbis\Common\Traits;


trait EnsureArray
{
    use EnsureType;

    protected static function ensureType(mixed $value): bool
    {
        return is_array($value);
    }
}