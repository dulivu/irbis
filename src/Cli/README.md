[← Atrás](../../README.md)

[Índice del framework](../../README.md) | [App](../App/README.md) | [Orm](../Orm/README.md)

# Irbis\Cli

La CLI registra comandos en `Irbis\Cli\Application` y los ejecuta desde el ejecutable `bin/irbis`. El ejecutable calcula `BASE_PATH` como el directorio padre cuatro niveles desde `vendor/dulivu/irbis/bin/irbis`, carga Composer y termina con el código entero devuelto por `Application::run()`.

## Comandos

| Comando | Uso confirmado | Comportamiento observado |
|---|---|---|
| `attach` | `irbis attach <namespace>` | Instancia el controlador, agrega dependencias y guarda `applications.<alias>` en `state.ini`. |
| `detach` | `irbis detach <namespace\|alias>` | Bloquea el desacople si otra aplicación cargada depende de él y ejecuta el hook `detach()` si existe. |
| `info` | `irbis info <namespace\|alias>` | Busca el controlador instalado o intenta instanciarlo desde el namespace. |
| `list` | `irbis list [--all]` | Sin `--all` lista instaladas. Con `--all` busca `*Apps/*/Controller.php` bajo `BASE_PATH`. |
| `bind` | `irbis bind <model> [--rebuild] [--schema ALIAS] [--schema_url PATH]` | Enlaza el modelo mediante `RecordSet::bind()`. Sin scope fuerza `main`; con scope ejecuta DDL en el schema explícito sin cambiar el default del `Connector`. |
| `conn` | `irbis conn <reset\|dsn\|user\|pass> [valor]` | Lee/escribe claves de `database` en `state.ini`; `reset` restaura SQLite. |

## Opciones comunes

- `--help` o `-h` muestra la ayuda del comando.
- `--version` o `-v` muestra `Irbis Framework CLI v<Server::VERSION>`.

Ejemplos PHP/terminal compatibles con PHP 8.2+:

```bash
irbis list --all
irbis attach IrbisApps/Base
irbis info irbis
irbis conn dsn 'sqlite:database.db3'
irbis bind Actors
irbis bind Actors --rebuild
irbis bind Actors --schema tenant_acme --schema_url tmp/acme.db3
irbis bind Actors --schema tenant_acme --schema_url=tmp/acme.db3
irbis bind Actors --rebuild --schema=tenant_acme --schema_url=tmp/acme.db3
```

Al iniciar, la CLI crea `Irbis\Server`, que carga las aplicaciones registradas en `[applications]` de `state.ini`. Por ello, el nombre pasado a `bind` debe corresponder a una clase `Models/<model_name>.php` disponible en uno de esos controladores cargados.

El flujo es:

1. `BindCommand` recibe el nombre, `--rebuild`, `--schema` y `--schema_url`.
2. Para SQLite, combina `--schema` y `--schema_url` con `Schema::fromBasePath()`. Para MySQL/PostgreSQL acepta solo `--schema` y rechaza `--schema_url`.
3. `RecordSet::bind($modelName, $rebuild, $schema)` crea el `Backbone` y delega al builder. Sin schema pasa `null` y fuerza `main`.
4. El resultado se informa por la salida CLI; `BindCommand` devuelve `0` en éxito o `1` ante cualquier excepción.

`Application` acepta en general opciones largas como `--x=value` o `--x value`; para `bind`, `--rebuild` es el único flag sin valor y `--schema`/`--schema_url` son opciones con valor. Las opciones de schema no están disponibles para otros comandos ni se guardan en `state.ini` o en el estado global. El bind no modifica datos por sí solo: su aceptación y comportamiento dependen del builder. Ver [ORM](../Orm/README.md) y [Builders](../Orm/Builders/README.md).

## Reglas de schema en `bind`

- SQLite exige ambos: `--schema ALIAS --schema_url PATH`. `PATH` debe ser relativo a `BASE_PATH`; no acepta URL absoluta, traversal `..`, NUL, padre fuera de `BASE_PATH` ni escape por symlink. El archivo puede no existir todavía, pero su directorio padre debe existir.
- MySQL/PostgreSQL aceptan `--schema ALIAS` sin URL y pasan un `Schema` con alias al builder. Rechazan `--schema_url`.
- El bind explícito activa el archivo/base adjunta para el DDL, pero no cambia `Connector::getSchema()`. Un bind posterior sin schema sigue usando `main`.
- SQLite scoped bind usa `tenant.sqlite_master`, `PRAGMA tenant.table_info(...)`, `PRAGMA tenant.foreign_key_check`, DDL calificado y tablas pivote scoped. La coexistencia con `main` está comprobada por los autoverificadores existentes.
- No se afirma que MySQL/PostgreSQL hayan sido validados en runtime. Las rutas presentes en sus builders no deben presentarse como probadas ni como soporte operativo confirmado.

## API programática

```php
<?php
declare(strict_types=1);

require 'vendor/autoload.php';

$cli = new Irbis\Cli\Application();
exit($cli->run($argv));
```

`Application::run(array $argv): int` reconoce argumentos posicionales y opciones `--nombre=valor` o `--bandera`. `Command` ofrece `argument()`, `option()`, `hasOption()` y `setInput()` a las implementaciones concretas.

## Límites y discrepancias

- `bind` sin `--rebuild` falla si la tabla ya existe. Para reconstruirla, SQLite debe tener una tabla existente; si no existe, rebuild falla.
- `BindCommand` devuelve código `1` si falta el nombre del modelo, si el modelo no puede cargar su definición, si la tabla ya existe sin rebuild, si falta en rebuild o si alguna validación falla.
- En SQLite, `--rebuild` no permite una transacción activa en PDO. La operación crea una tabla temporal `TEMP`, valida el contenido existente y usa una transacción SQLite para reemplazar la tabla y copiar columnas comunes por nombre. Por eso, cada proveedor externo debe hacer respaldo antes de una reconstrucción en producción.
- En SQLite, `--rebuild` no es una migración completa: las columnas eliminadas del modelo no se restauran; una columna nueva marcada `required` aborta si existen filas; una columna nueva opcional se copia como `NULL`; también valida tipos, valores `required`, `UNIQUE`, claves foráneas y `PRAGMA foreign_key_check`. Ante un error se ejecuta rollback y se elimina la tabla temporal.
- El rollback/restauración ocurre dentro de la implementación SQLite. No sustituye una copia externa ni garantiza respaldo completo.
- MySQL y PostgreSQL rechazan `--rebuild` con `OrmException`; no se ha validado su funcionamiento de rebuild.
- `detach` devuelve un éxito si el controlador no existe, porque no valida el resultado de `getController()` antes de usar la variable `$controller`.
- `conn` acepta sin verificar si el DSN puede abrirse; la clave se guarda aunque la conexión no pueda comprobarse.
- `list --all` usa glob sobre `<BASE_PATH>/*Apps/*/Controller.php`; depende de nombres de carpeta y namespaces compatibles con el sistema de archivos.
- `Application` registra solo los seis comandos anteriores.

