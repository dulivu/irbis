[← Atrás](../../README.md)
[Índice del framework](../../README.md) | [Routing](Routing/README.md) | [Constraints](Constraints/README.md) | [Emitters](Emitters/README.md)

# Irbis\Http<!-- omit in toc -->

El corazon de este paquete está en dos clases Request y Response. Ambos elementos orientados a un flujo de doble sentido, se puede gestionar una *solicitud desde un cliente*, cómo también se puede gestionar una *solicitud hacia un tercero*. Igualmente se puede gestionar una *respuesta hacia un cliente*, cómo también se puede gestionar la *respuesta desde tercero*.

Siendo en el contexto, `Cliente` el usuario que usará el sistema, y `Tercero` un servicio externo consultable.

**Nivel de acoplamiento:** Medio
- `Irbis\Common\FileSystem` - Para manejo de archivos subidos y envío de archivos (`File`, `Upload`, `Directory`)
- `Irbis\Common\Tools` - Para codificación JSON/XML (`Json`, `Xml`) y cliente HTTP (`Curl`)
- `Irbis\Common\Interfaces` - `EmitterInterface` para procesar respuestas
- `Irbis\Common\Exceptions` - `HttpException` para respuestas de error
- `Irbis\Http\Routing` - `Route` para parámetros de ruta en `Request::param()`

## Contenido del documento<!-- omit in toc -->

