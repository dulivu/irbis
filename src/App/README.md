[← Atrás](../../README.md)
[Índice del framework](../../README.md) | [Http](../Http/README.md) | [Orm](../Orm/README.md)

# Irbis\App<!-- omit in toc -->

Este paquete tiene como objetivo el ayudar a organizar y gestionar las aplicaciones finales.

La clase `Controller` es la base, toda aplicación debe implementar una clase Controller que herede de esta, y esta sirve como punto de acceso y control de toda una aplicación dentro del sistema.

**Nivel de acoplamiento:** Medio


## Contenido del documento<!-- omit in toc -->

- [Estructura](#estructura)
- [abstract class Controller](#abstract-class-controller)
- [Propiedades estáticas](#propiedades-estáticas)
- [Services](#services)


---

# Estructura

Toda aplicación debe tener una estructura mínima para que el framework la pueda reconocer, un primer directorio que identifica a un paquete de aplicaciones y un segundo directorio que es la misma aplicación, dentro debe tener una clase `Controller.php` que será el punto de acceso del sistema con la aplicación.

```
PackageApps/AppName
├── Models               # Directorio de modelos
├── Views                # Directorio de vistas
└── Controller.php       # Clase base
```

Los nombres de carpeta van con mayúscula inicial (`Models`, `Views`). El código los usa así, y en Linux (por ejemplo el contenedor `cavia-php`) distinguen mayúsculas.

---

# abstract class Controller

Clase base a ser heredada por Controladores de aplicación

**Ejemplo de implementación:**
```php
namespace PackageApps\MyApp;
use Irbis\App\Controller as iController;
use Irbis\Http\Routing\Action;

class Controller extends iController
{
    public static $name = 'myapp';

    #[Action('/')]
    final public function index($request, $response)
    {
        return '@myapp/index.html';
    }
}
```

Este ejemplo implementa una nueva aplicación que agrega a un Router general un posible Action para `/` ruta que el cliente puede solicitar. Y devolverá una vista `index.html` que se encontrará dentro de la misma aplicación.

Este ejemplo implementa una nueva aplicación que agrega a un Router general un posible Action para `/` ruta que el cliente puede solicitar. Y devolverá una vista `index.html` que se encontrará dentro de la misma aplicación.

> [!IMPORTANT]
> `actions()` sólo registra los métodos `final` con el atributo `#[Action]`. Un método público no `final` con ese atributo se ignora.

# Propiedades estáticas

| Propiedad | Por defecto | Descripción |
|---|---|---|
| `$name` | `''` | Alias de la aplicación. Es obligatorio: si está vacío, el constructor lanza `RuntimeException`. Las vistas se referencian con `@<name>/`, que apunta a `Views/`. |
| `$version` | `'1.0'` | Versión de la aplicación. |
| `$depends` | `[]` | Namespaces de las aplicaciones requeridas, p. ej. `['IrbisApps/Base']`. Ver `irbis attach`. |
| `$unpackable` | `false` | `true` para aplicaciones que no cumplen PSR-4. En ese caso el directorio se toma del archivo de la clase. |
| `$services` | `[]` | Servicios que ofrece la aplicación: `'alias.Nombre' => Clase::class`. Se registran al arrancar. |

La propiedad de instancia `$directory` (tipo `Directory`) apunta al directorio de la aplicación.

`super()` pide al router que despache nuevamente la solicitud actual y devuelve la `Response`.

Pendiente: `forward(Request $request)` declara la intención de despachar otra solicitud, pero hoy no está implementado y devuelve una `Response` vacía. Además, su implementación no importa `Irbis\Http\Request` en el namespace `Irbis\App`; no usar esta firma como API integrada hasta completarla.

**Resolución de plantillas:** `@<alias>/ruta.html` se resuelve sustituyendo el prefijo por `<directorio de la aplicación>/Views`. El framework no busca un archivo alternativo ni corrige una ruta inexistente. Por ejemplo, `@irbis/layout-base.html` falla si esa ruta exacta no existe dentro de `IrbisApps/Base/Views`; tener `layout-base-w7.html` no genera automáticamente una sustitución. Esta condición corresponde al contenido de la aplicación. El emisor incluye la plantilla y tampoco la reemplaza.

# Services

Si se desea aislar y organizar lógica adicional dentro de una aplicación, se puede hacer en clases adicionales llamadas servicios. Así la clase controller queda limpia de lógicas que no le pertenescan. Y se pueden reutilizar desde cualquier parte de la aplicación.

Un servicio se resuelve por su nombre. `'myapp.Authorization'` busca la clase `PackageApps\AppName\Authorization`. Cada punto extra apunta a un subnamespace: `'myapp.Services.Hooks'` busca `PackageApps\AppName\Services\Hooks`. También se pueden registrar en `$services`, por ejemplo `'myapp.Authorization' => Authorization::class`.

Para obtener un servicio se usa `Services::instance()` (`use Irbis\App\Services;`).

```
PackageApps/AppName
PackageApps/AppName
├── Authorization.php    # servicio: PackageApps\AppName\Authorization
├── Models               # Directorio de modelos
├── Views                # Directorio de vistas
└── Controller.php       # Clase base
```

```php
class Controller extends iController
{
    public static $name = 'myapp';

    // método que se llama siempre al iniciar el sistema
    public function init($request)
    {
        
    }

    #[Action('/')]
    final public function index($request, $response)
    {
        // llamando a logica reutilizable
        $auth = Services::instance('myapp.Authorization');
        

        return '@myapp/index.html';
    }
}
```