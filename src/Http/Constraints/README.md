[← Atrás](../README.md)

# Irbis\Http\Constraints<!-- omit in toc -->

Clases para validación de solicitudes Http personalizadas.

## Contenido del documento<!-- omit in toc -->

- [class MethodConstraint implements ConstraintInterface](#class-methodconstraint-implements-constraintinterface)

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