[← Atrás](../README.md)

# Irbis\Common\Interfaces<!-- omit in toc -->

Conjunto de contratos (interfaces) del framework.

---

## Contenido<!-- omit in toc -->

- [interface EmitterInterface](#interface-emitterinterface)
- [interface ConstraintInterface](#interface-constraintinterface)
- [interface ServiceInterface](#interface-serviceinterface)
- [interface QueryInterface](#interface-queryinterface)


---

# interface EmitterInterface 

Contrato para crear emisores de contenido Http.

```php
// prepara/valida cabeceras de respuesta
public function assert(Response $response): void;
// emite la respuesta al cliente
public function emit(Response $response): void;
```

---

# interface ConstraintInterface

Contrato para las condiciones que una acción debe cumplir antes de ejecutarse. Devuelve `null` si la solicitud cumple, o un `HttpException` si no.

```php
public function validate(Request $request): ?HttpException;
```

Ejemplo: `Irbis\Terminal\AuthorizationConstraint` y `Irbis\Http\Constraints\MethodConstraint`.

---

# interface ServiceInterface

Marcador para los servicios de aplicación. No define métodos; un servicio se registra con `Services::register()`.

---

# interface QueryInterface

Contrato de los builders SQL del ORM (`BuilderSqlite`, `BuilderMysql`, `BuilderPostgresql`). Define la generación de consultas (`selectQuery`, `insertQuery`, `updateQuery`, `deleteQuery`), la creación de tablas (`bindModel`) y utilidades como `tableName()`. Ver [Orm/Builders](../../Orm/Builders/README.md).

---