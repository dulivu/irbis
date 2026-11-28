[← Atrás](../README.md)
[Índice del framework](../../../README.md) | [Irbis\Http](../README.md) | [Constraints](../Constraints/README.md)

# Irbis\Http\Routing<!-- omit in toc -->

Clases para la gestión de solicitudes Http.

## Contenido del documento<!-- omit in toc -->

- [class Route](#class-route)
- [final class Action](#final-class-action)
- [class Router](#class-router)

---

# class Route

Clase Tipo (`string`). Implementa trait `EnsureString`.

Representa una ruta con soporte para parámetros dinámicos y pattern matching con expresiones regulares. Los parámetros capturados son accesibles mediante getters (immutable).

**Propiedades:**
```php
readonly string $value;      // La ruta como string: "/users/{id:int}"
```

**Métodos públicos:**
```php
// valida si /route/{user} ~ /route/1, donde ~ es equivale a
public function match(string $path): bool;
// devuelve un párametro capturado, si $key es '*', devuelve todos
public function param(string $key): string|array;

// configuración

// agrega un nuevo patrón para la captura de parámetros
public static function pattern(string $key, string $regex);
```

**Patrones Predefinidos:**
```php
'int'    => '[0-9]+'           // Números: 123, 0, 999
'string' => '[^/]+'            // Texto sin /, tipo por defecto utilizado
'all'    => '.*'               // Cualquier cosa: /path/to/file.txt
```

`(:any)` no es un patrón registrado por `Route`. Las capturas se escriben como `{nombre}` con patrones como `int`, `string` o `all`, o mediante un patrón registrado con `Route::pattern()`. Usar `(:any)` puede producir una ruta que no coincide y acabar como 404; esto pertenece a la definición de la aplicación, no a una transformación automática del framework.

**Ejemplos:**
```php
use Irbis\Http\Routing\Route;

// match de rutas
$route = new Route('/users');
$route->match('/users');  // true
$route->match('/users/');  // false

// match de rutas con parámetros
$route = new Route('/users/{id:int}');
$route->match('/users/123');  // true
$route->param('id');  // "123"

// registrar patrón personalizado (UUID)
Route::pattern('uuid', '[0-9a-f\-]{36}');
$route = new Route('/resources/{resource_id:uuid}');
$route->match('/resources/123e4567-e89b-12d3-a456-426614174000');  // true

// parámetro de tipo "all" para capturas ambiciosas
$route = new Route('/static/{file:all}');
$route->match('/static/css/bootstrap.min.css');  // true
$file = new Irbis\Common\FileSystem\File($route->param('file'));
```

---

# final class Action

Clase Tipo (`callback`). Representa una acción ejecutable con condiciones.

Debe responder a una ruta y, si hace falta, a un método HTTP mediante `MethodConstraint`. Es inmutable y puede usarse como `Attribute` en un método de clase.

**Propiedades:**
```php
readonly array $routes;       // [Irbis\Http\Routing\Route]
readonly array $constraints;  // [Irbis\Common\Interfaces\ConstraintInterface]
readonly int $priority;       // mayor valor = se ejecuta primero (default 50)
public ?EmitterInterface $dataEmitter; // emisor asociado a respuestas de datos
public ?EmitterInterface $fileEmitter; // emisor asociado a respuestas con archivo
public ?EmitterInterface $errorEmitter; // emisor asociado a errores
```

Si se definen, `__invoke` asigna el emisor a la `Response`: `file` cuando la acción devuelve un archivo, `data` en otro caso, y `error` cuando no hay ruta o no se cumple un constraint. Un error lanzado dentro de la acción (500) no usa `error`.

```php
#[Action('/reporte', file: StreamEmitter::class)]
final public function reporte($request, $response) {
    $response->file('reportes/reporte.pdf');
    return $response;
}
```

**Características:**
```php
// inicialización manual de un Action
public function __construct (
    string|array $routes,                    // Ruta(s): "/users" o ["/users", "/users/{id:int}"]
    string|array $constraints = [],          // Constraint(s): clase o instancia de ConstraintInterface
    string $dataEmitter = '',                // clase del emisor para datos
    string $fileEmitter = '',                // clase del emisor para archivos
    string $errorEmitter = '',               // clase del emisor para errores
    int $priority = 100                      // Mayor valor se ejecuta al final de la cola
);

// registra un closure ejecutable
public function action(callable $action): self;
// obtiene un route, si es que coíncide con alguno registrado
public function route(string $path): ?Route;
// obtiene un HttpException, si la solicitud no cumple con algún constraint registrado
public function constraint(Request $request): ?HttpException;
// asegura que una variable '$next' termine siendo siempre un 'Response'
public function response(mixed $next, Response $previous): Response
// uso recomendado por la invocación, este internamente hace 
// uso de 'route', 'constraint', 'response' y 'call', validando en el proceso
// si no cumple alguna condición 'Response' transportará el error correspondiente
// importante, esta clase asegura siempre devolver un 'Response' aún cuando
// se lance un error durante la ejecución de 'action', envolvera el error en un 'HttpException(500)'
public function __invoke(Request $request, ?Response $response = null): Response

// @shortcuts: crean un Action con MethodConstraint del método indicado
// parámetros: (string|array $routes, callable $fn, int $priority = 50)
// no se pueden pasar constraints: el método ya define el suyo
public static function get(...$params): Action;     // igual para post, put, patch y delete
```

**Ejemplos:**
```php
use Irbis\Http\Routing\Action;
use Irbis\Http\Request;

// Action simple
$request = Request::fromGlobals();

$action1 = Action::get('/', fn() => 'Pantalla de inicio');
$response = $action1($request);

$response->send();

// Action como atributo, para más detalle ver App\Controller
#[Action('/about')]
public function welcome($request, $respone) {
    return 'Pantalla de bienvenida';
}
```

---

# class Router

Clase orquestadora de Action's, pudiendo agregar, filtrar y ejecutar según prioridad.

**Características:**
```php
// constructor
public function __construct (Request $request, array $queue = [])
// agregar un Action, sólo se agrega si Action->route cumple con el Request
public function add(Action $action): void;
// ordena la cola por prioridad (ascendente); dispatch() lo llama si hace falta
public function sort(): void;
// ejecuta el último Action en la cola, si se vuelve a llamar se ejecuta el siguiente
// si no queda ningún Action, devuelve una Response con HttpException(404)
public function dispatch(): Response;
```

**Ejemplos:**
```php
use Irbis\Http\Routing\Router;
use Irbis\Http\Request;

$request = Request::fromGlobals();

$router = new Router($request);
$router->add(Action::get('/', fn() => 'Pantalla de inicio'));
$router->add(Action::get('/about', fn() => 'Acerca de'));

// si el request es '/', devolvera la pantalla de inicio
// si el request es '/about', devolvera la pantalla acerca de
$router->dispatch();
```

---