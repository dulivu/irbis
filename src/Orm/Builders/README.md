[← Atrás](../README.md)

# Irbis\Orm\Builders<!-- omit in toc -->

Generadores de sentencias SQL para cada motor de base de datos.

## Contenido del documento<!-- omit in toc -->

- [Introducción](#introducción)
- [Implementar un builder](#implementar-un-builder)
- [Registrar un builder](#registrar-un-builder)
- [Reglas](#reglas)

---

# Introducción

Un builder implementa `QueryInterface` y traduce las operaciones del ORM al dialecto de un motor. Tiene dos partes:

- **DML**: `insertQuery`, `selectQuery`, `updateQuery`, `deleteQuery` y `selectQueryNm`.
- **DDL**: `initQueries`, `bindModel` y sus helpers.

Los builders incluidos son `BuilderSqlite`, `BuilderMysql` y `BuilderPostgresql`. `Connector` elige el builder según el driver de PDO (`PDO::ATTR_DRIVER_NAME`): `sqlite`, `mysql` o `pgsql`.

---

# Implementar un builder

1. Crea una clase que implemente `QueryInterface`. `Connector` la instancia pasándose a sí mismo, que extiende `PDO`, por lo que el constructor recibe `PDO`:

```php
class BuilderOracle implements QueryInterface
{
    public function __construct(private PDO $pdo) {}
}
```

2. Implementa los métodos de `QueryInterface`:
   - `initQueries()`: sentencias de arranque. Devuelve `[]` si el motor no necesita ninguna.
   - `insertedIds()`: calcula los IDs insertados a partir del último ID, según el motor.
   - `tableName()`: convierte el nombre del modelo a nombre de tabla.
   - `selectQueryNm()`: `SELECT` que une el padre con la tabla intermedia de un ManyToMany.
   - `insertQuery()`, `selectQuery()`, `updateQuery()`, `deleteQuery()`: respetan el parámetro `$statement`.
   - `bindModel()`: crea la tabla del modelo y sus relaciones.

3. Agrega los helpers privados que necesites. `BuilderSqlite` es la implementación de referencia: `quoteId`, `bind`, `compileWhere`, `buildOrder`, `buildPaging`, `columnDefinition`, `sqlType`, `foreignKeyFragment`, `bindNm` y `tableExists`.

---

# Registrar un builder

```php
Connector::registerBuilder('oci', BuilderOracle::class);
```

Debe ejecutarse antes de la primera conexión, porque `Connector` resuelve el builder en su constructor.

---

# Reglas

- **`$statement = false`**: devuelve el SQL con los valores incrustados (`literal`). **`$statement = true`**: devuelve `[sql, params]` con placeholders. Usa `bind($value, !$statement, $params)` para cubrir ambos casos.
- **Identificadores**: entre comillas del motor, con el helper de quoting correspondiente.
- **`bindModel`**:
  - Crea columnas para las propiedades con `store`, y `UNIQUE` para las marcadas como `unique`.
  - Para ManyToOne, verifica con `tableExists` que el modelo destino exista y lanza `OrmException` si no.
  - Para ManyToMany, crea la tabla intermedia después de la tabla origen.
- **Sin `DEFAULT`**: los valores por defecto los maneja el ORM, no el motor.
- **`REF_TYPE`** (solo MySQL y PostgreSQL): debe coincidir con el tipo del `id` referenciado (`INT UNSIGNED` en MySQL, `BIGINT` en PostgreSQL). SQLite usa `INTEGER` directamente.
- **Columna `id`**: `Model` la declara con `oSQL: ':ID'`. En `columnDefinition` el builder reemplaza ese token por `private const ID`, que contiene la definición completa (tipo y constraints). Así `id` pasa por el flujo normal de columnas.
- **Tipos no soportados**: lanza `InvalidArgumentException`.

---
