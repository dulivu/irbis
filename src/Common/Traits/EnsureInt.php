<?php
namespace Irbis\Common\Traits;


trait EnsureInt
{
    use EnsureType;
    
    protected static function ensureType(mixed $value): bool
    {
        return is_int($value) || (is_string($value) && ctype_digit($value));
    }
}