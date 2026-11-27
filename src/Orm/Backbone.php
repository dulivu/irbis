<?php
namespace Irbis\Orm;
use ReflectionClass;
use Closure;
use Irbis\Server;
use Irbis\App\Controller;
use Irbis\Orm\Model\Method as ModelMethod;
use Irbis\Orm\Model\Property as ModelProperty;
use Irbis\Common\Exceptions\OrmException;
use Irbis\Common\Interfaces\JoinInterface;


/**
 * Controla la estructura central del modelo cargando la definición
 * de propiedades y métodos de cada aplicación registrada en el servidor
 */
class Backbone
{
    private static array $instances = [];

    private array $properties = [];
    private array $methods = [];
    private array $joins = []; // Join objects para delegación de modelos

    private function __construct (public readonly string $name)
    {
        Server::instance()->walkControllers([$this, 'build']);

        // validar que se hayan cargado propiedades de los modelos
        if (!$this->properties) {
            throw new OrmException("Could not load skeleton for model '$name'");
        }

        // ordenar las propiedades por su secuencia
        uasort($this->properties, function ($a, $b) {
            return $a->sequence <=> $b->sequence;
        });
    }

    public static function instance (string $name)
    {
        if (!isset(self::$instances[$name])) {
            self::$instances[$name] = new self($name);
        }
        return self::$instances[$name];
    }

    // Se ejecuta por cada modelo de cada controlador registrado en el servidor
    public function build (Controller $controller): void
    {
        // buscar una clase declarada con el nombre del modelo dentro del controlador
        $skeleton = $controller->directory->namespace('php')."Models\\{$this->name}";

        if (!class_exists($skeleton)) return;

        // crea una reflección de la clase
        $reflection = new ReflectionClass(new $skeleton());

        // obtiene todos los datos de la clase
        $object = $reflection->newInstance();
        $attributes = $reflection->getAttributes();
        $properties = $reflection->getProperties();
        $methods = $reflection->getMethods();

        foreach($attributes as $attr) { $this->setJoins($attr); }
        foreach($properties as $prop) { $this->setProperties($prop); }
        foreach($methods as $method) { $this->setMethods($method, $object); }
    }

    //* JOINS
    // Permiten mantener una relación 1 a 1 con otro modelo
    // haciendo que se comporten como uno sólo, al crear, leer o actualizar.

    private function setJoins($attr): void
    {
        $i = $attr->newInstance();
        if ($i instanceof JoinInterface) {
            $this->joins[] = $i;
            $p = $i->buildJoinProperty();
            $this->properties[$p->name] = $p;
        }
    }

    public function getJoins(): array
    {
        return array_map(fn($join) => $join->buildJoinArray(), $this->joins);
    }

    //* PROPERTIES
    // Cada propiedad debe tener atributos que definan su comportamiento
    // El primer atributo define la columna SQL y el resto son eventos personalizados

    private function setProperties($prop): void
    {
        $attrs = $prop->getAttributes();
        $def = array_shift($attrs);
        $def = $def?->newInstance();

        if ($def instanceof ModelProperty) {
            $key = $prop->getName();
            $def->applyProperty($key);

            // el resto de atributos deben ser eventos
            foreach($attrs as $ev) {
                $def->on($ev->newInstance());
            }

            $this->properties[$key] = $def;
        }
    }

    public function hasProperty (string $key): bool
    {
        return isset($this->properties[$key]);
    }

    public function getProperty (string $key): ?ModelProperty
    {
        return $this->properties[$key] ?? null;
    }

    public function getProperties(): array
    {
        return $this->properties;
    }

    //* METHODS
    // Los métodos se clonan para evitar que se altere el stack de closures
    // ya que en cada ejecución el stack va bajando y se vuelve a llamar

    private function setMethods($method, $object): void
    {
        // NOTE: se puede usar el constructor al momento de crear el modelo
        // $method->getName() == '__construct' ó $method->isConstructor()

        if (
            $method->isPublic() && 
            !$method->isStatic() && 
            !$method->isConstructor()
        ) {
            $key = $method->getName();
            $this->methods[$key] ??= new ModelMethod($key);
            $this->methods[$key]->stack([$object, $key]);
        }
    }

    public function hasMethod (string $key): bool
    {
        return isset($this->methods[$key]);
    }

    public function getMethod (string $key): ?ModelMethod
    {
        if ($this->hasMethod($key))
            return clone $this->methods[$key];
        return null;
    }
}