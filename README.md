# Irbis Framework<!-- omit in toc -->
PHP MVC Micro-Framework.

Enfocado en desarrollo modular.

## Audiencias y niveles de documentación

- **Aplicaciones externas:** use [App](src/App/README.md), [Http](src/Http/README.md) y [Orm](src/Orm/README.md) como referencia para controladores, rutas, modelos y servicios.
- **Extensión interna:** use [Common/Interfaces](src/Common/Interfaces/README.md) y [Orm/Builders](src/Orm/Builders/README.md) para implementar contratos como un builder SQL.
- **Ejemplos recomendados:** están marcados como uso de API confirmado por el código fuente.
- **Internos o pendientes:** están separados de API estable y pueden requerir correcciones internas antes de usarse en producción.

---

## Contenido del documento<!-- omit in toc -->

- [1. Introducción](#1-introducción)
- [2. Parametrización](#2-parametrización)
- [3. Modularidad](#3-modularidad)
- [4. Instalación](#4-instalación)

---

## Contenido relacionado (api reference)<!-- omit in toc -->
Paquetes que utiliza este framework organizados en directorios, cada uno lleva su propia documentación.
- [Common](src/Common/README.md) - Herramientas transversales de uso general.
- [Http](src/Http/README.md) - Paquete para la gestión de solicitudes http y routing.
- [App](src/App/README.md) - Paquete para la gestión de aplicaciones.
- [Orm](src/Orm/README.md) - Paquete para la gestión de modelos de datos.
- [Cli](src/Cli/README.md) - Comandos de gestión de aplicaciones y base de datos.

### Contrato actual de bind/rebuild

- Las aplicaciones consumidoras deben usar [`RecordSet::bind(string $model, bool $rebuild=false, ?Schema $schema=null)`](src/Orm/README.md#crear-tablas-con-bind). Sin rebuild, SQLite exige que la tabla no exista; con rebuild, exige que exista.
- Un bind sin `Schema` fuerza el ámbito `main` y no captura el esquema por defecto del `Connector`.
- Un bind con `Schema` activa ese esquema para ejecutar el DDL, pero no cambia `Connector::getSchema()`. Permite que las bases `main` y SQLite adjuntas coexistan.
- La [CLI](src/Cli/README.md) expone `irbis bind <model> [--rebuild] [--schema ALIAS] [--schema_url PATH]` y carga `Server` con las aplicaciones registradas.
- Los [builders](src/Orm/Builders/README.md) contienen la implementación SQL. Solo SQLite tiene rebuild implementado y validado; conserva columnas comunes, valida la estructura y los datos antes de reemplazar, y exige una snapshot/confirmación externa en producción.
- MySQL y PostgreSQL rechazan rebuild con `OrmException`. No se presenta su soporte como validado.
- Para detalles de relaciones, tipos y `ManyToOne`, consulte [`Irbis\Orm\Model`](src/Orm/Model/README.md).

### Contrato actual de esquemas

- [`Schema`](src/Orm/Types/Schema.php) identifica un alias SQL y, en SQLite, la URL del archivo adjunto.
- [`RecordSet`](src/Orm/README.md#esquemas-scope) admite `null` para usar el esquema por defecto, `false` para forzar la base principal, un `Schema` explícito o un string que crea `new Schema($string)`.
- En SQLite, un string sin URL rechaza adjuntar el esquema; el string no selecciona por sí mismo una base. MySQL y PostgreSQL califican los nombres con el alias, sin ejecutar `ATTACH`.
- `Schema::fromBasePath($alias, $relativeUrl)` resuelve SQLite desde una ruta relativa a `BASE_PATH` y rechaza rutas absolutas, traversal, NUL, padres fuera de la base y escapes por symlink. El objetivo puede no existir todavía, pero su directorio padre sí debe existir.
- Los aliases y URLs deben resolverse en servidor desde datos administrativos autenticados. No deben construirse directamente desde parámetros HTTP del usuario.
- Las opciones `--schema` y `--schema_url` pertenecen únicamente al comando `bind`; no forman parte del runtime general ni se guardan como estado global.

---

# 1. Introducción

**Irbis** es un framework PHP ligero y modular que combina:

- Un **core MVC minimalista** (Request > Controller > Action > Response)
- Un **sistema de aplicaciones desacoplados**, permitiendo añadir logica por capas
- Un **ORM declarativo propio** con builders para **SQLite, MySQL y PostgreSQL** (SQLite es el único motor validado en ejecución; MySQL y PostgreSQL están presentes con contrato coincidente, pero no validados)

El objetivo es ofrecer una base sólida y extensible para construir aplicaciones web y APIs.

El framework está hecho para trabajar con urls amigables y `composer`, asegurate de configurar bien tu servidor web apache o ngix correctamente para esto.

`.htaccess`, de ejemplo para apache 2.4
```html
<Files ~ "\.(ini|db3)$">
  Require all denied
</Files>

Options +FollowSymLinks
RewriteEngine On

RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^ index.php [QSA,L]
```
> [!TIP]
> Esta configuración deniega el acceso a archivos `.ini` y `.db3` por seguridad.
> 
> También hace que toda solicitud de cliente este direccionada al archivo `index.php`.

---

# 2. Parametrización

El framework genera de forma automática un archivo `state.ini` en la raíz del proyecto (`BASE_PATH`) para persistir su parametrización. Al crear el archivo vacío por primera vez, `Server` escribe las siguientes secciones por defecto (las aplicaciones pueden agregar valores):

```ini
[server]
debug = "on"

[database]
dsn = "sqlite:database.db3"
user = ""
pass = ""

[http]
rate_limit_requests_per_minute = 60
```

| Clave | Por defecto | Descripción |
|---|---|---|
| `server.debug` | `on` | Lo usa la CLI para mostrar el traceback de una excepción. No cambia de forma confirmada la salida de errores HTTP. |
| `database.dsn` | `DATABASE_DSN` | DSN de PDO. El driver (`sqlite`, `mysql` o `pgsql`) se toma de aquí. |
| `database.user`, `database.pass` | `DATABASE_USER`, `DATABASE_PASS` | Credenciales de la base de datos. |
| `http.rate_limit_requests_per_minute` | `60` | Máximo de solicitudes por IP y ventana de un minuto para `RateLimitConstraint`. |
| `applications` | vacío | Aplicaciones activas, `alias = "Paquete/App"`. Lo escribe `irbis attach`. No se instala automáticamente al crear el archivo vacío. |

## API de arranque

`Irbis\Server` es el punto de entrada observable. El singleton público se obtiene con `Server::instance()`.

```php
<?php
declare(strict_types=1);

require 'vendor/autoload.php';

Irbis\Server::dispatch();
```

`dispatch()` crea o reutiliza el singleton, carga las aplicaciones registradas, registra servicios, llama a `init($request)` cuando existe, registra las acciones finales y despacha la solicitud. Después guarda el estado si cambió y envía la `Response`.

El ciclo HTTP confirmado abre una transacción inmediatamente antes de `Router::dispatch()`:

- si `Response::$error` existe, ejecuta rollback;
- si no existe error, hace commit y guarda el estado;
- en ambos casos restablece el esquema por defecto del `Connector`;
- después llama a `Server::emit()` y termina con `exit`.

`Response::redirect()` devuelve la propia `Response`, establece cabeceras de ubicación y marca la respuesta como terminal. No llama a `die()` ni a `exit()`; la terminación del proceso la realiza `Server::exit()` después del commit/rollback. No hay un `try/catch` nuevo alrededor del dispatch: las acciones siguen convirtiendo `HttpException` y `Throwable` en la `Response` mediante el flujo existente.

La secuencia no declara una transacción/commit global para múltiples archivos o bases externas. El commit corresponde a la conexión PDO iniciada por `Server`, mientras que `state.save()` ocurre después y no participa automáticamente en el mismo commit. Tampoco se afirma atomicidad entre escrituras de estado y datos.

API pública relacionada: `Server::dispatch()`, `Server::instance()`, `Server::state($key)`, `addController()`, `getController()`, `walkControllers()` y `Server::VERSION`.

**Límites:** el framework no inicia ni administra sesiones. Una aplicación puede hacerlo explícitamente con `session_start()`. Tampoco se demuestra reconstrucción automática de tablas o migraciones por el arranque.

---

# 3. Modularidad

El framework permite encapsular lógica de negocio en paquetes llamados módulos o aplicaciones, estos son directorios que contienen una estructura de carpetas y clases.

Las aplicaciones se activan con `irbis attach <namespace>` y se registran en `[applications]` de `state.ini`. `Server` carga sólo las aplicaciones registradas. `irbis list` busca las disponibles (`*Apps/*/Controller.php`) sin activarlas.

Cada aplicación agregará lógica y funcionalidad al sistema.

Toda aplicación se estructura en un directorio principal, que es el paquete, y sus sub-directorios que son las aplicaciones. Pudiendo tener así un Paquete llamado `MyApps` y dentro varias aplicaciones como `Test`, `Rest`, etc.

`MyApps/Test` y `MyApps/Rest` ejemplo:
```
MyApps
  > Test
    > Assets
      - script.js
      - style.css
    > Models 
      - Users.php
      - Groups.php
    > Views
      - index.html
      - info.html
    - Controller.php
  > Rest
    - Models
    - Views
    - Controller.php
- index.php
```

> [!IMPORTANT]
> Toda aplicación debe tener una clase `Controller.php`.

> [!TIP]
> Dentro del sistema una aplicación se identifica por su espacio de nombre `namespace` que sería la combinación de su paquete y su nombre, e: `MyApps/Test`

> [!WARNING]
> El autoloader convierte el namespace directamente en ruta (`MyApps\Test\Models\Users` → `MyApps/Test/Models/Users.php`). Los nombres de carpeta deben coincidir con mayúsculas, porque en Linux (por ejemplo el contenedor `cavia-php`) distinguen mayúsculas.

---

# 4. Instalación

Requisitos (según `composer.json`): PHP `>= 8.1` con las extensiones `pdo` y `json`. Además, la extensión PDO del driver que uses (`pdo_sqlite`, `pdo_mysql` o `pdo_pgsql`).

Utilizando composer

```
composer require dulivu/irbis
```

El archivo `index.php` mínimo necesario para iniciar.

```php
require 'vendor/autoload.php';

Irbis\Server::dispatch();
```

---