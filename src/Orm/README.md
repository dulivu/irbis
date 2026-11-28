[← Atrás](../../README.md)
 [Navegación: README del paquete] | [Builders](Builders/README.md) | [Model](Model/README.md)

# Irbis\Orm<!-- omit in toc -->

ORM ligero para modelos PHP. Declaras cada modelo como una clase con atributos y el ORM se encarga de crear la tabla, consultar, insertar, actualizar, eliminar y manejar relaciones entre modelos.

El uso se apoya en dos clases:

- **`RecordSet`**: colección de registros. Es el punto de entrada para consultar e insertar.
- **`Record`**: un registro individual. Sus propiedades se usan como atributos (`$curso->name`).

**Motor validado:** SQLite. MySQL y PostgreSQL no están validados (ver [Notas y limitaciones](#notas-y-limitaciones)).

**Nivel de acoplamiento:** Alto
- `Irbis\Server` - Configuración de conexión (estado del servidor)
- `Irbis\App\Controller` - Los modelos se localizan en la carpeta `Models/` de cada aplicación
- `Irbis\Common\Tools` - JSON y helpers (`is_assoc`, `str_camel_to_snake`)
- `Irbis\Common\Exceptions` - `OrmException`

**Arquitectura de ejecución**
- [`RecordSet`](RecordSet.php) es el consumidor confirmado de `QueryInterface` y prepara las consultas, placeholders y asociaciones.
- [`Record`](Record.php) delega `update`, `delete` y la ejecución de JOINs en su `RecordSet`; no genera SQL directamente.
- `RecordSet` traduce nombres de propiedad a nombres de columna en insert, update, select, filtros, orden y lectura de filas.
- Los JOINs se representan como descriptores semánticos `type/table/fields/local/foreign/join_model`; los builders resuelven esas estructuras y generan SQL citado.
- Una selección ManyToMany usa un descriptor JOIN a la tabla intermedia y se ejecuta como prepared statement.

## Contenido del documento<!-- omit in toc -->

- [Configuración](#configuración)
- [Transacciones y savepoints](#transacciones-y-savepoints)
- [Esquemas y scope](#esquemas-y-scope)
- [Declarar un modelo](#declarar-un-modelo)
  - [Tipos de propiedad](#tipos-de-propiedad)
  - [Parámetros comunes](#parámetros-comunes)
  - [Hooks store y retrieve](#hooks-store-y-retrieve)
  - [Métodos del modelo](#métodos-del-modelo)
- [Crear tablas con bind](#crear-tablas-con-bind)
- [class RecordSet](#class-recordset)
  - [Consultar](#consultar)
  - [Condiciones where](#condiciones-where)
  - [Insertar](#insertar)
  - [Actualizar](#actualizar)
  - [Eliminar](#eliminar)
  - [Recorrer y utilidades](#recorrer-y-utilidades)
- [class Record](#class-record)
- [Relaciones](#relaciones)
  - [ManyToOne](#manytoone)
  - [OneToMany](#onetomany)
  - [ManyToMany](#manytomany)
- [Notas y limitaciones](#notas-y-limitaciones)

---

## Contenido relacionado<!-- omit in toc -->
- [Builders](Builders/README.md) - Contrato de extensión SQL, registro de drivers y diferencias entre motores.
- [Model](Model/README.md) - Clases `Method` y `Property`, y los tipos de propiedad declarados.

---

# Configuración

La conexión se toma de la clave `database` del estado del servidor y se abre una sola vez (singleton) en el primer uso.

```php
// estado del servidor, clave 'database'
[
    'dsn'  => 'sqlite:/ruta/a/database.db3',
    'user' => null,
    'pass' => null,
    'attr' => null,
]
```

El driver se detecta desde el DSN: `sqlite`, `mysql` o `pgsql`.

---

# Transacciones y savepoints

[`Irbis\Orm\Connector`](Connector.php) añade sobre PDO operaciones explícitas de savepoint:

```php
public function savepoint(string $name): bool;
public function rollBack(string $savepoint = ''): bool;
public function release(string $name): void;
public function withSavepoint(string $name, callable $operation): mixed;
```

`Irbis\Server::dispatch()` es el propietario confirmado de la transacción externa de una petición:
abre la transacción antes de despachar y ejecuta `commit()` o `rollBack()` según el estado de la
respuesta. Los controladores no deben cerrar esa transacción con commit o rollback completo salvo
que estén deliberadamente gestionando una operación que posea una transacción externa propia.
Commit completo persiste el trabajo de la transacción exterior; rollback completo descarta ese
trabajo.

La sintaxis válida para un nombre de savepoint es `/^[A-Za-z_][A-Za-z0-9_]*$/D`: debe comenzar
por una letra ASCII o `_`, y puede continuar con letras, dígitos ASCII o `_`. Un nombre inválido
lanza `InvalidArgumentException`.

- `savepoint($name)` crea el savepoint y requiere una transacción activa. Sin ella lanza
  `LogicException`.
- `rollBack($name)` revierte las operaciones realizadas desde ese savepoint, pero conserva las
  operaciones anteriores dentro de la transacción exterior. Sin nombre ejecuta el rollback
  completo de PDO y devuelve `false` si no hay transacción activa.
- `release($name)` libera el savepoint dentro de la transacción exterior. **No hace commit:** los
  cambios pueden seguir formando parte de la transacción y serán confirmados por el commit final
  del `Server` o por otro commit deliberado. También requiere una transacción activa.
- `withSavepoint($name, $operation)` crea el savepoint, ejecuta el `callable`, libera el
  savepoint en éxito y devuelve su resultado. Ante una excepción revierte hasta el savepoint,
  libera el marcador y vuelve a lanzar la excepción original. Si rollback o release fallan,
  lanza una `RuntimeException` que describe el fallo de limpieza y conserva la excepción original
  en `previous`. El rollback y release internos son una compensación por la excepción, no un
  commit ni el cierre de la transacción exterior.

Ejemplo dentro de una acción de controlador:

```php
#[Action('/invoice/process')]
final public function processInvoice($request)
{
    $facturas = $request->input('facturas', []);
    $connector = \Irbis\Orm\Connector::instance();

    $connector->withSavepoint('facturas', function () use ($facturas) {
        $facturasSet = new \Irbis\Orm\RecordSet('SunatInvoice');
        foreach ($facturas as $factura) {
            $facturasSet->insert($factura);
            // operaciones adicionales que deban revertirse juntas
        }
    });

    return 'Facturas procesadas';
}
```

El ejemplo supone que el `Server` ya abrió la transacción exterior de la petición y que `SunatInvoice`
es un modelo real registrado en la aplicación. `withSavepoint()` no inicia una transacción por sí
mismo.

**Soporte de drivers:** el comportamiento de los savepoints fue comprobado con SQLite en
[`tests/TransactionSqlite.php`](../../tests/TransactionSqlite.php). La sintaxis usa
`SAVEPOINT`, `ROLLBACK TO SAVEPOINT` y `RELEASE SAVEPOINT`; MySQL, PostgreSQL y otros drivers pueden
soportarla, pero no se ha declarado ni probado aquí su semántica integrada con el framework.
El proyecto no incluye `BuilderMssql` ni soporte confirmado de SQL Server/MSSQL.

---

# Esquemas y scope

`Irbis\Orm\Types\Schema` identifica un alcance SQL. Un esquema tiene un alias seguro y una URL opcional:

```php
use Irbis\Orm\Connector;
use Irbis\Orm\Types\Schema;
use Irbis\Orm\RecordSet;

$tenant = new Schema('tenant', '/srv/irbis/tenants/acme.db3');
$connector = Connector::instance();

$connector->setSchema($tenant);       // activa SQLite y fija el default
$tenantUsers = new RecordSet('Users'); // captura el default

$connector->activateSchema($tenant); // adjunta sin cambiar getSchema()
$connector->resetSchema();            // vuelve a main para nuevos RecordSet
```

El constructor rechaza aliases reservados `main`/`temp` y nombres que no sean identificadores SQL seguros. No configura ni activa una conexión por sí mismo.

`Connector::setSchema(Schema)` activa el esquema y luego lo guarda como default. `activateSchema(Schema)` solo activa. `getSchema()` devuelve el default actual y `resetSchema()` lo elimina; no cambia el scope ya capturado por un `RecordSet`.

`RecordSet(string $name, Schema|string|false|null $schema = null)` resuelve el alcance al construirse:

| Argumento | Comportamiento |
|---|---|
| `null` | Captura `Connector::getSchema()` |
| `false` | Fuerza la base `main` |
| `Schema` | Activa ese esquema explícito y congela ese objeto |
| `string` | Ejecuta `new Schema($string)`; con SQLite exige luego una URL y rechazará un string aislado |

```php
new RecordSet('Users');                 // default actual
new RecordSet('Users', false);          // fuerza main
new RecordSet('Users', $tenant);        // explícito
new RecordSet('Users', 'tenant');       // crea Schema('tenant') sin URL
```

El alcance queda congelado en `RecordSet::$schema`. `filter()` crea un nuevo conjunto conservando ese alcance. Los `Record` creados mantienen el alcance de su conjunto; al leer y guardar `ManyToOne`, `OneToMany` y `ManyToMany`, las relaciones crean `RecordSet` con el mismo scope. El builder propaga el scope a filtros, SELECT/INSERT/UPDATE/DELETE, JOIN y la tabla pivote ManyToMany.

En SQLite, `Schema::attach()` llama a `attachSchemaQuery()`, que devuelve `[sql, params]` para `ATTACH DATABASE ? AS <alias>`. Cada conexión se registra una sola vez por combinación alias+URL mediante un `WeakMap` enlazado a la instancia `Connector`. Reusar el mismo alias con otra URL en esa conexión lanza `PDOException`. La entrada termina con la conexión si el `WeakMap` deja de alcanzarla. `resetSchema()` no desadjunta bases ya adjuntas ni cambia de forma independiente las conexiones.

- SQLite: califica tablas como `<alias>.<tabla>` y adjunta la URL.
- MySQL/PostgreSQL: `attachSchemaQuery()` no realiza `ATTACH`; el ámbito solo califica tablas/objetos por alias.
- SQLite requiere una URL no vacía para adjuntar. Pasar `new RecordSet('Users', 'tenant')` prepara `Schema('tenant', null)` y será rechazado.
- `Schema::fromBasePath($alias, $relativeUrl)` requiere una ruta relativa a `BASE_PATH`. Rechaza absoluta, traversal `..`, NUL, directorios padres fuera de `BASE_PATH` y objetivos que escapen por symlinks. El archivo objetivo puede no existir; el directorio padre debe existir.
- Ejemplo seguro:
  ```php
  $tenant = Schema::fromBasePath('tenant_acme', 'tmp/acme.db3');
  ```
- Alias/URL no son entrada HTTP segura por sí mismos. La aplicación debe resolverlos desde datos administrativos después de autenticar y autorizar al usuario.
- No se gestiona una clave de alias o URL en `state.ini`; no se agregaron cambios al formato de `state.ini`.
- Las entradas adjuntas mantienen su lifetime con la conexión. Pueden seguir adjuntas hasta que esa conexión deje de usarse; `resetSchema()` solo elimina el default.

Ejemplo de resolución en una acción autenticada (el alias y URL deben provenir de configuración autorizada, no del request):

```php
#[Action('/tenant/users', constraints: Auth::class)]
final public function users($request)
{
    $tenant = $request->user->tenant; // dato ya resuelto tras autenticar
    $schema = new Schema($tenant->alias, $tenant->databaseUrl);

    $users = new RecordSet('Users', $schema);
    return $users->select();
}
```

**Limitaciones conocidas**

- No se afirma soporte seguro de claves foráneas SQLite cruzadas entre bases adjuntas: una tabla creada con referencia a otra base requiere el comportamiento específico de SQLite y no está implementada ni validada por el framework. Mantenga relaciones de clave foránea dentro del mismo alcance hasta verificar una prueba real.
- El reset del scope no desadjunta bases SQLite ni inicia una operación transaccional global. Cada `RecordSet` congelado puede seguir usando su objeto adjunto dentro de la misma conexión.
- `--schema` y `--schema_url` son opciones exclusivas de `bind`; no cambian el esquema general ni se persisten como estado.

---

# Declarar un modelo

Un modelo es una clase en la carpeta `Models/` de tu aplicación, con el mismo nombre que la clase (`Models/Users.php` → `Users`).

- Extiende `Irbis\Orm\Model`. La clave primaria `id` ya viene incluida, no la declares.
- Cada propiedad pública con un atributo es una columna. Sin atributo, es solo una propiedad PHP.
- Debe tener al menos una propiedad además de `id`.
- La tabla se llama igual que el modelo en snake_case (`Curso` → `curso`).

```php
<?php
namespace IrbisApps\Base\Models;
use Irbis\Orm\Model;
use Irbis\Orm\Model\Properties\Varchar;
use Irbis\Orm\Model\Properties\ManyToOne;

class Users extends Model {
    #[ManyToOne('Actors')]
    public $actor_id;

    #[Varchar(required:true)]
    public $email;

    #[Varchar(required:true, store:'encrypt')]
    public $password;

    // hook 'store': recibe ($registro, $valor) y devuelve lo que se guarda
    public function encrypt($record, string $value): string {
        return password_hash($value, PASSWORD_DEFAULT);
    }
}
```

## Tipos de propiedad

| Atributo | Valor en PHP | Columna SQLite | Notas |
|---|---|---|---|
| `Integer(length=11)` | `int` | `INTEGER` | `length` no se aplica en SQLite |
| `Boolean` | `bool` | `INTEGER` (1/0) | Acepta `true`/`false` o `1`/`0`. `null` se guarda como `false`; un valor no booleano (p. ej. `'abc'`) lanza `OrmException` |
| `Varchar(length=255)` | `string` | `VARCHAR(length)` | |
| `Text` | `string` | `TEXT` | |
| `Double` | `float` | `REAL` | Clase `Double` en `Properties/Double.php` |
| `Decimal(precision=10, scale=2)` | `float` | `NUMERIC(p, s)` | Valida el rango al guardar |
| `Date` | `DateTime` | `DATE` | Guarda `Y-m-d`. Acepta string o `DateTime` |
| `Time` | `DateTime` | `TIME` | Guarda `H:i:s` |
| `DateTime` | `DateTime` | `DATETIME` | Guarda `Y-m-d H:i:s`. Un string vacío se guarda como `null` |
| `Json` | `array` | `TEXT` | Asignas un array y lo lees como array |
| `ManyToOne('Modelo')` | `Record` | `INTEGER` + clave foránea | Ver [Relaciones](#relaciones) |
| `OneToMany('Modelo(prop)')` | `RecordSet` | Sin columna | Ver [Relaciones](#relaciones) |
| `ManyToMany('Modelo(prop)')` | `RecordSet` | Tabla intermedia | Ver [Relaciones](#relaciones) |

```php
#[Integer(label:'Edad')]
public $edad;

#[Boolean(default:true)]
public $activo;

#[Decimal(precision:8, scale:2)]
public $precio;

#[Json]
public $preferencias;

#[DateTime(label:'Creado')]
public $creado;
```

## Parámetros comunes

Todos los atributos de propiedad aceptan:

| Parámetro | Por defecto | Descripción |
|---|---|---|
| `required` | `false` | Al guardar sin valor lanza `OrmException` |
| `unique` | `false` | Restricción `UNIQUE`. Ver [Notas](#notas-y-limitaciones) |
| `label` | `''` | Etiqueta para mostrar en formularios |
| `sequence` | `100` | Orden de las columnas (menor primero) |
| `readonly` | `false` | No se escribe en la base de datos, pero sí se puede asignar en memoria |
| `default` | `null` | Valor que se usa al insertar cuando el valor es `null` |
| `store` | `true` | `false` la excluye de la tabla. Un nombre de método transforma el valor antes de guardar |
| `retrieve` | `''` | Nombre de método que transforma el valor al leer |
| `oSQL` | `''` | SQL extra que se agrega al final de la columna. Solo lo usa SQLite; MySQL y PostgreSQL lo ignoran |

## Hooks store y retrieve

`store` y `retrieve` nombran un método del modelo con la firma `($registro, $valor)`. El método devuelve el valor transformado.

- `store` se ejecuta al asignar la propiedad, antes de guardar. En el ejemplo de `Users`, la contraseña se guarda como hash.
- `retrieve` se ejecuta en **cada lectura**. Debe ser idempotente: aplicar la transformación dos veces debe dar el mismo resultado.

## Métodos del modelo

Cualquier método público del modelo se llama desde el registro. El registro llega como primer argumento:

```php
class Curso extends Model {
    // ...
    public function resumen($record, string $prefijo = ''): string {
        return $prefijo.$record->name.' ('.$record->alumnos->count().' alumnos)';
    }
}

$cursos->select(22);
echo $cursos[0]->resumen('Curso: '); // "Curso: Mates (4 alumnos)"
```

---

# Crear tablas con bind

`RecordSet::bind(string $model, bool $rebuild = false, ?Schema $schema = null): RecordSet` enlaza un modelo. La firma fue comprobada en [`RecordSet`](RecordSet.php). Sin `rebuild`, crea la tabla si no existe; con `rebuild=true`, delega al builder una reconstrucción controlada.

```php
use Irbis\Orm\RecordSet;

RecordSet::bind('Actors');                 // crea 'actors' si no existe
RecordSet::bind('Users');                  // Users apunta a Actors: Actors debe existir
RecordSet::bind('Users', true);            // SQLite: reconstruye 'users'

$tenant = Schema::fromBasePath('tenant_acme', 'tmp/acme.db3');
RecordSet::bind('Users', false, $tenant); // DDL solo en tenant_acme
```

- Sin `Schema`, el bind fuerza el ámbito `main` internamente mediante `false`; no conserva ni captura `Connector::getSchema()`.
- Con `Schema`, el bind activa el esquema para esta operación y pasa el mismo objeto al builder. La activación no modifica el esquema por defecto: si `getSchema()` era `null`, continúa siendo `null`.
- En SQLite, un bind con scope usa `tenant.sqlite_master` para comprobar tablas, califica el DDL con `tenant.<tabla>`, usa referencias y claves locales, y crea una tabla pivote con alcance `tenant`.
- En rebuild SQLite, las consultas de estructura usan `PRAGMA tenant.table_info(...)`, el `foreign_key_check` usa `PRAGMA tenant.foreign_key_check` y la reconstrucción se ejecuta dentro del mismo scope.
- La misma conexión puede contener tablas `main` y adjuntas: un bind de scope no elimina ni reemplaza el bind principal.
- Sin rebuild, si la tabla ya existe lanza `OrmException`: no modifica su estructura.
- Con rebuild en SQLite, la tabla existente sí se reemplaza en una transacción. Conserva por nombre las columnas comunes; conserva el ID y los datos compatibles, pero las columnas que desaparecen del modelo no se restauran.
- Una nueva columna `required` aborta si hay filas existentes. Una nueva columna opcional queda `NULL`.
- Antes de reemplazar, SQLite valida también:
  - valores existentes `NULL` en columnas que pasaron a `required`;
  - compatibilidad de tipos existentes con el tipo declarado;
  - duplicados para restricciones `UNIQUE`;
  - valores huérfanos de claves foráneas `ManyToOne`;
  - `PRAGMA foreign_key_check` después de reconstruir.
- El rebuild usa una snapshot `TEMP`, desactiva temporalmente `foreign_keys`, reemplaza la tabla y restaura el valor anterior de `PRAGMA` en éxito o rollback.
- El rebuild, con o sin `Schema`, aborta si ya existe una transacción SQLite activa. Comprueba `inTransaction()` antes de empezar y por eso no puede utilizar una savepoint interna para envolver un rebuild anidado.
- Distinto al rebuild, las operaciones normales de bind SQLite usan una savepoint si detectan una transacción activa; si no hay transacción, crean una transacción propia y hacen commit/rollback.
- Ante validación o DDL fallido ejecuta `ROLLBACK`, elimina la snapshot y restaura `PRAGMA foreign_keys`. Esto limita el daño dentro de SQLite, pero no sustituye un respaldo externo.
- **No es una migración completa ni una garantía de producción:** debe respaldarse externamente antes de rebuild. No renombra columnas ni conserva columnas eliminadas.
- El destino de un `ManyToOne` debe estar enlazado antes. Si no, lanza `OrmException`.
- La tabla intermedia de un `ManyToMany` se crea al enlazar el segundo de los dos modelos.

**CLI:** `irbis bind <model> [--rebuild] [--schema ALIAS] [--schema_url PATH]` llama a `RecordSet::bind()`. La CLI carga `Server` y sus aplicaciones registradas, así que el modelo debe existir en esos controladores cargados. Ante modelo inexistente, tabla ya existente sin rebuild, tabla inexistente con rebuild o validación fallida, el comando muestra el error y devuelve código `1`. Ver [CLI](../Cli/README.md).

**Motores:** solo SQLite tiene implementación de rebuild y está comprobada por el autoverificador existente. MySQL y PostgreSQL rechazan rebuild con `OrmException`; sus binds normales siguen presentes pero no están validados por este documento.

---

# class RecordSet

```php
$cursos = new RecordSet('Curso');     // trabaja con un modelo ya enlazado
$cursos = RecordSet::bind('Curso');   // exige tabla inexistente; crea y devuelve el RecordSet
```

`RecordSet` extiende `ArrayObject`: se puede contar, indexar y recorrer.

## Consultar

`select()` carga registros desde la base de datos y los agrega al recordset:

```php
$cursos = new RecordSet('Curso');

$cursos->select();                          // todos
$cursos->select(22);                        // por id
$cursos->select([1, 2, 3]);                 // varios ids
$cursos->select('Mates');                   // por nombre (columna 'name')
$cursos->select(['name:like' => '%mat%']);  // condición completa

// select(where, orden, límite, desplazamiento)
$cursos->select(null, 'name desc', 10, 0);  // los 10 primeros, por nombre descendente
```

- Un número (o string numérico) busca por `id`. Cualquier otro string busca por `name`, así que el modelo debe tener esa propiedad.
- Si un registro ya está en el recordset, se reemplaza y no se duplica.
- Las propiedades pueden declarar `column` con [`Property`](Model/Property.php). `RecordSet` mapea `Property.name` ↔ `column` al:
  insertar y actualizar datos preparados;
  convertir filas de SQL a propiedades;
  convertir filtros y claves de JOIN;
  aplicar el orden;
  ejecutar `direct Record(id)`, que usa `preparedRaw()` para capturar la fila.

## Condiciones where

La clave es `'campo:operador'`. Sin operador se usa `=`.

| Operador | Ejemplo | Significado |
|---|---|---|
| (sin operador) o `=` | `'name' => 'Mates'` | Igual a |
| `!=`, `<>`, `>`, `>=`, `<`, `<=` | `'id:>' => 10` | Comparación |
| `like`, `not like` | `'name:like' => '%mat%'` | Patrón de texto |
| `in`, `not in` | `'id:in' => [1, 2, 3]` | Está en la lista. Una lista vacía con `in` no devuelve nada |
| `between`, `not between` | `'id:between' => [1, 10]` | Entre dos valores, inclusive. Requiere un arreglo de exactamente dos elementos |
| `is`, `is not` | `'email:is' => null` | Nulos |

`null` con `=` o `is` se traduce a `IS NULL`. Con `!=`, `<>` o `is not` se traduce a `IS NOT NULL`.

```php
// AND implícito: todas se cumplen
$cursos->select(['id:>' => 10, 'name:like' => '%mat%']);

// OR explícito entre condiciones
$cursos->select(['name:like' => '%mates%', 'OR', 'id:=' => 5]);

// grupos con paréntesis: (name LIKE '%mates%' OR id = 5) AND id > 1
$cursos->select([
    ['name:like' => '%mates%', 'OR', 'id:=' => 5],
    'AND',
    'id:>' => 1,
]);
```

## Insertar

```php
$cursos = new RecordSet('Curso');

$cursos->insert(['name' => 'Mates']);

// varios en una sola llamada
$cursos->insert(['name' => 'Física'], ['name' => 'Química']);

echo $cursos[0]->id;  // id asignado por la base de datos
```

- Los registros insertados quedan en el recordset. `insert()` siempre agrega; nunca reemplaza.

`select()` e `insert()` suman al mismo conjunto:

```php
$actors = new RecordSet('Actor');
$actors->select([1, 2]);              // agrega al conjunto esos elementos con ids
$actors->insert(['name' => 'Nuevo']); // crea un nuevo registro y lo agrega al conjunto

count($actors); // 3
```
- Las propiedades no enviadas usan su `default`.
- Una propiedad `required` sin valor lanza `OrmException`.

## Actualizar

```php
$cursos->select(22);

// registro individual: asignar y luego guardar
$cursos[0]->name = 'Matemáticas';
$cursos[0]->save();

// o en una sola línea
$cursos[0]->update(['name' => 'Matemáticas']);

// todo el recordset: los mismos valores para todos los registros
$cursos->update(['name' => 'Curso general']);
```

- `save()` hace `INSERT` si el registro es nuevo y `UPDATE` si ya existe.
- `update()` solo toma las claves que son propiedades del modelo. Las demás se ignoran.

## Eliminar

```php
$cursos->select(22);
$cursos[0]->delete();   // elimina el registro de la base de datos y del recordset

$cursos->select([5, 6]);
$cursos->delete();      // elimina TODOS los registros del recordset
```

Revisa qué contiene el recordset antes de llamar a `delete()` sin argumentos.

## Recorrer y utilidades

```php
$cursos->select();

count($cursos);                 // cantidad de registros
$cursos[0]->name;               // acceso por posición

foreach ($cursos as $curso) {
    echo "{$curso->id}: {$curso->name}\n";
}

$cursos->ids();                 // [1, 2, 3]
(string) $cursos;               // "[1,2,3]" (JSON de ids)
$cursos->contains($cursos[0]);  // true

// filter() devuelve un recordset nuevo, sin relación con el original
$recientes = $cursos->filter(fn($curso) => $curso->id > 2);
```

---

# class Record

```php
$curso = $cursos[0];

$curso->name;                        // lee
$curso->name = 'Nuevo nombre';       // asigna en memoria, todavía no guarda
$curso->save();                      // INSERT o UPDATE según corresponda

$curso->update(['name' => 'Otro']);  // asigna y guarda
$curso->delete();                    // elimina de la base de datos

$curso->debug();                     // ['model' => 'Curso', 'data' => [...]]
```

También puede capturar directamente un registro existente:

```php
$curso = new Record('Curso', 22);
$curso->name = 'Nuevo nombre';
$curso->save();
```

`Record(string|RecordSet $recordset, mixed $data_raw)` convierte el ID con `RecordSet::preparedRaw()`, que consulta por la propiedad `id` y vuelve a mapear las columnas SQL a propiedades.

Asignar o leer una propiedad que no existe en el modelo lanza `OrmException`. Así detectas errores de nombre al momento:

```php
$curso->nombre; // OrmException: property nombre not defined for model Curso
```

---

# Relaciones

Las relaciones se declaran con `'Modelo(propiedad)'`: `propiedad` es el nombre de la propiedad en el **otro** modelo que apunta de vuelta.

Los JOIN declarados con `#[Join(...)]` producen descriptores semánticos. `RecordSet::prepareJoinDescriptors()` convierte columnas de nombres de propiedad a nombres SQL, resuelve campos del modelo unido y mapea las filas de regreso. [`Join`](Model/Attributes/Join.php) define `type=LEFT`, la tabla destino, `local`, `foreign`, la relación y los campos a leer.

## ManyToOne

Muchos registros apuntan a uno. Se guarda el id en una columna. Por ejemplo, muchos `Users` pertenecen a un `Actors`.

```php
$users = new RecordSet('Users');
$users->select(7);
$user = $users[0];

$user->actor_id;                 // Record de Actors relacionado
$user->actor_id->name;           // propiedad de ese Actors

$user->actor_id = 3;             // asigna por id
$user->save();

$actors = new RecordSet('Actors');
$actors->select(3);
$user->actor_id = $actors[0];    // o por un Record existente

// crea el Actor y lo asigna en un paso
$user->actor_id = ['name' => 'Juan', 'email' => 'juan@mail.com'];
$user->save();
```

La clave foránea usa `ondelete` y `onupdate`, que por defecto son `CASCADE`:

```php
#[ManyToOne('Actors', ondelete:'SET NULL')]
public $actor_id;
```

Con el valor por defecto, borrar un `Actors` también borra sus `Users`.

Cuando una propiedad `ManyToOne` se lee con valor `null`, `ManyToOne::applyRead(null, $record)` devuelve `null` inmediatamente y no intenta cargar el modelo destino. Ver [`ManyToOne`](Model/Properties/ManyToOne.php).

## OneToMany

Un registro tiene muchos hijos. Se declara en el lado "uno", apuntando a la propiedad `ManyToOne` del hijo. `Actors` ya importa `OneToMany`; solo falta declarar la propiedad:

```php
// Models/Actors.php
#[OneToMany('Users(actor_id)')]
public $users;
```

```php
$actors = new RecordSet('Actors');
$actors->select(3);
$actor = $actors[0];

foreach ($actor->users as $user) {
    echo $user->email;
}

// crear hijos nuevos desde el padre, al guardar
$actor->users = [
    ['email' => 'ana@mail.com', 'password' => '123'],
];
$actor->save();

// quitar todos los hijos (se borran de la base de datos)
$actor->users = null;
$actor->save();

// agregar sin tocar los demás; escribe de inmediato, no necesita save()
$actor->users->select([9]);
```

- Asignar `null` o `[]` borra todos los hijos de la base de datos; no solo los desvincula.
- Para agregar sin reemplazar, usa `select()` sobre la relación. Siempre necesita condición: `select()` sin argumentos lanza `OrmException`.
- **Caso pendiente:** asignar ids de hijos que ya pertenecen al padre puede borrarlos en lugar de conservarlos. Ver [Notas y limitaciones](#notas-y-limitaciones).
- Para crear un hijo, insértalo desde el lado `ManyToOne` indicando la clave foránea:

```php
$users = new RecordSet('Users');
$users->insert(['email' => 'ana@mail.com', 'password' => '123', 'actor_id' => 3]);
```

## ManyToMany

Muchos a muchos. Se declara en ambos lados. El ORM crea una tabla intermedia `nm_<a>_<b>` con los nombres de las propiedades en orden alfabético (en este caso, `nm_alumnos_cursos`).

```php
// Models/Curso.php
class Curso extends Model {
    #[Varchar(label:'Nombre', required:true)]
    public $name;

    #[ManyToMany('Alumno(cursos)')]
    public $alumnos;
}

// Models/Alumno.php
class Alumno extends Model {
    #[Varchar(label:'Nombre', required:true)]
    public $name;

    #[ManyToMany('Curso(alumnos)')]
    public $cursos;
}
```

```php
RecordSet::bind('Curso');
RecordSet::bind('Alumno');   // aquí se crea la tabla nm_alumnos_cursos

$cursos = new RecordSet('Curso');
$cursos->select(22);

// asignar: reemplaza la lista completa al guardar
$cursos[0]->alumnos = [1, 2, 3, 4];
$cursos[0]->save();

// leer
foreach ($cursos[0]->alumnos as $alumno) {
    echo $alumno->name;
}

// agregar sin reemplazar; vincula de inmediato
$cursos[0]->alumnos->select([5]);

// quitar todos los vínculos (los alumnos no se borran); también vale un RecordSet vacío
$cursos[0]->alumnos = null;
$cursos[0]->save();

// insertar un curso con alumnos nuevos y existentes en una sola llamada
$cursos->insert([
    'name' => 'Lengua',
    'alumnos' => [
        ['name' => 'Jhon Doe'], // inserta un registro nuevo
        5, 6                    // vincula registros existentes
    ]
]);
```

---

# Notas y limitaciones

1. **Motores:** SQLite es el motor validado. MySQL y PostgreSQL coinciden con el contrato público de sus builders y con constructores vacíos, pero no están validados en ejecución. Sus bind normales y rebuild no deben considerarse probados.
2. **Sin transacciones automáticas:** `save()` puede ejecutar varias sentencias (el registro, las claves foráneas y las relaciones). Si una falla, las anteriores ya quedaron escritas.
3. **`unique` es compuesto:** todas las propiedades con `unique` forman una sola restricción `UNIQUE(a, b)`. No es posible declarar una restricción única por propiedad.
4. **Borrado en cascada:** `ManyToOne` usa `CASCADE` por defecto. Borrar el padre borra los hijos.
5. **OneToMany con ids de hijos ya asociados (caso conocido, pendiente de corrección):** asignar ids de hijos que ya pertenecen al padre puede borrarlos en vez de conservarlos. Mientras tanto, crea hijos nuevos desde la asignación o usa `select()` sobre la relación. Ver [OneToMany](#onetomany).
6. **`retrieve` debe ser idempotente:** se ejecuta en cada lectura.
7. **Operadores e IDs reales:** no todos los operadores documentados están validados en todos los motores. La generación de IDs insertados y las rutas ManyToMany requieren pruebas reales por motor y siguen sujetas a limitaciones conocidas.
8. **ManyToMany:** la selección usa `selectQuery` con JOIN preparado a la tabla intermedia. La vinculación, inserción y DDL pueden presentar casos pendientes; no se presenta soporte completo fuera de SQLite.
