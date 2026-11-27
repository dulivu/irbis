<?php
namespace Irbis\Common\Traits;


trait EnsureAssoc
{
    use EnsureType;

    protected static function ensureType(mixed $value): bool
    {
        if (is_array($value) && !count($value)) {
            return true;
        }
        return is_assoc($value);
    }
}