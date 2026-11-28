[← Atrás](../README.md)

[Índice del framework](../../../README.md) | [Irbis\Orm](../README.md) | [Builders](../Builders/README.md)

# Irbis\Orm\Model<!-- omit in toc -->

Este documento describe las clases auxiliares del modelo: `Method` (métodos declarados en un modelo) y `Property` (base de cada propiedad), además de los tipos de propiedad disponibles en `Properties`.

Para el uso diario del ORM (consultas, insertar, relaciones) ver [Irbis\Orm](../README.md).

**Nivel de acoplamiento:** Alto
- `Irbis\Orm\Record` - Ejecuta los hooks de cada propiedad y los métodos del modelo
- `Irbis\Orm\RecordSet` - Usado por las propiedades de relación (`OneToMany`, `ManyToMany`, `ManyToOne`)
- `Irbis\Common\Exceptions` - `OrmException`

## Contenido del documento<!-- omit in toc -->

- [Method](#method)
- [Property](#property)
  - [Parámetros del constructor](#parámetros-del-constructor)
  - [Hooks](#hooks)
- [Tipos declarados en Properties](#tipos-declarados-en-properties)
- [Notas técnicas](#notas-técnicas)

---

# Method

Representa un método del modelo. Al declarar `Backbone` recorre los métodos de la clase del modelo con reflexión y apila una implementación por cada uno en un `Method`.

- `stack(callable $fn)`: agrega una implementación a la pila.
- `call(object $bind, array $args)`: saca la **última** implementación apilada, le pasa el registro como primer argumento y la ejecuta. Si la pila está vacía devuelve `null`.

Cada llamada trabaja sobre una copia del `Method` (`Backbone::getMethod` devuelve un clon), así que la pila original no se consume.

```php

Si `column` se establece, el nombre PHP y el nombre SQL pueden diferir. [`RecordSet`](../RecordSet.php) aplica la correspondencia `name` ↔ `column` en insert, update, select, filtros, orden, lectura de filas y capturas directas `new Record('Modelo', id)`.php
// Models/Curso.php
class Curso extends Model {
    public function resumen($record, string $prefijo = ''): string {
        return $prefijo.$record->name;
    }
}

$cursos = new RecordSet('Curso');
$cursos->select(22);
echo $cursos[0]->resumen('Curso: ');  // "Curso: Mates"


// Tres formas de insertar registros
// 1.
$set = new RecordSet('Curso');
$curso = $set->newRecord(['name'=>'Mates']);
$curso->save();
// 2. multiple inserción
$set = new RecordSet('Curso');
$set->insert(['name'=>'Mates'], ['name'=>'Lengua']);
// 2.1. alumnos devuelve un set hijo, 
// las inserciones se auto asocian al padre
$curso = $set[0];
$curso->alumnos->insert(['name'=>'Alumno1'])
// 3.
$curso = new Record('Curso');
$curso->name = 'Mates';
$curso->alumnos = [['name' => 'Alumno2']]
$curso->save();
```

- `Record::__call` busca el `Method` por nombre. Si no existe lanza `OrmException`.
- No hay encadenamiento: una llamada ejecuta una sola implementación, nunca llama a la del padre.

---

# Property

Clase base abstracta de todas las propiedades del modelo. Cada tipo (`Varchar`, `Integer`, `ManyToOne`, etc.) extiende esta clase y define su tipo en `$type`.

**Propiedades públicas:**
```php
public string $name;     // nombre de la propiedad en el modelo
public object $object;   // instancia del modelo; sirve para llamar a los métodos store/retrieve
public Types $type;      // tipo de la propiedad (enum Types)
```

## Parámetros del constructor

Todos los tipos aceptan estos parámetros con nombre (ver [Parámetros comunes](../README.md#parámetros-comunes)):

| Parámetro | Valor por defecto | Descripción |
|---|---|---|
| `required` | `false` | Obliga a tener valor al guardar |
| `unique` | `false` | Parte de la restricción `UNIQUE` compuesta de la tabla |
| `oSQL` | `''` | Fragmento SQL adicional para la columna |
| `label` | `''` | Etiqueta para formularios |
| `sequence` | `100` | Orden de aparición |
| `readonly` | `false` | Si es `true`, no se escribe en la base de datos |
| `default` | `null` | Valor cuando no se envía uno |
| `store` | `true` | `true` guarda tal cual. Un string nombra un método del modelo que transforma el valor antes de guardar. `false` no guarda la propiedad |
| `retrieve` | `''` | Nombre de un método del modelo que transforma el valor al leer |

## Hooks

La clase define cuatro hooks que los tipos sobrescriben. Se ejecutan en este orden:

| Hook | Cuándo | Qué hace por defecto |
|---|---|---|
| `ensureDefaultValue($record, $value)` | Al insertar (`RecordSet::prepareInsert`) | Si el valor es `null`, usa `default` |
| `computeStoredValue($record, $value)` | Antes de guardar | Si `store` es un string, llama al método del modelo con ese nombre |
| `ensureStoredValue($value)` | Último filtro antes de la base de datos | Devuelve el valor sin cambios |
| `computeRetrievedValue($record, $value)` | Al leer | Si `retrieve` tiene nombre, llama al método del modelo |

Un método de `store` o `retrieve` recibe `($record, $value)` y debe devolver el valor transformado.

```php
class Users extends Model {
    #[Varchar(required:true, store:'encrypt')]
    public $password;

    public function encrypt($record, string $value): string {
        return password_hash($value ?: str_unique_id(), PASSWORD_DEFAULT);
    }
}
```

---

# Tipos declarados en Properties

Cada tipo está en `Irbis\Orm\Model\Properties`. La columna **SQL** es la que genera el builder de SQLite; la columna **PHP** es el valor que recibes al leer.

| Clase | SQL (SQLite) | PHP | Parámetros propios |
|---|---|---|---|
| `Boolean` | `INTEGER` | `bool` | `null` se guarda como `false`; un valor no booleano lanza `OrmException` |
| `Date` | `DATE` | `DateTime` | Un string vacío se guarda como `null` |
| `DateTime` | `DATETIME` | `DateTime` | Un string vacío se guarda como `null` |
| `Time` | `TIME` | `DateTime` | Un string vacío se guarda como `null` |
| `Decimal` | `NUMERIC(precision, scale)` | `float` | `precision = 10`, `scale = 2` |
| `Double` | `REAL` | `float` | Ver nota 1 |
| `Integer` | `INTEGER` | `int` | `length = 11` (ignorado en SQLite). Valida con `FILTER_VALIDATE_INT` |
| `Json` | `TEXT` | `array` u objeto | Codifica al guardar y decodifica al leer |
| `Text` | `TEXT` | `string` | - |
| `Varchar` | `VARCHAR(length)` | `string` | `length = 255` |
| `ManyToOne` | `INTEGER` (clave foránea) | `Record` | `target`, `ondelete = 'CASCADE'`, `onupdate = 'CASCADE'` |
| `OneToMany` | Sin columna | `RecordSet` | `target`. `store` es `false` por defecto |
| `ManyToMany` | Sin columna (tabla intermedia) | `RecordSet` | `target`. `store` es `false` por defecto |

`Types` es un enum con los tipos soportados. Los tipos no soportados por el builder lanzan `InvalidArgumentException` al crear la tabla.

Para `ManyToOne`, `applyRead($value, $record)` devuelve `null` inmediatamente cuando `$value === null`. Ver [`ManyToOne.php`](Properties/ManyToOne.php). Este comportamiento confirma solo el caso nulo; no afirma que exista el registro destino ni administra su carga o ciclo de vida.

---

# Notas técnicas

3. **`ManyToMany` y nombre de la tabla:** al enlazar, `__build()` ordena alfabéticamente los nombres de las dos propiedades y crea la tabla `nm_<prop1>_<prop2>`. Por eso el orden en que declaras los modelos no cambia el nombre.
4. **`retrieve` se ejecuta en cada lectura:** no lo uses para efectos secundarios.
