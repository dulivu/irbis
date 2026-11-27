[← Atrás](../README.md)

# Irbis\Http\Emitters<!-- omit in toc -->

Clases Built-in para gestión de la respuesta.

## Contenido del documento<!-- omit in toc -->

- [Introducción](#introducción)
- [class BaseEmitter implements EmitterInterface](#class-baseemitter-implements-emitterinterface)
- [class DownloadEmitter implements EmitterInterface](#class-downloademitter-implements-emitterinterface)
- [class StreamEmitter implements EmitterInterface](#class-streamemitter-implements-emitterinterface)

---

# Introducción

Un emisor decide cómo se entrega una `Response` al cliente. Tiene tres etapas: `assert` (define cabeceras y estado), `emit` (escribe el cuerpo) y, opcionalmente, `template` para plantillas.

Si la `Response` no tiene un emisor asignado, `Response::send()` usa `BaseEmitter`. Ese es el caso más común:

```php
$response = new Response(200);
$response->data(['status' => 'success']);
$response->send(); // BaseEmitter: application/json
```

En una acción, los parámetros `file`, `data` y `error` de `Action` indican la clase del emisor que se usa (ver [Routing](../Routing/README.md)). También puedes asignarlo a mano en la respuesta:
```php
$response->emitter = new DownloadEmitter();
```

Para una ruta concreta se puede forzar otro emisor asignándolo a la respuesta:

```php
$response = new Response(200);
$response->file('reports/report.pdf');
$response->emitter = new DownloadEmitter();
$response->send();
```

---

# class BaseEmitter implements EmitterInterface

Emisor por defecto. Atiende respuestas de datos y de archivos.

**Respuesta con datos** (`data()`):
- Si no hay cabecera `Content-Type`, arreglo asociativo fuerza `application/json`; el resto fuerza `text/plain`.
- Emite el cuerpo tal como lo devuelve `Response::body()`.

**Respuesta con archivo** (`file()`):
- Un archivo `.html` se trata como plantilla: se combinan los datos de `getAssoc()` y el archivo se incluye con `template()`.
- Otro archivo se emite tal cual y fuerza `Content-Type` y `Content-Length` según el archivo.

**Respuesta con error** (`error`): `assert` copia el código y las cabeceras del error; `emit` lanza la excepción.

*Ejemplo: JSON*
```php
$response = new Response();
$response->data(['status' => 'success', 'id' => 123]);
$response->send(); // application/json
```

*Ejemplo: plantilla HTML*
```php
$response = new Response();
$response->data(['title' => 'Home', 'user' => $currentUser], true);
$response->file('views/home.html');
$response->send(); // variables $title y $user disponibles en home.html
```

---

# class DownloadEmitter implements EmitterInterface

Emite el contenido de un archivo para su descarga en el cliente.

Ó también puede general un archivo con el contenido entregado por data.

**Constructor** `__construct(string $filename = '', string $type = '', int $length = 0)`: todos opcionales.
- Con archivo: si se omiten, se toman del archivo (`basename`, `mime`, `size`).
- Sin archivo: `filename` por defecto es `download` y `type` es `application/octet-stream`.
- `Content-Length` sólo se envía si `length` es mayor que 0.

*Ejemplo*
```php
$response = new Response(200);
$response->file('reports/report.pdf');
$response->emitter = new DownloadEmitter();
$response->send(); // el cliente descarga el archivo

// ó

$response = new Response(200);
$response->data('Este es el contenido de un archivo');
$response->emitter = new DownloadEmitter('report.txt', 'text/plain');
$response->send(); // el cliente descarga un archivo report.txt
```

---

# class StreamEmitter implements EmitterInterface

Emite el contenido de un archivo para su descarga en el cliente como stream de datos.

Especialmente para archivos pesados como audio o video, así el archivo se va entregando en chunks y no guardado en memoria del servidor.

Si la respuesta no tiene un `File` que emitir, lanzará `RuntimeException`.

*Ejemplo*
```php
$response = new Response(200);
$response->file('content/video.mp4');
$response->emitter = new StreamEmitter();
$response->send(); // el cliente descarga el archivo
```

---