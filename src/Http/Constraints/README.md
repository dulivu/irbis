[← Atrás](../README.md)
[Índice del framework](../../../README.md) | [Irbis\Http](../README.md) | [Routing](../Routing/README.md)

# Irbis\Http\Constraints<!-- omit in toc -->

Clases para validación de solicitudes Http personalizadas.

## Contenido del documento<!-- omit in toc -->

- [class MethodConstraint implements ConstraintInterface](#class-methodconstraint-implements-constraintinterface)
- [class CsrfConstraint implements ConstraintInterface](#class-csrfconstraint-implements-constraintinterface)
- [RateLimitConstraint](#ratelimitconstraint)
- [Limitaciones](#limitaciones)

---

# class MethodConstraint implements ConstraintInterface 

Verifica que el método HTTP de la solicitud esté en la lista permitida. Si la lista está vacía, permite cualquier método. Si no coincide, devuelve `HttpException(405)`.

```php
new MethodConstraint('POST');
new MethodConstraint(['GET', 'POST']);
```

Los shortcuts de `Action` (`get`, `post`, `put`, `patch`, `delete`) lo agregan automáticamente. Con `new Action(...)` hay que pasarlo en `constraints`.

**Ejemplos:**
```php
$action = Action::post('/user', fn() => 'Usuario creado');
$response = $action($request); // contiene HttpException(405) si method no es POST
```

---

# class CsrfConstraint implements ConstraintInterface

`CsrfConstraint` compara `input('_csrf')` con `$_SESSION['_csrf_token']` para `POST`, `PUT`, `PATCH` y `DELETE`.

**Responsabilidad de la aplicación**
- Iniciar la sesión mediante `session_start()` cuando corresponda.
- Generar un token seguro con `bin2hex(random_bytes(32))`.
- Guardarlo en `$_SESSION['_csrf_token']`.
- Pasarlo al formulario y enviarlo con el campo oculto `_csrf`.
- Renovar el token cuando lo estime el flujo de autenticación o autorización.

La clase sólo compara el valor enviado con el guardado en sesión. No inicia sesiones ni implementa el ciclo completo del token.

**Ejemplo HTML**
```html
<form method="post" action="/perfil">
  <input type="hidden" name="_csrf" value="<?= htmlspecialchars($_SESSION['_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
  <button type="submit">Guardar</button>
</form>
```

**Ejemplo PHP/Controller verificado con la API actual**
```php
namespace PackageApps\MiApp;

use Irbis\App\Controller;
use Irbis\Http\Constraints\CsrfConstraint;
use Irbis\Http\Routing\Action;

class MiController extends Controller
{
    public static $name = 'miapp';

    public function init($request)
    {
        // La aplicación inicia la sesión antes de validar o renderizar.
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    #[Action('/perfil', constraints: [new CsrfConstraint()])]
    final public function perfil($request)
    {
        return 'Perfil actualizado';
    }
}
```

El ejemplo pertenece a una clase que hereda de `Irbis\App\Controller`. La aplicación inicia sesión en `init()` antes de que las acciones validen o rendericen. `CsrfConstraint` se puede pasar en `constraints`; el método HTTP se puede declarar con `Action::post()` o `MethodConstraint`.

---

# RateLimitConstraint

`RateLimitConstraint` está previsto para usar APCu como contador por IP. El contrato usa la clave lógica `http.rate_limit_requests_per_minute`; en `state.ini` se configura dentro de la sección `[http]`:

```ini
[http]
rate_limit_requests_per_minute = 60
```

`Server::state('http.rate_limit_requests_per_minute')` combina la sección `http` con esa clave. Debe ser un entero mayor que cero.

La ventana prevista es fija o desplazable de un minuto, con una clave de contador APCu derivada de `REMOTE_ADDR`. El incremento debe ser atómico (`apcu_inc`) y la ventana debe fijarse independientemente de cada petición, por ejemplo con una clave de expiración separada o una clave calculada por minuto. No se debe implementar como TTL de 60 segundos que se refresque en cada petición, porque así una solicitud reiniciaría constantemente la ventana.

**Dependencias y errores confirmados en el código actualizado**
- Sin funciones APCu: HTTP 503, `Rate limit unavailable: APCu extension is not available`.
- APCu no habilitado: HTTP 503, `Rate limit unavailable: APCu is not enabled`.
- Sin `REMOTE_ADDR`: HTTP 500, `Rate limit unavailable: client IP is missing`.
- Configuración inválida: HTTP 500, `Rate limit configuration invalid: ...`. Si la clave está ausente, `Server` la crea en memoria con 60 para persistirla al guardar el estado.
- Límite alcanzado: HTTP 429, `Too Many Requests`.
- Fallo al crear o incrementar el contador: HTTP 503, `Rate limit unavailable: APCu could not increment the request count`.

No se puede declarar disponible hasta verificar que la extensión APCu esté instalada y habilitada en PHP de ejecución.

La clave de contador incluye el minuto calculado con `intdiv(time(), 60)`. El primer uso de esa clave ejecuta `apcu_add()` con una retención de 120 segundos; las solicitudes siguientes ejecutan `apcu_inc()`. El TTL no se renueva con cada petición.

# Limitaciones

- La clase no inicia ni administra sesiones.
- No genera, renueva ni rota tokens.
- No controla cookies, expiración, binding a usuario ni almacenamiento seguro.
- No debe presentarse como protección segura y completa de una sesión.

---