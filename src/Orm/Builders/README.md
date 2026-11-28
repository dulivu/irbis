[← Atrás](../README.md)
[Índice del framework](../../../README.md) | [Irbis\Orm](../README.md) | [Irbis\Orm\Model](../Model/README.md)

# Irbis\Orm\Builders<!-- omit in toc -->

Generadores de sentencias SQL para cada motor de base de datos.

## Contenido del documento<!-- omit in toc -->

- [Introducción](#introducción)
- [Inicialización y delimitadores de identificadores](#inicialización-y-delimitadores-de-identificadores)
- [Implementar un builder](#implementar-un-builder)
- [Registrar un builder](#registrar-un-builder)
- [Reglas](#reglas)
- [Diferencias conocidas entre motores](#diferencias-conocidas-entre-motores)
- [Contrato de esquema](#contrato-de-esquema)
- [Límites y trabajo pendiente](#límites-y-trabajo-pendiente)

---

# Introducción

Un builder implementa `QueryInterface` y traduce las operaciones del ORM al dialecto de un motor. Tiene dos partes:

- **DML**: `insertQuery`, `selectQuery`, `updateQuery` y `deleteQuery`.
- **DDL**: `initQueries`, `bindModel` y sus helpers.

Los builders incluidos son `BuilderSqlite`, `BuilderMysql` y `BuilderPostgresql`. `Connector` elige el builder según el driver de PDO (`PDO::ATTR_DRIVER_NAME`): `sqlite`, `mysql` o `pgsql`.

**Clasificación**
- **API estable de uso:** `Connector::registerBuilder()`.
- **API de extensión interna:** [`Irbis\Common\Interfaces\QueryInterface`](../../Common/Interfaces/QueryInterface.php).
- **Ejemplo recomendado:** usar `BuilderSqlite` como referencia solo después de adaptar su contrato al motor objetivo.
- **No disponible:** no existe `BuilderMssql` ni soporte confirmado de SQL Server/MSSQL.

---

# Inicialización y delimitadores de identificadores

Todo builder debe inicializar el delimitador de identificadores antes de generar SQL. El método
`initQueries()` de [`BuilderSqlite`](BuilderSqlite.php) establece `"` y también devuelve la
sentencia `PRAGMA foreign_keys = ON;`; [`BuilderMysql`](BuilderMysql.php) establece `` ` ``;
[`BuilderPostgresql`](BuilderPostgresql.php) establece `"`.

Connector crea el builder elegido por el driver y después llama a `initQueries()` antes de
continuar con el uso de la conexión, como se confirma en
[`Connector::__construct()`](../Connector.php). Este es el flujo normal:

```php
$this->builder = $this->__validateBuilder($driver);
$this->execs($this->builder->initQueries());
```

Por tanto, crear una instancia de un builder mediante `new BuilderMysql()` o `new
BuilderPostgresql()` no es suficiente por sí mismo para configurar el quoting global:
`initQueries()` debe haberse llamado explícitamente. De la misma manera, crear directamente
`new BuilderSqlite()` no configura `DEFAULT_QUOTE` hasta ejecutar `initQueries()`. Las sentencias
generadas antes de esa inicialización pueden caer en el valor anterior de `DEFAULT_QUOTE` o en
el valor predeterminado `"` usado por [`str_quote()`](../../Common/Tools/Functions.php).

Los helpers compartidos son:

- [`str_quote()`](../../Common/Tools/Functions.php): cita un identificador simple, como una
  tabla o una columna.
- [`str_dot_quote()`](../../Common/Tools/Functions.php): cita rutas con puntos y conserva `*`.
  Es adecuado para `tabla.columna`, `tabla.*` y referencias con prefijo de tabla.

```php
str_quote('users');        // identificador simple
str_dot_quote('users.id'); // tabla.columna
str_dot_quote('*', 'users'); // users.* si ya se inicializó el builder
```

El resultado concreto depende del delimitador activo. Por ejemplo, con el builder MySQL activo
el resultado puede ser `` `users`.`id` ``; con SQLite o PostgreSQL puede ser `"users"."id"`.
Estos helpers no realizan validación específica de nombres en tiempo de ejecución.

Las rutas DML y DDL reutilizan esos helpers: inserción, actualización, selección y eliminación;
creación y definición de columnas; cláusulas JOIN; restricciones UNIQUE; claves foráneas; y
tablas y relaciones ManyToMany. Esta reutilización confirma la separación entre la generación
de identificadores y la sintaxis propia de cada motor.

`DEFAULT_QUOTE` es una variable global compartida por el proceso y representa el delimitador del
motor activo. No debe asumirse seguro mantener varios builders o conexiones activas de motores
diferentes simultáneamente sin una estrategia explícita de contexto que restablezca el
delimitador antes de cada generación de SQL. Los builders MySQL y PostgreSQL están presentes,
pero su ejecución todavía no está validada por el proyecto; esta nota describe únicamente el
estado de inicialización comprobable en el código.

---

# Implementar un builder

1. Crea una clase que implemente `QueryInterface`. En el código actual, `Connector::__validateBuilder()` crea el builder con `new self::$builders[$driver]()`; no pasa el propio `Connector` ni cualquier argumento al constructor.

Por ello, un constructor obligatorio con `PDO` no es compatible hoy:

```php
class BuilderOracle implements QueryInterface
{
    public function __construct(private PDO $pdo) {}
}
```

Ese ejemplo no funciona con el flujo actual. Hasta cambiar `Connector` para pasar explícitamente una instancia PDO, el builder nuevo debe tener constructor vacío o usar otro mecanismo compatible. `QueryInterface` define el contrato; el constructor PDO no forma parte de ese contrato.

2. Implementa los métodos de `QueryInterface`:
   - `initQueries()`: sentencias de arranque. Devuelve `[]` si el motor no necesita ninguna.
   - `insertedIds()`: calcula los IDs insertados a partir del último ID, según el motor.
   - `selectQuery()` debe aceptar el argumento `joins` y preparar la cláusula FROM.
   - `insertQuery()`, `selectQuery()`, `updateQuery()`, `deleteQuery()`: respetan el parámetro `$statement`.
   - `bindModel()`: crea la tabla del modelo y sus relaciones.

Las firmas deben coincidir exactamente con [`Irbis\Common\Interfaces\QueryInterface`](../../Common/Interfaces/QueryInterface.php). Una clase con nombres o parámetros distintos no implementará correctamente el contrato.

3. Agrega los helpers privados que necesites. `BuilderSqlite` es la implementación con runtime comprobado y contiene, entre otros, quoting, placeholders, compilación de WHERE/ORDER/paginación, definiciones de columnas, claves foráneas, tablas ManyToMany y comprobación de tablas. MySQL y PostgreSQL tienen helpers propios equivalentes y coinciden en el contrato público; no implica que estén validados en ejecución.

---

# Registrar un builder

```php
Connector::registerBuilder('oci', BuilderOracle::class);
```

Debe ejecutarse antes de la primera conexión, porque `Connector` resuelve el builder en su constructor.

El registro usa el nombre que devuelve `PDO::ATTR_DRIVER_NAME`, no un nombre arbitrario:

```php
Connector::registerBuilder('sqlsrv', BuilderMssql::class);
```

Este fragmento **no declara soporte MSSQL**. Faltaría verificar el driver real de PDO, una implementación de `QueryInterface` y el constructor de integración.

---

# Reglas

- **`$statement = false`**: puede devolver SQL con valores literales. **`$statement = true`**: debe devolver `[sql, params]` con placeholders.
- **Prepared statements:** los valores deben pasar por placeholders cuando `$statement` sea `true`; los nombres de tabla, columnas y operadores no deben interpolarse sin quoting.
- **Identificadores**: entre comillas del motor, con el helper de quoting correspondiente.
- **JOINs**: `RecordSet` entrega descriptores semánticos con esta forma:
  ```php
  [
      'type' => 'LEFT',
      'table' => 'actors',
      'fields' => [['name' => 'name', 'column' => 'name']],
      'relation' => 'actor',
      'join_model' => 'Actors',
      'local' => ['table' => '{{base}}', 'column' => 'actor'],
      'foreign' => ['table' => 'actors', 'column' => 'id'],
  ]
  ```
  `{{base}}` representa la tabla base de `selectQuery()`. El builder debe resolverlo, validar el tipo permitido y citar tablas/columnas sin confiar en un SQL recibido.
- **ManyToMany**: `RecordSet::executeNmSelect()` ejecuta `selectQuery(..., statement=true)` con un descriptor INNER JOIN a la tabla intermedia. La consulta completa se prepara en PDO; no debe devolver SQL sin placeholders si el consumidor pidió statement.
- **DDL**: `bindModel()` crea tabla, columnas, UNIQUE, claves foráneas y, cuando corresponde, tablas intermedias. También debe verificar dependencias y rechazar una tabla existente o rebuild según su semántica documentada.
- **`bindModel`**:
  - Crea columnas para las propiedades con `store`, y `UNIQUE` para las marcadas como `unique`.
  - Para ManyToOne, verifica con `tableExists` que el modelo destino exista y lanza `OrmException` si no.
  - Para ManyToMany, crea la tabla intermedia después de la tabla origen.
  - Contrato público: `bindModel(Connector $connector, Backbone $backbone, bool $rebuild=false, ?Schema $schema=null)`.
  - Normal (`rebuild=false`) exige que la tabla no exista. Rebuild (`rebuild=true`) es una responsabilidad adicional del builder.
- **Sin `DEFAULT`**: los valores por defecto los maneja el ORM, no el motor.
- **`REF_TYPE`** (solo MySQL y PostgreSQL): debe coincidir con el tipo del `id` referenciado (`INT UNSIGNED` en MySQL, `BIGINT` en PostgreSQL). SQLite usa `INTEGER` directamente.
- **Columna `id`**: `Model` la declara con `oSQL: ':ID'`. En `columnDefinition` el builder reemplaza ese token por `private const ID`, que contiene la definición completa (tipo y constraints). Así `id` pasa por el flujo normal de columnas.
- **Tipos no soportados**: lanza `InvalidArgumentException`.

## Diferencias conocidas entre motores

| Aspecto | SQLite | MySQL | PostgreSQL |
|---|---|---|---|
| `id` | `INTEGER PRIMARY KEY AUTOINCREMENT` | `INT UNSIGNED AUTO_INCREMENT PRIMARY KEY` | `BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY` |
| Clave de relación | `INTEGER` | `INT UNSIGNED` | `BIGINT` |
| Identificadores | dobles comillas | comillas invertidas o según configuración | dobles comillas |
| `ILIKE` | se convierte a `LIKE` | depende del collation | usa `ILIKE` nativo |
| Inserción ignorada | `INSERT OR IGNORE` | `INSERT IGNORE` | `ON CONFLICT DO NOTHING` |
| Inicio | ejecuta `PRAGMA foreign_keys = ON` | sin sentencias iniciales adicionales confirmadas | sin sentencias iniciales adicionales confirmadas |
| Estado | validado | presente, no validado | presente, no validado |

### Contrato de bind/rebuild

**Ejemplo para agentes consumidores**

```php
RecordSet::bind('Curso');                           // normal en main
RecordSet::bind('Curso', true);                     // SQLite rebuild en main
RecordSet::bind('Curso', false, $tenantSchema);     // DDL en schema explícito
```

`RecordSet::bind(string $model, bool $rebuild=false, ?Schema $schema=null)` delega al builder registrado por el DSN. Sin schema fuerza `main`; con schema activa el esquema explícitamente sin cambiar el default del `Connector`. La implementación SQLite:

- falla normal si la tabla ya existe;
- falla rebuild si la tabla no existe;
- crea una snapshot `TEMP` y comienza una transacción;
- conserva por nombre las columnas comunes y sus valores compatibles;
- valida columnas nuevas/required, `NULL`, tipos SQLite, grupos `UNIQUE`, claves foráneas y `foreign_key_check`;
- elimina la snapshot y hace commit; ante error hace rollback, elimina la snapshot y restaura `PRAGMA foreign_keys`.

Rebuild no permite una transacción activa al comenzar, incluso con `Schema`, y por eso no usa
el mismo camino por savepoint que un bind normal anidado. Las columnas eliminadas no se
restauran, las nuevas required abortan si existen filas y las nuevas opcionales quedan `NULL`.
Debe existir respaldo externo antes de usarlo en producción.

**Ejemplo para extensores de builder**

```php
public function bindModel(
    \Irbis\Orm\Connector $connector,
    \Irbis\Orm\Backbone $backbone,
    bool $rebuild = false,
    ?\Irbis\Orm\Types\Schema $schema = null
): void {
    // bind normal: no modificar una tabla existente
    // rebuild: implementar explícitamente o rechazar con OrmException
}
```

Un builder nuevo que declare soporte de rebuild debe documentar y probar su propia semántica; no se infiere del comportamiento SQLite. MySQL y PostgreSQL actuales rechazan rebuild con `OrmException` y, por tanto, no deben describirse como implementados o validados.

## Contrato de esquema

`QueryInterface` incluye `attachSchemaQuery(Schema $schema)` y el último argumento opcional `?Schema $schema = null` en las operaciones DML:

```php
public function attachSchemaQuery(Schema $schema): string|array;
public function insertQuery(..., ?Schema $schema = null): string|array;
public function selectQuery(..., bool $statement = false, ?Schema $schema = null): string|array;
public function updateQuery(..., bool $statement = false, ?Schema $schema = null): string|array;
public function deleteQuery(..., bool $statement = false, ?Schema $schema = null): string|array;
```

Las firmas completas están verificadas en [`Irbis\Common\Interfaces\QueryInterface`](../../Common/Interfaces/QueryInterface.php).

- SQLite implementa `attachSchemaQuery()` como `ATTACH DATABASE ? AS "<alias>"` con el URL como parámetro. `Connector::activateSchema()` valida el adjunto antes de que el `RecordSet` use el scope.
- SQLite califica tablas, columnas y tablas de JOIN/pivote con el alias capturado.
- MySQL y PostgreSQL reciben el mismo objeto `Schema` y califican nombres como `alias.table`, pero `attachSchemaQuery()` no ejecuta un equivalente `ATTACH`; el motor debe proporcionar el catálogo/namespacing real.
- Los descriptores JOIN y las operaciones ManyToMany deben recibir el mismo `Schema` que el `RecordSet`. Un builder no debe resolver un default global dentro de su método DML.
- Un builder extensible debe seguir usando placeholders para valores cuando `statement=true`; solo los identificadores seguros y validados pueden calificar SQL.

Ejemplo de extensión:

```php
public function selectQuery(
    string $table,
    array $joins = [],
    array $fields = ['*'],
    array $where = [],
    ?array $order = null,
    ?int $limit = null,
    ?int $offset = null,
    bool $statement = false,
    ?Schema $schema = null
): string|array {
    $qualified = $schema
        ? str_dot_quote($schema->alias.'.'.$table)
        : str_quote($table);

    // Implementar el resto del dialecto y placeholders del motor.
}
```

**Bind main y scoped:**

- `RecordSet::bind($model)` usa `false` internamente: fuerza `main` y nunca captura `Connector::getSchema()`.
- `RecordSet::bind($model, $rebuild, $schema)` pasa el `Schema` al builder y activa SQLite explícitamente. Esta activación no convierte el schema en el default del `Connector`.
- En SQLite, el bind scoped verifica `tenant.sqlite_master`, califica DDL y tablas pivote, usa `PRAGMA tenant.table_info(...)` y `PRAGMA tenant.foreign_key_check`, y mantiene las referencias locales dentro del schema adjunto. `main` y la base adjunta pueden coexistir.
- MySQL y PostgreSQL reciben el objeto scope en la firma, pero su implementación de bind/rebuild no está validada en ejecución. No declarar que las rutas de runtime o DDL funcionan hasta realizar pruebas reales.

**Limitaciones SQLite:** las claves foráneas entre bases adjuntas no están implementadas ni validadas. Además, el attachment tiene lifetime con la conexión; `resetSchema()` no desadjunta ni garantiza que un URL ya adjunto pueda cambiar.

## Límites y trabajo pendiente

- SQLite es el único motor validado por el proyecto.
- MySQL y PostgreSQL tienen constructores vacíos y firmas/contrato público ahora coincidentes con `QueryInterface`; no están validados en ejecución.
- MySQL y PostgreSQL rechazan `$rebuild=true` y rechazan enlazar una tabla existente con `OrmException`; el comportamiento normal de bind no está validado por una ejecución real.
- No se ha demostrado que las relaciones ManyToMany funcionen en MySQL ni PostgreSQL.
- Muchos operadores, formatos de IDs y rutas de relaciones entre motores siguen siendo trabajo pendiente o requieren verificación integrada. Esta documentación no debe presentar como probado ningún caso no ejecutado.
- `BuilderSqlite` conserva estado privado (`table`, `joins`, `statement`) para la construcción de una operación. Cada método DML restablece `joins` y `statement`; `insertQuery`, `updateQuery` y `deleteQuery` restablecen también `table`. No describirlo como stateless.
- No existe soporte MSSQL comprobado. El registro debe usarse únicamente con un driver PDO real y una implementación verificada.

---
