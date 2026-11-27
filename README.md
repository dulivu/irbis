# Irbis Framework<!-- omit in toc -->
PHP MVC Micro-Framework.

Enfocado en desarrollo modular.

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

---

# 1. Introducción

**Irbis** es un framework PHP ligero y modular que combina:

- Un **core MVC minimalista** (Request > Controller > Action > Response)
- Un **sistema de aplicaciones desacoplados**, permitiendo añadir logica por capas
- Un **ORM declarativo propio** con builders para **SQLite, MySQL y PostgreSQL** (SQLite es el motor validado; MySQL y PostgreSQL están en validación)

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

El framework genera de forma automática un archivo `state.ini` en la raíz del proyecto (`BASE_PATH`) para persistir su parametrización. Se crea en la primera ejecución con estos valores:

```ini
[applications]
irbis = "IrbisApps/Base"

[server]
owner = "user"
debug = "on"
terminal = "on"

[database]
dsn = "sqlite:database.db3"
user = ""
pass = ""
```

| Clave | Por defecto | Descripción |
|---|---|---|
| `server.owner` | `user` | Usuario del terminal web. Si está vacío se usa `irbis`. |
| `server.debug` | `on` | Reservada. Hoy no cambia la salida de los errores. |
| `server.terminal` | `on` | Terminal web. Con `off` deja de registrarse, salvo que no haya aplicaciones instaladas. |
| `database.dsn` | `DATABASE_DSN` | DSN de PDO. El driver (`sqlite`, `mysql` o `pgsql`) se toma de aquí. |
| `database.user`, `database.pass` | `DATABASE_USER`, `DATABASE_PASS` | Credenciales de la base de datos. |
| `applications` | vacío | Aplicaciones activas, `alias = "Paquete/App"`. Lo escribe `irbis attach`. |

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