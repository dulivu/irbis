[← Atrás](../README.md)
[Índice del framework](../../../README.md) | [Irbis\Common](../README.md) | [Builders](../../Orm/Builders/README.md)

# Irbis\Common\Interfaces<!-- omit in toc -->

Conjunto de contratos (interfaces) del framework.

---

## Contenido<!-- omit in toc -->

- [interface EmitterInterface](#interface-emitterinterface)
- [interface ConstraintInterface](#interface-constraintinterface)
- [interface ServiceInterface](#interface-serviceinterface)
- [interface QueryInterface](#interface-queryinterface)
- [Contrato de Schema en QueryInterface](#contrato-de-schema-en-queryinterface)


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

Contrato interno de los builders SQL del ORM (`BuilderSqlite`, `BuilderMysql` y `BuilderPostgresql`). Un builder traduce operaciones y DDL; no es una API HTTP.

El contrato vigente es exactamente:

```php
interface QueryInterface
{
    public function initQueries(): array;
    public function insertedIds(int $last_insert_id, int $insert_row_count): array;
    public function attachSchemaQuery(Schema $schema): string|array;
    public function insertQuery(string $table, array $fields, array $values, bool $ignore = false, bool $statement = false, ?Schema $schema = null): string|array;
    public function selectQuery(string $table, array $joins = [], array $fields = ['*'], array $where = [], ?array $order = null, ?int $limit = null, ?int $offset = null, bool $statement = false, ?Schema $schema = null): string|array;
    public function updateQuery(string $table, array $set, array $where = [], bool $allow_without_where = false, bool $statement = false, ?Schema $schema = null): string|array;
    public function deleteQuery(string $table, array $where = [], bool $allow_without_where = false, bool $statement = false, ?Schema $schema = null): string|array;
    public function bindModel(Connector $connector, Backbone $backbone, bool $rebuild = false, ?Schema $schema = null): void;
}
```

Firmas, nombres y tipos deben coincidir con [`QueryInterface.php`](QueryInterface.php). En particular, no existen en la interfaz `tableName`, `selectNmQuery` ni `selectQueryNm`; los métodos auxiliares pueden ser privados en cada builder.

- `initQueries()` devuelve sentencias que debe ejecutar `Connector` al abrir la conexión.
- `insertedIds()` transforma el último ID y la cantidad insertada al formato de IDs del motor.
- `insertQuery()`, `updateQuery()` y `deleteQuery()` generan DML; `statement=true` debe producir `[sql, params]`.
- `selectQuery()` recibe descriptores semánticos de JOIN en `$joins`; el builder los transforma y cita el SQL.
- `bindModel()` recibe el `Connector`, el `Backbone`, `$rebuild` y el `?Schema` explícito. Crea o rechaza una DDL según el motor y el scope.

El único consumidor confirmado de esta interfaz es [`RecordSet`](../../Orm/RecordSet.php). `Record` delega en `RecordSet` las operaciones de actualización, eliminación y ejecución de JOIN. Ver [Orm/Builders](../../Orm/Builders/README.md) para la integración y los límites de cada motor.

---

# Contrato de Schema en QueryInterface

El contrato vigente incluye `attachSchemaQuery(Schema $schema)` y el parámetro final `?Schema $schema = null` en las operaciones DML. Estas firmas permiten que SQLite adjunte una base y que todos los motores reciban un alcance explícito:

```php
public function attachSchemaQuery(Schema $schema): string|array;
public function insertQuery(..., ?Schema $schema = null): string|array;
public function selectQuery(..., bool $statement = false, ?Schema $schema = null): string|array;
public function updateQuery(..., bool $statement = false, ?Schema $schema = null): string|array;
public function deleteQuery(..., bool $statement = false, ?Schema $schema = null): string|array;
public function bindModel(Connector $connector, Backbone $backbone, bool $rebuild = false, ?Schema $schema = null): void;
```

`bindModel()` también recibe el scope explícito. [`RecordSet::bind(string $model, bool $rebuild=false, ?Schema $schema=null)`](../../Orm/README.md#crear-tablas-con-bind) fuerza `main` cuando `$schema` es `null`, mientras que un `Schema` explícito activa el adjunto sin cambiar el esquema por defecto del `Connector`.

Ver [Esquemas y scope](../../Orm/README.md#esquemas-y-scope) y [Contrato de esquema](../../Orm/Builders/README.md#contrato-de-esquema).