- [class Request](#class-request)
  - [Flujo solicitud desde cliente](#flujo-solicitud-desde-cliente)
  - [Flujo solicitud hacia tercero](#flujo-solicitud-hacia-tercero)
- [class Response](#class-response)
  - [Flujo respuesta hacia cliente](#flujo-respuesta-hacia-cliente)
  - [Flujo respuesta desde tercero](#flujo-respuesta-desde-tercero)
  - [Notas Técnicas](#notas-técnicas)

---

## Contenido relacionado<!-- omit in toc -->
- [Types](Types/README.md) - Clasificación de tipos de datos para el flujo Http.
- [Emitters](Emitters/README.md) - Gestores de procesamiento de respuesta.
- [Routing](Routing/README.md) - Orquestador del flujo HTTP desde un cliente.
- [Constraints](Constraints/README.md) - Clases de apoyo/ejemplo para validación de peticiones.

---

# class Request

Representa una solicitud HTTP.

**Propiedades:**
```php
public Uri $uri;
public Method $method;
public Headers $headers;
```

**Características generales:**
```php
// Crea Request desde variables globales de PHP
public static function fromGlobals(): static;
// Inicializa una solicitud manual
public function __construct(
    string|Uri $uri,                           // URL (string o Uri)
    string|Method $method = 'GET',             // Método HTTP
    array|Headers $headers = []                // Headers
);
// shorcuts
public function isGet(): bool;      // ¿Es GET?
public function isPost(): bool;     // ¿Es POST?
public function isPut(): bool;      // ¿Es PUT?
public function isPatch(): bool;    // ¿Es PATCH?
public function isDelete(): bool;   // ¿Es DELETE?
public function isOptions(): bool;  // ¿Es OPTIONS?
public function isHead(): bool;     // ¿Es HEAD?
public function isJson(): bool;     // ¿Content-Type es JSON?
public function isXml(): bool;      // ¿Content-Type es XML?
```

## Flujo solicitud desde cliente

**Características:**
```php
// Obtiene el valor del token en cabecera Authorization o ''
public function auth(string $type = 'Bearer'): string;
// Valida si el cliente acepta cierta cabecera de tipo en Accept; sin Accept o con */* devuelve true
public function accept(string $accept_type): bool;
// Obtiene parámetro de query string; con '*' devuelve todo el conjunto
public function query(string $key, $value = null): mixed;
// Obtiene un input (POST, JSON, XML body); con '*' devuelve todo el conjunto
public function input(string $key, $value = null): mixed;
// Obtiene archivo subido por cliente (iterativo)
// Cada llamada extrae el siguiente archivo
public function upload(string $key): ?Upload;
// Obtiene parámetro de ruta (lo asigna Routing\Action)
public function param(string $key): ?string;
```

**Ejemplos:**
```php
use Irbis\Http\Request;

$request = Request::fromGlobals();

$request->auth('Bearer'); // token string
$request->isGet(); // true si es GET
$request->isJson(); // true si application/json

$page = $request->query('page');  
$username = $request->input('username');

// carga de archivos, en un solo comando
$file = $request->upload('file')->save('upload/uploaded_file.pdf');

// carga de archivos, multiple e iterativo
while ($upload = $request->upload('files')) {
    $file = $upload->save('uploads/*');
}
```

## Flujo solicitud hacia tercero

**Características:**
```php
// Prepara datos generales para envío (al enviar: prioridad data > json > xml)
public function data($data): void;
// Prepara datos como JSON para envío, fuerza cabecera application/json
public function json(array $data): void;
// Prepara datos como XML para envío, fuerza cabecera application/xml
public function xml(array $data): void;
// Establece archivo para enviar, fuerza cabecera multipart/form-data
public function file(string|File $file, string $key = 'file'): void;
// Envía la solicitud HTTP a servidor remoto
// Lanza RuntimeException si GET o HEAD llevan body
public function send(): Response;

// shortcuts, y api pública preferente
public static function get(...$params): Response;
public static function post(...$params): Response;
public static function put(...$params): Response;
public static function delete(...$params): Response;

// Firma de los shortcuts @params
string $url;
array $query = [];
array|string $data = '';
array $json = [];
array $xml = [];
array $files = [];
array $headers = [];
```

Los shortcuts están pensados para crear y configurar comodamente una petición.
Se recomienda usarlos para mejor legibilidad.

**Ejemplos:**
```php
use Irbis\Http\Request;

// GET simple
$response = Request::get('https://api.github.com/users/torvalds');

// Enviar POST como JSON
$response = Request::post(
    'https://api.example.com/users',
    json: ['name' => 'Juan', 'email' => 'juan@example.com'],
    headers: ['Authorization' => 'Bearer xxx']
);

// Enviar archivos (multipart/form-data)
$response = Request::post(
    'https://upload.example.com/file',
    files: ['document' => 'documents/report.pdf']
);
```

---

# class Response

Representa una respuesta HTTP. Puede ser **respuesta para enviar al cliente** o **respuesta recibida de servicio externo**.

**Propiedades:**
```php
public Status $status;        // Código HTTP (200, 404, 500, etc)
public Headers $headers;      // Encabezados de respuesta
public ?EmitterInterface $emitter; // Clase encarga de procesar la respuesta

public ?Request $origin;      // Solicitud original que generó esta respuesta
public ?File $file;           // Archivo a brindar al cliente
public ?HttpException $error; // Excepción que originó una respuesta de error (usa ErrorEmitter)
```

**Características:**
```php
// Inicializa una respuesta
public function __construct(
    int|Status $status = 200,           // Código HTTP
    array|Headers $headers = [],        // Headers
    string $body = ''                   // Body (preferentemente para respuestas recibidas)
);
```

## Flujo respuesta hacia cliente

**Características:**
```php
// asigna datos a la respuesta; texto, números, arreglos
// $merge: false reemplaza; true combina (array_merge en asociativos, concat en escalares);
// o un closure fn($datos_antiguos, $datos_nuevos) => $combinado
public function data(mixed $data, mixed $merge = false): void;
// asigna un archivo a la respuesta
public function file(string|File $path): void;
// envía respuesta al cliente
public function send(): void;
// establece una respuesta terminal de redirección y devuelve esta misma Response
public function redirect(string $url, int|Status $status = 302): self;
// Datos de la respuesta como arreglo; isAssoc() indica si son asociativos
public function getAssoc(): array;
public function isAssoc();
```

**Ejemplos:**
```php
use Irbis\Http\Response;

// 1. Mostrar texto generico
$response = new Response(200, ['Content-Type' => 'text/plain']);
$response->data('Hola mundo');
$response->send();

// 2. Responder con JSON, application/json <- cabecera por defecto
$response = new Response(); // OK por defecto
$response->data(['status' => 'success', 'id' => 123]);
$response->send();

// 3. Entregar contenido de un archivo
$response = new Response();
$response->file('assets/styles.css');
$response->send();

// 4. Responder con plantilla HTML (BaseEmitter procesa los .html como plantilla)
$response = new Response();
// el segundo parámetro ($merge) combina los datos antiguos con los nuevos;
// por defecto 'false' reemplaza, 'true' combina, o se pasa un closure
$response->data(['title' => 'Home', 'user' => $currentUser], true);
$response->file('views/home.html');
$response->send();

// 5. Devolver una redirección terminal
$response = new Response();
$response = $response->redirect('/desktop');
return $response; // Server gestiona commit/rollback y después exit()
```

## Flujo respuesta desde tercero

**Características:**
```php
// Obtiene datos de respuesta
public function body(): string;
// Decodifica respuesta como JSON
public function json(): array;
// Decodifica respuesta como XML
public function xml(): array;
// Obtiene respuesta como DOMDocument (para XML/HTML)
public function html(): DOMDocument;
// Obtiene XPath para consultas en HTML/XML
public function xpath(): DOMXPath;
// Guarda cuerpo de respuesta 'body' en archivo
// En la ruta, '{filename}' y '*' se reemplazan por el nombre del archivo original
public function save(string|Directory $destination): File;
```

**Ejemplos:**
```php
use Irbis\Http\Request;

// 1. Procesar respuesta JSON de API
$response = Request::get('https://api.github.com/users/torvalds');
$user = $response->json();
echo $user['name'];  // "Linus Torvalds"

// 2. Procesar respuesta XML
$data = Request::get('https://example.com/api/data.xml')->xml();

// 3. Web scraping con XPath
$xpath = Request::get('https://example.com/products')->xpath();
$products = $xpath->query('//div[@class="product"]');

// 4. Descargar archivo de URL
$file = Request::get('https://example.com/files/report.pdf')->save('downloads/*');
```

---

## Notas Técnicas

1. **SSL en Producción**
   - Curl tiene `CURLOPT_SSL_VERIFYPEER = false` por defecto (DESARROLLO)
   - En producción, configurar `php.ini`: `curl.cainfo = /path/to/cacert.pem`
   - O usar: `$curl->setOption(CURLOPT_CAINFO, '/path/to/cacert.pem');`

2. **Validación de Upload**
   - `Upload::isValid()` verifica `UPLOAD_ERR_OK` e `is_uploaded_file()`
   - `is_uploaded_file()` asegura que la ruta proviene de una subida HTTP real, no de una ruta arbitraria del servidor

3. **Curl Timeouts**
   - Conexión: 10 segundos (CURLOPT_CONNECTTIMEOUT)
   - Total: 30 segundos (CURLOPT_TIMEOUT)
   - Ajustable si es necesario
   - HEAD se ejecuta con `CURLOPT_NOBODY`

4. **Setters de `query()` e `input()`**
   - La firma acepta `$value` para asignar, pero en el código el setter termina con `return undefined;`. `undefined` no es una constante de PHP, así que la llamada lanza `Error`.
   - Hasta corregirlo, usar solo la forma getter (`query('page')`, `input('*')`).
   - Los shortcuts `Request::get()`, `post()`, etc. con `query: [...]` usan ese setter, así que también fallan si se pasan parámetros de query.

5. **`Response::redirect()` es terminal pero no termina PHP**
   - `redirect()` devuelve la propia `Response`, establece `Location`, limpia datos/cuerpo y marca `terminal=true`.
   - Ya no llama a `die()` ni produce terminación directa.
   - El router devuelve esa respuesta sin continuar con datos posteriores de la acción; `Server::exit()` realiza el `emit()` y `exit` del proceso.

6. **Body en GET y HEAD**
   - `Request::send()` lanza `RuntimeException` si estos métodos llevan body.
