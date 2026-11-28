[← Atrás](../README.md)
[Índice del framework](../../../README.md) | [Irbis\Http](../README.md) | [Request y Response](../README.md)

# Irbis\Http\Types<!-- omit in toc -->

Aqui se detalla los `ObjectTypes` que se utilizan durante el flujo Http.
Implementan traits Ensure*, revisar la documentación de Traits para mayor información.

## Contenido del documento<!-- omit in toc -->

- [enum Method: string](#enum-method-string)
- [enum Status: int](#enum-status-int)
- [final class Headers: array](#final-class-headers-array)
- [final class Uri: string](#final-class-uri-string)

---

## enum Method: string

Enumeración type-safe de los métodos HTTP soportados. 
Permite limitar las opciones de métodos que se pueden utilizar.

```php
case GET = 'GET';
case POST = 'POST';
case PUT = 'PUT';
case PATCH = 'PATCH';
case DELETE = 'DELETE';
case OPTIONS = 'OPTIONS';
case HEAD = 'HEAD';

// obtiene el método HTTP actual desde $_SERVER['REQUEST_METHOD']
public static function fromGlobals(): self;
```

---

## enum Status: int

Enumeración type-safe de códigos de estado HTTP. 
Incluye métodos helper para categorizar respuestas.

```php
// 2xx Success
case OK = 200;
case CREATED = 201;
case ACCEPTED = 202;
case NO_CONTENT = 204;
// ... (otros 2xx)

// 3xx Redirection
case MULTIPLE_CHOICES = 300;
case MOVED_PERMANENTLY = 301;
case FOUND = 302;
// ... (otros 3xx)

// 4xx Client Error
case BAD_REQUEST = 400;
case UNAUTHORIZED = 401;
case FORBIDDEN = 403;
case NOT_FOUND = 404;
// ... (otros 4xx)

// 5xx Server Error
case INTERNAL_SERVER_ERROR = 500;
case NOT_IMPLEMENTED = 501;
case BAD_GATEWAY = 502;
case SERVICE_UNAVAILABLE = 503;

// Verifica si la respuesta es exitosa (200-299)
public function isSuccess(): bool;
// Verifica si hay error de cliente (400-499)
public function isClientError(): bool;
// Verifica si hay error de servidor (500-599)
public function isServerError(): bool;
```

---

## final class Headers: array

Gestión de encabezados HTTP con acceso flexible como array, iterador y contable. 
Normaliza internamente las claves a minúsculas.

**Características:**
- Implementa `ArrayAccess` - Acceso tipo array: `$headers['Content-Type']`
- Implementa `IteratorAggregate` - Iterable: `foreach ($headers as $key => $value)`
- Implementa `Countable` - Contable: `count($headers)`
- Normaliza claves a minúsculas internamente (case-insensitive)
```php
// Obtiene encabezados desde la función nativa getallheaders()
public static function fromGlobals(): self;
// Inicializa con array de encabezados (opcional)
public function __construct(array $headers = []);
// Verifica si una cabecera contiene cierto valor
public function contains(string $header, string $value): bool;
// Recorre los elementos por medio de un callback => ($key, $value)
public function each(callable $callback): void;
// Establece, lee, verifica y elimina encabezados (case-insensitive); set() exige clave no vacía
public function set(string $key, string $value): void;
public function get(string $key): ?string;
public function has(string $key): bool;
public function remove(string $key): void;
```

**Ejemplos:**
```php
use Irbis\Http\Types\Headers;

// Crear con encabezados iniciales
$headers = new Headers([
    'Content-Type' => 'application/json',
    'Accept' => 'application/json'
]);

// ó
$headers = Headers::ensure($headers);

// ArrayAccess - Leer/escribir como array
$headers['Authorization'] = 'Bearer token123';
$ct = $headers['Content-Type'];
if (isset($headers['X-Custom'])) { ... }
unset($headers['X-Custom']);

// Métodos específicos
$headers->contains('Content-Type', 'application/json');  // true

// Iterable
foreach ($headers as $key => $value) {
    echo "$key: $value\n";
}
// ó
$headers->each(function ($key, $value) {
    echo "$key: $value\n";
});

// From globals (desde solicitud HTTP)
$headers = Headers::fromGlobals();
```

---

## final class Uri: string

Representación orientada a objetos de una URI/URL HTTP con parsing y manipulación de componentes.

**Propiedades:**
```php
readonly string $scheme;      // "http" o "https"
readonly string $host;        // "example.com"
readonly int $port;           // 80, 443, 8080, etc
readonly string $path;        // "/api/users"
array $query;                 // ['page' => '1', 'filter' => 'active']
?string $fragment;            // "section-top" o null
```

**Características:**
```php
// Crea una instancia de URI, por medio de parametros
public static function make(
    string $scheme, 
    string $host, 
    ?int $port, 
    string $path, 
    array $query = [], 
    ?string $fragment = null
): self 
// Crea instancia desde variables globales de servidor actual
public static function fromGlobals(): static;
// Retorna el origen (base URL sin path ni query)
// @return string (e.g., "https://example.com:8080")
public function base(): string;
// Convierte Uri a string
// @return string URL completa reconstruida; siempre incluye el puerto, p. ej. ':443'
public function __toString(): string;
```

**Ejemplos:**
```php
use Irbis\Http\Types\Uri;

$uri = new Uri('https://api.example.com/users/123?page=2&sort=name#results');

echo $uri->scheme;           // "https"
echo $uri->host;             // "api.example.com"
echo $uri->port;             // 443
echo $uri->path;             // "/users/123"
echo $uri->query['page'];    // "2"
echo $uri->fragment;         // "results"
echo $uri->base();           // "https://api.example.com"

// Desde solicitud HTTP actual
$uri = Uri::fromGlobals();
echo $uri->path;  // "/admin/dashboard"

// Manipular query string
$uri->query['filter'] = 'active';
echo (string)$uri;  // URL actualizada con nuevo query
```

---