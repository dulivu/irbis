<?php
namespace Irbis\App;
use InvalidArgumentException;
use Irbis\Server;
use Irbis\Common\Interfaces\ServiceInterface;


/**
 * Resuelve servicios registrados por clave
 * Mantiene una sóla instancia por cada clave
 * Auto-registra un servicio si no existe, con ciertas condiciones
 * Hooks: es un servicio nativo del framework, permite acoplar o quitar aplicaciones
 * 
 * Ej, registrar un servicio con un objeto instanciado:
 * Services::register('my_service', new MyService('param1'));
 * Ej. reemplazar un servicio por uno extendido:
 * Services::register('my_service', new MyExtendedService('param1'));
 * Ej, registrar un servicio por nombre, la clase debe tener un constructor vacio
 * Services::register('my_service', MyService::class);
 * 
 * Ej, obtener un servicio registrado:
 * $myService = Services::instance('my_service');
 * Ej, obtener un servicio no registrado:
 * $myService = Services::instance('appname.Directory.Service');
 * este servicio será auto-registrado si se encuentra en una aplicación.
 * la clave se resuelve automáticamente a: '\AppNamespace\Directory\Service'
 */
class Services
{
    private static $instances = [];

    public static function register(string $name, ServiceInterface $klass): void
    {
        self::$instances[$name] = $klass;
    }

    private static function klass(string $name): string
    {
        if (!str_contains($name, '.')) {
            throw new InvalidArgumentException("Format service name '$name' is not valid");
        }

        $server = Server::instance();
        $parts = explode('.', $name);
        $alias = array_shift($parts); // el primer elemento es el alias de la aplicación
        $controller = $server->getController($alias);

        if (!$controller) return '';

        // el resto de elementos son el namespace del servicio separado por puntos
        $namespace = $controller->directory->namespace('php').'\\'.implode('\\', $parts);

        if (!class_exists($namespace)) return '';

        return $namespace;
    }

    public static function instance(string $name, bool $throw_if_not_found = true): ?ServiceInterface
    {
        if (isset(self::$instances[$name]))
            return self::$instances[$name];

        if (!$klass = self::klass($name)) {
            if ($throw_if_not_found) {
                throw new InvalidArgumentException("Service '$name' not found");
            }
            return null;
        }

        // auto-registra el servicio de encontrarlo
        self::register($name, new $klass());
        return self::$instances[$name];
    }
}