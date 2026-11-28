[← Atrás](../README.md)
[Índice del framework](../../../README.md) | [Irbis\Common](../README.md) | [Interfaces](../Interfaces/README.md)

# Irbis\Common\Exceptions<!-- omit in toc -->

Excepciones propias del framework. Todas extienden `Exception`.

---

## Contenido<!-- omit in toc -->

- [class HttpException extends Exception](#class-httpexception-extends-exception)
- [class FileSystemException extends Exception](#class-filesystemexception-extends-exception)
- [class OrmException extends Exception](#class-ormexception-extends-exception)

---

# class HttpException extends Exception

Si algún error ocurre dentro del flujo Http, El error se encapsulará y transportará por medio de esta clase.
Puede llevar cabeceras extra para que se gestionen posteriormente por un Response.

```php
$error = new HttpException(404);
$error = new HttpException(500, 'Error en el servidor');
$error = new HttpException(400, headers: [
    'X-Error-Custom' => 'Archivo incorrecto'
]);
```

**Parámetros**

| Parámetro | Por defecto | Descripción |
|---|---|---|
| `$code` | `500` | Código HTTP. |
| `$message` | `''` | Si está vacío usa el texto estándar del código (`404` → `Not Found`). Si el código no está en la lista, usa `Unknown Error`. |
| `$previous` | `null` | Excepción original. |
| `$headers` | `[]` | Cabeceras extra. Se leen con `getHeaders()`. |

---

# class FileSystemException extends Exception

Error en operaciones de archivos y directorios, por ejemplo al crear o copiar un directorio, o al mover un archivo subido.

```php
throw new FileSystemException('No se pudo crear el directorio', 0, $previous);
```

---

# class OrmException extends Exception

Error del ORM: modelo no enlazado, propiedad `required` sin valor, método de modelo inexistente o fecha inválida.

```php
throw new OrmException("model Actors still not binded");
```

---