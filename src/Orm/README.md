[← Atrás](../../README.md)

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

## Contenido del documento<!-- omit in toc -->

- [Configuración](#configuración)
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

`RecordSet::bind()` enlaza un modelo: crea su tabla si no existe. Llámalo una vez por modelo, por ejemplo al arrancar la aplicación.

```php
use Irbis\Orm\RecordSet;

RecordSet::bind('Actors');  // crea la tabla 'actors' si no existe
RecordSet::bind('Users');   // Users apunta a Actors: Actors debe enlazarse primero
```

- Usa `CREATE TABLE IF NOT EXISTS`, así que es seguro llamarlo en cada arranque.
- **No modifica tablas existentes.** Si agregas una propiedad a un modelo, su columna no aparece. Los cambios de estructura se aplican a mano.
- El destino de un `ManyToOne` debe estar enlazado antes. Si no, lanza `OrmException`.
- La tabla intermedia de un `ManyToMany` se crea al enlazar el segundo de los dos modelos.

---

# class RecordSet

```php
$cursos = new RecordSet('Curso');     // trabaja con un modelo ya enlazado
$cursos = RecordSet::bind('Curso');   // enlaza (si hace falta) y devuelve el RecordSet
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

Asignar o leer una propiedad que no existe en el modelo lanza `OrmException`. Así detectas errores de nombre al momento:

```php
$curso->nombre; // OrmException: property nombre not defined for model Curso
```

---

# Relaciones

Las relaciones se declaran con `'Modelo(propiedad)'`: `propiedad` es el nombre de la propiedad en el **otro** modelo que apunta de vuelta.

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

1. **Motores:** SQLite es el motor validado. A la fecha de este documento, en MySQL fallan las relaciones ManyToMany al vincular, y PostgreSQL no está validado.
2. **Sin transacciones automáticas:** `save()` puede ejecutar varias sentencias (el registro, las claves foráneas y las relaciones). Si una falla, las anteriores ya quedaron escritas.
3. **`unique` es compuesto:** todas las propiedades con `unique` forman una sola restricción `UNIQUE(a, b)`. No es posible declarar una restricción única por propiedad.
4. **Borrado en cascada:** `ManyToOne` usa `CASCADE` por defecto. Borrar el padre borra los hijos.
5. **OneToMany con ids de hijos ya asociados (caso conocido, pendiente de corrección):** asignar ids de hijos que ya pertenecen al padre puede borrarlos en vez de conservarlos. Mientras tanto, crea hijos nuevos desde la asignación o usa `select()` sobre la relación. Ver [OneToMany](#onetomany).
6. **`retrieve` debe ser idempotente:** se ejecuta en cada lectura.
