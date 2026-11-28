[← Atrás](../README.md)
[Índice del framework](../../../README.md) | [Irbis\Common](../README.md) | [FileSystem](../FileSystem/README.md)

# Irbis\Common\Tools<!-- omit in toc -->

Herramientas diversas de utilidad y reutilizables. Proporciona funciones auxiliares para manipulación de arreglos, strings, números, encriptación y serialización de datos (JSON, XML).

---

## Contenido<!-- omit in toc -->

- [Constantes](#constantes)
- [Funciones](#funciones)
  - [Funciones de Arreglos](#funciones-de-arreglos)
  - [Funciones de Strings](#funciones-de-strings)
  - [Funciones de Números](#funciones-de-números)
- [Clases](#clases)
  - [class Json](#class-json)
  - [class Xml](#class-xml)
  - [class Curl](#class-curl)
  - [Class Event extends ArrayObject](#class-event-extends-arrayobject)
- [Notas de Implementación](#notas-de-implementación)
  - [Seguridad](#seguridad)
  - [Performance](#performance)
  - [Compatibilidad](#compatibilidad)
- [Requisitos](#requisitos)

---

# Constantes

Se usan guards `if (!defined())` para permitir sobrescritura. Cada constante toma el valor de la variable de entorno con el mismo nombre, si existe y no está vacía; si no, usa el valor por defecto.

| Constante | Por Defecto | Descripción |
|-----------|-------------|-------------|
| **BASE_PATH** | `getcwd()` | Ruta base de la aplicación. Se utiliza como raíz para resolver rutas relativas. |
| **CRYPT_KEY** | `'irbis123'` | Clave para encriptación/desencriptación de textos. |
| **CRYPT_METHOD** | `'AES-256-CBC'` | Método de encriptación OpenSSL. |
| **STATE_FILE** | `'state.ini'` | Archivo de configuración del estado del servidor (formato .ini). |
| **DEBUG_MODE** | `false` | Modo depuración del CLI y de las plantillas de la aplicación Base. |
| **DATABASE_DSN** | `'sqlite:database.db3'` | DSN inicial de la base de datos, usado al crear `state.ini`. |
| **DATABASE_USER** | `''` | Usuario inicial de la base de datos, usado al crear `state.ini`. |
| **DATABASE_PASS** | `''` | Contraseña inicial de la base de datos, usada al crear `state.ini`. |

**Ejemplos de Sobrescritura**
```php
// Antes de incluir irbis
define('BASE_PATH', '/mi/ruta/personalizada');
define('CRYPT_KEY', 'mi-clave-segura-123');
```

---

# Funciones

## Funciones de Arreglos

> is_assoc (array $_array): bool
Determina si un arreglo es asociativo (con claves personalizadas) o indexado.

```php
is_assoc([1, 2, 3]);                    // false (indexado)
is_assoc(['a' => 1, 'b' => 2]);        // true (asociativo)
is_assoc([]);                           // false (vacío)
```

> array_pull (array &$array, string|int $key): mixed
Elimina un elemento del arreglo y lo retorna. Modifica el arreglo original. Si la clave no existe, retorna `null`.

```php
$datos = ['id' => 1, 'nombre' => 'Ana', 'email' => 'ana@test.com'];
$id = array_pull($datos, 'id');

var_dump($id);      // int(1)
var_dump($datos);   // ['nombre' => 'Ana', 'email' => 'ana@test.com']
```

> array_get (array $array, string $path, $default = null, string $separator = '.'): mixed
Obtiene un valor usando notación de puntos. Retorna `$default` si no existe.

```php
$config = [
    'database' => [
        'host' => 'localhost',
        'port' => 3306
    ]
];

array_get($config, 'database.host');           // 'localhost'
array_get($config, 'database.user', 'root');   // 'root' (no existe, retorna default)
array_get($config, 'cache.driver', 'file');    // 'file' (no existe, retorna default)
// Separador personalizado
array_get($config, 'database/host', null, '/'); // 'localhost'
```

> array_set (array &$array, string $path, $value, string $separator = '.'): void
Establece un valor usando notación de puntos. Crea niveles faltantes automáticamente.

```php
$config = [];

array_set($config, 'database.host', 'localhost');
array_set($config, 'database.port', 3306);
array_set($config, 'cache.driver', 'redis');

var_dump($config);
// [
//   'database' => ['host' => 'localhost', 'port' => 3306],
//   'cache' => ['driver' => 'redis']
// ]
```

> array_unset (array &$array, string $path, string $separator = '.'): bool
Elimina un valor usando notación de puntos. Retorna `true` si se eliminó, `false` si no existía.

```php
$datos = ['user' => ['name' => 'Carlos', 'role' => 'admin']];

array_unset($datos, 'user.role');  // true
var_dump($datos);                  // ['user' => ['name' => 'Carlos']]
array_unset($datos, 'user.role');  // false (ya no existe)
```

> array_any (array $array, ?callable $callback = null): bool
Indica si **algún elemento** es verdadero o cumple con el criterio del callback.

```php
// Sin callback: verifica si algún valor es true
array_any([0, false, null]);        // false
array_any([0, false, 1]);           // true

// Con callback: aplica lógica personalizada
$usuarios = [
    ['id' => 1, 'activo' => false],
    ['id' => 2, 'activo' => true],
];

array_any($usuarios, fn($u) => $u['activo']);  // true (al menos uno activo)
```

> array_all (array $array, ?callable $callback = null): bool
Indica si **todos los elementos** son verdaderos o cumplen con el criterio del callback.

```php
// Sin callback: verifica si todos son true
array_all([1, 2, 3]);               // true
array_all([1, 0, 3]);               // false

// Con callback: aplica lógica personalizada
$usuarios = [
    ['id' => 1, 'activo' => true],
    ['id' => 2, 'activo' => true],
];

array_all($usuarios, fn($u) => $u['activo']);  // true (todos activos)
```

---

## Funciones de Strings

> str_token (int $length = 16): string
Genera un ID único aleatorio de longitud especificada.

```php
str_token();        // '3f7a2c9e4b1d0f6a' (16 caracteres por defecto)
str_token(12);      // '3f7a2c9e4b1d' (12 caracteres)
str_token(4);       // 'a9c3' (4 caracteres)
```

> str_encrypt (string $cadena): string
Encripta un texto utilizando el algoritmo configurado en CRYPT_METHOD.
- Genera un IV aleatorio para cada operación.
- El IV se almacena automáticamente junto al contenido cifrado.
- El resultado se devuelve codificado en Base64.
- El mismo texto producirá resultados diferentes en cada ejecución debido al IV aleatorio.
```php
$secreto = 'Mi contraseña secreta';
$encriptado = str_encrypt($secreto);
```

> str_decrypt (string $cadena): string
Desencripta un texto encriptado con `str_encrypt()`.

```php
$encriptado = str_encrypt('Mi dato secreto');
$original = str_decrypt($encriptado);
echo $original;  // 'Mi dato secreto'
```

> str_camel_to_snake (string $string): string
Convierte camelCase a snake_case.

```php
str_camel_to_snake('getUserProfile');  // 'get_user_profile'
str_camel_to_snake('APIKey');          // 'api_key'
str_camel_to_snake('myVariable');      // 'my_variable'
```

> str_snake_to_camel (string $string): string
Convierte snake_case a camelCase.

```php
str_snake_to_camel('get_user_profile'); // 'getUserProfile'
str_snake_to_camel('user_name');        // 'userName'
str_snake_to_camel('api_key');          // 'apiKey'
```

> str_starts_with (string $string, string $startString): bool
Verifica si una cadena inicia con un prefijo.

```php
str_starts_with('hello world', 'hello');  // true
str_starts_with('hello world', 'world');  // false
str_starts_with('test', 'test');          // true
```

> str_ends_with (string $string, string $endString): bool
Verifica si una cadena termina con un sufijo.

```php
str_ends_with('hello world', 'world');    // true
str_ends_with('hello world', 'hello');    // false
str_ends_with('test.php', '.php');        // true
```

> str_contains (string $haystack, string $needle): bool
Verifica si una cadena contiene un substring.

```php
str_contains('hello world', 'lo wo');     // true
str_contains('hello world', 'xyz');       // false
str_contains('test@mail.com', '@');       // true
```

> str_slug (string $string): string
Convierte un texto a formato slug: minúsculas, separado por guiones. Los acentos y la `ñ` se transliteran a su letra base (`á` → `a`, `ñ` → `n`). Cualquier otro carácter que no sea `a-z` o `0-9` se convierte en guion.

```php
str_slug('Hello World!');           // 'hello-world'
str_slug('Mi Artículo 2024');       // 'mi-articulo-2024'
str_slug('¿Cómo estás?');           // 'como-estas'
```

> str_uuid (): string
Genera un UUID v4 válido (Universally Unique Identifier).

```php
str_uuid();  // '550e8400-e29b-41d4-a716-446655440000'
str_uuid();  // 'f47ac10b-58cc-4372-a567-0e02b2c3d479'

// Útil para identificadores únicos a nivel de base de datos
```

> str_quote (string $string, string $quote = ''): string  
> str_dot_quote (string $string, string $prefix = ''): string

Los dos helpers citan identificadores SQL. `str_quote()` aplica el delimitador a un
identificador simple; `str_dot_quote()` divide una referencia por puntos, cita cada parte y
conserva `*` sin comillas.

Si no se proporciona `$quote`, `str_quote()` usa `GLOBALS['DEFAULT_QUOTE']` y, si no existe,
`"` como valor predeterminado. Esta variable es global al proceso y la establece `initQueries()`
en el builder activo:

| Builder | Delimitador establecido por `initQueries()` |
|---|---|
| [`BuilderSqlite`](../../Orm/Builders/BuilderSqlite.php) | `"` |
| [`BuilderMysql`](../../Orm/Builders/BuilderMysql.php) | `` ` `` |
| [`BuilderPostgresql`](../../Orm/Builders/BuilderPostgresql.php) | `"` |

```php
str_quote('users');
str_dot_quote('users.id');
str_dot_quote('name', 'users'); // users.name
str_dot_quote('*', 'users');    // users.*
```

El resultado no es fijo mientras `DEFAULT_QUOTE` no haya sido configurado por el builder activo.
Además, crear un builder con `new` no llama automáticamente a `initQueries()`. `Connector`
llama a `initQueries()` después de resolver el builder, que es el flujo normal soportado.

No mezclar builders o conexiones de distintos motores simultáneamente sin una estrategia de
contexto que restablezca `DEFAULT_QUOTE` antes de generar SQL. La implementación confirma el
estado global, pero no afirma soporte ejecutado ni validación runtime de MySQL/PostgreSQL.

Las implementaciones internas de DML/DDL reutilizan ambos helpers para JOIN, columnas,
restricciones UNIQUE, claves foráneas y relaciones ManyToMany. Estos helpers reemplazan la
funcionalidad de quoting duplicada que antes podía tener una implementación por motor.

---

## Funciones de Números

> num_is_int ($value): bool
Valida si un valor es un número entero válido.

```php
num_is_int(42);              // true
num_is_int('42');            // true (string numérico)
num_is_int(42.5);            // false
num_is_int('no es número');  // false
```

> num_is_float ($value): bool
Valida si un valor es un número flotante válido.

```php
num_is_float(42.5);          // true
num_is_float('42.5');        // true (string numérico)
num_is_float(42);            // true (los enteros también pasan la validación)
num_is_float('no es número'); // false
```

> num_format (float $value, int $decimals = 2): string
Formatea un número con decimales especificados (punto como separador).

```php
num_format(1234.5678);       // '1234.57' (2 decimales por defecto)
num_format(1234.5678, 3);    // '1234.568'
num_format(100, 0);          // '100'
num_format(99.1, 1);         // '99.1'
```

> num_percent (float $value, float $total): float
Calcula el porcentaje de un valor respecto a un total.

```php
num_percent(50, 200);        // 25 (50 es 25% de 200)
num_percent(1, 3);           // 33.33333...
num_percent(75, 100);        // 75
num_percent(100, 0);         // 0 (evita división por cero)
```

---

# Clases

---

## class Json

Manejo seguro de serialización/deserialización JSON. Lanza `RuntimeException` con el mensaje de error de JSON si la codificación o la decodificación falla.

**Características**
```php
public static function encode($value, $options = JSON_UNESCAPED_UNICODE);
public static function decode(string $json, $flags=JSON_OBJECT_AS_ARRAY, $depth=512);
```

**Ejemplos**
```php
use Irbis\Common\Tools\Json;

$datos = [
    'nombre' => 'Juan',
    'edad' => 30,
    'activo' => true
];

$json = Json::encode($datos);
echo $json;
// {"nombre":"Juan","edad":30,"activo":true}

// Con caracteres especiales (Unicode sin escapar)
$datos = ['ciudad' => 'São Paulo'];
$json = Json::encode($datos);
// {"ciudad":"São Paulo"}


$json = '{"nombre":"Ana","edad":25}';
$array = Json::decode($json);  // Como array

var_dump($array);
// array(2) {
//   ["nombre"]=> string(3) "Ana"
//   ["edad"]=> int(25)
// }

// Ciclo completo
$original = ['id' => 1, 'status' => 'activo'];
$json = Json::encode($original);
$restaurado = Json::decode($json);

var_dump($restaurado === $original);  // true
```

---

## class Xml

Manejo de serialización/deserialización XML con conversión a/desde arrays.

**Características**
```php
public static function encode(array $data, string $root = 'root'): string;
public static function decode(string $xml): array;
```

**Ejemplos**
```php
use Irbis\Common\Tools\Xml;

$datos = [
    'producto' => 'Laptop',
    'precio' => 999.99,
    'stock' => 5
];

$xml = Xml::encode($datos, 'inventario');
echo $xml;
// <?xml version="1.0"?>
// <inventario><producto>Laptop</producto><precio>999.99</precio><stock>5</stock></inventario>

// Arrays anidados
$datos = [
    'empresa' => 'TechCorp',
    'empleados' => [
        ['nombre' => 'Carlos', 'puesto' => 'Dev'],
        ['nombre' => 'María', 'puesto' => 'QA']
    ]
];

$xml = Xml::encode($datos, 'compania');


$xml = <<<XML
<?xml version="1.0"?>
<usuario>
    <nombre>Pedro</nombre>
    <email>pedro@test.com</email>
    <activo>1</activo>
</usuario>
XML;

$array = Xml::decode($xml);
var_dump($array);
// array(3) {
//   ["nombre"]=> string(5) "Pedro"
//   ["email"]=> string(14) "pedro@test.com"
//   ["activo"]=> string(1) "1"
// }
```

---

## class Curl

Cliente HTTP agnóstico basado en cURL. No tiene dependencias de tipos específicos de Irbis, por lo que es reutilizable en cualquier contexto que requiera hacer solicitudes HTTP.

- `setMethod()` acepta `GET`, `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS` y `HEAD`. Cualquier otro lanza `InvalidArgumentException`.
- `execute()` devuelve `code`, `headers` (arreglo) y `body`. Lanza `RuntimeException` si cURL falla.
- Los headers se normalizan con mayúscula inicial en cada palabra (`content-type` → `Content-Type`).
- `setFiles()` recibe por campo `['path' => ..., 'mime' => ..., 'basename' => ...]` (`basename` es opcional), o un arreglo de estos.

**Características**
```php
// Constructor, con valores por defecto
// - Timeouts (conexión: 10s, total: 30s)
// - Seguimiento de redirects (máx 5)
// - Retorno de transferencia activado
// - SSL verificación deshabilitada en desarrollo
public function __construct(string $url);

// Configuración básica
public function setOption(int $option, mixed $value): self;
public function setMethod(string $method): self;
public function setHeaders(array $headers): self;
public function setBody(mixed $data): self;

// Manejo de archivos
public function setFiles($files, $inputData = []): void;

// Ejecución y obtención de info
public function execute(): array;
public function getInfo(int $option): mixed;
```

**Ejemplos**
```php
use Irbis\Common\Tools\Curl;

// 1. GET simple
$curl = new Curl('https://api.example.com/users');
$curl->setMethod('GET');
$result = $curl->execute();

echo $result['code'];    // 200
echo $result['body'];    // JSON response


// 2. POST con JSON
$curl = new Curl('https://api.example.com/users');
$curl->setMethod('POST');
$curl->setHeaders([
    'Content-Type' => 'application/json',
    'Authorization' => 'Bearer token123'
]);
$curl->setBody(Json::encode([
    'name' => 'Juan',
    'email' => 'juan@example.com'
]));

$result = $curl->execute();
$data = Json::decode($result['body']);


// 3. Enviar archivos (multipart/form-data)
$curl = new Curl('https://upload.example.com/file');
$curl->setMethod('POST');
$curl->setFiles(['document' => ['path' => '/ruta/doc.pdf', 'mime' => 'application/pdf']]);

$result = $curl->execute();
```

---

## Class Event extends ArrayObject

Para trabajar en conjunto con clases que administran eventos y listeners.
Un manejador se declara implementando el Trait "Events".
Un listener se declara implementando la interface "ListenerInterface".

Si se desea lanzar en alguna parte del flujo un evento y avisar a los listener sobre el mismo
se haría de la siguiente forma:

**Ejemplos**
```php
use Irbis\Common\Tools\Event;
use Irbis\Common\Traits\Events;
use Irbis\Common\Interfaces\ListenerInterface;

class Manager {
    use Events;

    public function fireEvent() {
        $event = new Event('on_fire');
        $event['key1'] = 'value1';
        $this->fire($event);
    }
}

class Listener implements ListenerInterface {
    public string $event = 'on_fire';
    public function __invoke(Event $event){
        echo $event['key1'];
    }
}

$manager = new Manager();
$manager->on(new Listener());
$manager->fireEvent(); // value1
```

---

# Notas de Implementación

## Seguridad

- **Encriptación:** Usa AES-256-CBC con OpenSSL. El IV se genera aleatoriamente y se prepende al ciphertext. No incluye autenticación de integridad: un texto alterado puede devolver datos corruptos sin error. `CRYPT_KEY` por defecto es un valor público (`irbis123`), defínela antes de usar `str_encrypt()`.
- **Tokens:** Generados con `random_bytes()` - criptográficamente seguro.
- **UUIDs:** Cumple estándar RFC 4122 v4.

## Performance

- Las funciones de arrays con notación de puntos (`array_get`, `array_set`, etc.) usan explode/foreach - evita su uso en loops críticos con arrays muy grandes.
- `array_any` y `array_all` retornan apenas se conoce el resultado (no procesan elementos innecesarios).

## Compatibilidad

- PHP 8.1+ (según `composer.json`). `array_any` y `array_all` son polyfills (nativas desde PHP 8.4). `str_starts_with`, `str_ends_with` y `str_contains` usan las nativas (PHP 8.0+).
- JSON/XML: Usan funciones nativas de PHP (no requieren librerías externas).

---

# Requisitos

- **PHP:** 8.1 o superior (según `composer.json`)
- **Extensiones:** 
  - `openssl` (para encriptación)
  - `json` (para Json)
  - `xml` / `simplexml` (para Xml)
  - `curl` (para Curl)

---
