<?php
namespace Irbis\Common\Traits;
use Exception;

// las clases singleton preferentemente deben ser finales
// para evitar que se puedan extender y romper el patrón
trait Singleton 
{
    private static ?self $instance = null;

    public static function instance(...$params): self 
    {
        if (!self::$instance instanceof self)
            self::$instance = new self(...$params);
        return self::$instance;
    }

    private function __clone() {}
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }

    public static function exists(): bool
    {
        return self::$instance instanceof self;
    }
}