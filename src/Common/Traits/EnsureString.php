<?php
namespace Irbis\Common\Traits;


trait EnsureString
{
    use EnsureType;

    protected static function ensureType(mixed $value): bool
    {
        return is_string($value);
    }
}