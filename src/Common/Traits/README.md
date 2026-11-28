[← Atrás](../README.md)
[Índice del framework](../../../README.md) | [Irbis\Common](../README.md) | [Interfaces](../Interfaces/README.md)

# Irbis\Common\Traits<!-- omit in toc -->

Colección de traits que implementan patrones de diseño y comportamientos reutilizables.

---

## Contenido<!-- omit in toc -->

- [Introducción](#introducción)
- [trait Singleton](#trait-singleton)
- [trait Events](#trait-events)
- [trait EnsureType](#trait-ensuretype)
  - [trait EnsureString use EnsureType](#trait-ensurestring-use-ensuretype)
  - [trait EnsureInt use EnsureType](#trait-ensureint-use-ensuretype)
  - [trait EnsureArray use EnsureType](#trait-ensurearray-use-ensuretype)
  - [trait EnsureAssoc use EnsureType](#trait-ensureassoc-use-ensuretype)
- [Notas de Implementación](#notas-de-implementación)
  - [Performance](#performance)
  - [Limitaciones Conocidas](#limitaciones-conocidas)

---

# Introducción
Los traits se pueden combinar, y se implementan por medio de `Use` en las clases.

```php
use Irbis\Common\Traits\Singleton;
use Irbis\Common\Traits\Events;

class DatabaseConnection 
{
    use Singleton;
    use Events;
    
    private $connection;
    
    public function connect($host) {
        $this->connection = "Conectado a: $host";
    }
}
```

---

# trait Singleton

Garantiza que una clase tenga una única instancia global.

**Firma**
```php
// devuelve la instacia única del objeto, le pasa los parámetros al constructor
public static function instance(...$params): self;
// valida si una instancia ha sido inicializada en algún momento
public static function exists(): bool;
```

---

# trait Events
Implementa un sistema de eventos permite registrar listeners, disparar eventos y remover listeners con soporte de prioridades. Los listeners pueden acceder al contexto del objeto que dispara el evento.

**Firma**
```php
// Registra un listener para un evento. Los listeners se ejecutan ordenados por prioridad (menor número = mayor prioridad).
public function on(string $event, callable $callback, int $priority = 50): void;
// Dispara un evento, ejecutando todos los listeners registrados en orden de prioridad.
public function fire(string $event, ...$params): void;

public function off(string $event, ?callable $callback = null): void;
```

**Ejemplos**
```php
$emitter = new EventEmitter();

// Registrar listener (prioridad por defecto: 50)
$emitter->on('user.created', function($userName) {
    echo "Bienvenido: $userName\n";
});

// Disparar evento
$emitter->fire('user.created', 'Juan');

// contexto
class NotificationSystem 
{
    use Events;
    
    private $appName = "MiApp";
    
    public function notify() {
        // Registrar con closure que accede a $this
        $this->on('notify.send', function($message) {
            // $this se refiere a la instancia de NotificationSystem
            echo "[{$this->appName}] $message\n";
        });
        
        $this->fire('notify.send', 'Sistema iniciado');
    }
}

$notif = new NotificationSystem();
$notif->notify();
// Output: [MiApp] Sistema iniciado
```

# trait EnsureType
Implementa el método ensure que asegura la instancia del objeto.
Se recomienda en `ObjectType`.

**Firma**
```php
// para implementar la conversion de tipo
abstract protected static function ensureType(mixed $value): bool;
// valida y realiza la conversion de tipo
public static function ensure(mixed $value): static;
```

---

## trait EnsureString use EnsureType
Asegura que el objeto sea de tipo string.
## trait EnsureInt use EnsureType
Asegura que el objeto sea de tipo integer.
## trait EnsureArray use EnsureType
Asegura que el objeto sea de tipo array.
## trait EnsureAssoc use EnsureType
Asegura que el objeto sea de tipo array asociativo.

**Ejemplos**
```php
class StringObject
{
    use EnsureString;

    public function __construct(string $string) {}
}

$string_object = StringObject::ensure('hola'); // StringObject
$new_string_object = StringObject::ensure($string_object); // StringObject
```

---

# Notas de Implementación

## Performance

- **Singleton:** Acceso O(1), sin overhead después de instanciación inicial.
- **Events:** 
  - `on()`: O(n log n) debido a ordenamiento por prioridad
  - `fire()`: O(n) para ejecutar todos los listeners
  - `off()`: O(n) para filtrar y reconstruir array

## Limitaciones Conocidas

- Los traits no pueden tener propiedades static privadas independientes por clase - comparten estado si se heredan
- El contexto de `$this` en Closures requiere usar `call()` (ya manejado en trait Events)
- No hay mecanismo de "dispose" o cleanup para Singletons
