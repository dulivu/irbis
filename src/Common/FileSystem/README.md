[← Atrás](../README.md)
[Índice del framework](../../../README.md) | [Irbis\Common](../README.md) | [Http](../../Http/README.md)

# Irbis\Common\FileSystem<!-- omit in toc -->

Paquete para gestión integral de archivos y directorios. Proporciona una abstracción segura sobre operaciones de filesystem con validación de rutas, mapeo de alias y control de acceso a nivel de raíz.

**Acoplamiento:**
- `Irbis\Common\Tools`

---

## Contenido<!-- omit in toc -->

- [abstract class System](#abstract-class-system)
- [class File extends System](#class-file-extends-system)
- [class Directory extends System](#class-directory-extends-system)
- [class FileConfig extends File](#class-fileconfig-extends-file)
- [class FileLogger extends File](#class-filelogger-extends-file)
- [class Upload](#class-upload)
- [TODO LIST](#todo-list)

---

# abstract class System

Clase base que gestiona rutas, validación y seguridad. Actúa como contrato para File y Directory con métodos estáticos de configuración global.

**Configuración global**
```php
// Define el 'root_path' por defecto su valor es BASE_PATH <- getcwd()
// Todas las operaciónes estarán restringidas a esta raíz
public static function setRoot(string $root): void;

// Registra un alias hacia una ruta física
// @throws FileSystemException si $alias == ''
public static function setAlias(string $alias, string $path): void;

// ejemplo:
System::setAlias('views', 'module/files/views');
$file = new File('@views/index.html');
$file->path; // module/files/views/index.html
```

**Características:** la clase es abstracta por lo que no se puede instanciar, 
pero se documenta para sus herederos
```php
// @constructor
// reemplaza el @alias por la ruta registrada
// asegura que todo ocurra dentro del $root registrado
// una ruta absoluta fuera de $root se interpreta como relativa a $root
// @throws FileSystemException si la ruta contiene '..'
public function __construct(string $path);
// contrato para clases hijas
abstract public function exists(): bool;
// convierte el objecto a texto, devuelve la ruta completa
public function __toString(): string 
```

---

# class File extends System

Gestión de archivos individuales.

**Carácteristicas:**
```php
// lee el contenido completo del archivo
// @param int $maxSize=(10MB)
public function read(int $maxSize = 10485760): string;
// añade contenido al archivo
public function write(string $content): int;
// vacía el contenido del archivo
public function truncate(): bool;
// elimina el archivo del sistema; si no existe, devuelve true
public function delete(): bool;
// crea una copia del archivo en otra ruta
public function copy(string $newPath): static;
// mueve el archivo a otra ruta, reutiliza copy
public function move(string $newPath): static;
// Obtiene información detallada del archivo
// @param string $key='', devuelve array completo de información
//   - 'mime': retorna tipo MIME (string|null)
//   - 'size': retorna tamaño en bytes (int|false)
//   - 'dirname': retorna directorio (string)
//   - 'basename': retorna nombre completo (string)
//   - 'filename': retorna nombre sin extensión (string)
//   - 'extension': retorna extensión (string)
//   - 'created': fecha unix de creación
//   - 'updated': fecha unix de actualización
// @param string $key='size', devuelve el valor específico
// si el archivo no existe: info() devuelve [] e info($key) devuelve null
public function info(string $key = ''): mixed;
public function exists(): bool; // Indica si el archivo existe
```

**Ejemplos:**
```php
use Irbis\Common\FileSystem\File;

$file = new File('documents/readme.txt');
$file->write("Contenido inicial\n");
$file->write("Nueva línea\n");  // Append
$file->truncate(); // vaciar archivo
$file->write("Contenido nuevo");
$copy = $file->copy('documents/backup.txt'); // copiar archivo
$copy->path; // documents/backup.txt

// Leer contenido con límite
$file = new File('data/large.json');
$content = $file->read(5*1024*1024);  // Máx 5MB, lanza error si supera
// Obtener información
$info = $file->info();  // Array completo
$size = $file->info('size');  // int|false
$mime = $file->info('mime');  // string|null
$ext = $file->info('extension');  // string
```

---

# class Directory extends System

Gestión de directorios con operaciones recursivas. 
Listado y creación de subelementos.

**Características:**
```php
// Crea el directorio en el sistema de archivos
public function create(int $permissions = 0755, bool $recursive = true): bool;
// Elimina el directorio
// IMPORTANTE: Si recursive=false y el directorio tiene contenido, devuelve false (sin excepción)
public function delete(bool $recursive = false): bool;
// Copia el directorio a una nueva ruta con todo su contenido
public function copy(string $newPath): static;
// Mueve el directorio a una nueva ruta, reutiliza copy
public function move(string $newPath): static;
// Obtiene todos los archivos del directorio como instancias File
public function getFiles(string $glob = '*'): array;
// Obtiene todos los subdirectorios como instancias Directory
public function getDirectories(string $glob = '*'): array;
// Crea y devuelve una instancia File dentro de este directorio
public function getFile(string $path): File;
// crea y devuelve una instancia Directory dentro de este directorio
public function getDirectory(string $path): Directory;

public function getContent(string $glob = '*', bool $fullPath = false): array; // contenido en [strings]; con $fullPath = true, rutas completas
public function exists(): bool; // indica si existe el directorio
public function isEmpty(): bool; // indica si el directorio esta vacio
public function count(): int; // cuenta los archivos y directorios contenidos
```

**Ejemplos:**
```php
use Irbis\Common\FileSystem\Directory;
use Irbis\Common\FileSystem\File;

// 1. Crear directorio con subcarpetas
$dir = new Directory('storage/uploads/images');
$dir->create();  // Idempotente, Crea todas las carpetas padre

$logFile = $dir->getFile('activity.log'); // @return File
$logFile->write("[LOG] Actividad registrada\n");

$files = $dir->getFiles();  // [File] instancias de
$subdirs = $dir->getDirectories();  // [Directory] instancias de
$images = $dir->getContent('*.jpg');  // ['image1.jpg','image2.jpg',...]

// Copiar directorio completo
$backup = $dir->copy('storage/backup/images-backup');
// Eliminar directorio vacío
$backup->delete();  // devuelve false si tiene contenido
// Eliminar directorio con contenido
$backup->delete(true);  // recursive=true, elimina todo
```

---

# class FileConfig extends File

Gestión de archivos de configuración INI con acceso por notación de puntos y conversión de tipos.

**Características:**
- Usa `parse_ini_file` internamente para el parseo
- Carga automática de archivos INI existentes durante la construcción
- Acceso a valores anidados con notación de puntos (e.g., "database.host")
- Conversión automática de tipos: "on"/"off" → bool, números → int/float
- Persistencia: cambios se guardan explícitamente con `save()`. `save()` sólo escribe si hubo cambios, y reescribe el archivo completo: los comentarios del INI se pierden
- Compatible con archivos INI estándar de PHP
```php
// Obtiene un valor de configuración usando notación de puntos
// Conversión automática: "on"/"off" → bool, "123" → int, "1.5" → float
public function get(string $key): mixed;
// Establece un valor de configuración usando notación de puntos
// @param $value: true → "on", false → "off", null → elimina la clave
public function set(string $key, mixed $value): void;
public function isEmpty(): bool; // indica si tiene contenido
public function save(): void; // guarda los cambios en el archivo
```

**Ejemplos:**
```php
use Irbis\Common\FileSystem\FileConfig;

$config = new FileConfig('config/app.ini');

$config->set('app.name', 'MiApp');
$config->set('app.debug', true);  // se guarda como "on"
$config->set('database.host', 'localhost');
$config->set('database.port', 3306);  // se guarda como 3306 (sin comillas)

$config->save();  // escribe a config/app.ini

$name = $config->get('app.name');  // string: "MiApp"
$debug = $config->get('app.debug');  // bool: true
$port = $config->get('database.port');  // int: 3306

$config->set('database.port', null);  // elimina la clave
$config->save(); // guarda cambios
```

---

# class FileLogger extends File

Registro estructurado de eventos en archivos de log con niveles de severidad y timestamps.

**Características:**
```php
// Registra un mensaje con nivel de severidad específico
// Formato: "YYYY-MM-DD HH:MM:SS [LEVEL] - message"
public function log(string $message, string $level = 'INFO'): void;
// Registra un mensaje de nivel INFO
public function info(string $message): void;
// Registra un mensaje de nivel ERROR
public function error(string $message): void;
// Registra un mensaje de nivel WARNING
public function warning(string $message): void;
// obtiene las últimas `$lines` líneas del log; devuelve [] si el archivo no existe
public function tail(int $lines = 50): array
```

**Ejemplos:**
```php
use Irbis\Common\FileSystem\FileLogger;

$logger = new FileLogger('storage/logs/app.log');

$logger->info('Aplicación iniciada');
$logger->warning('Conexión a base de datos lenta');
$logger->error('No se pudo guardar el archivo');

$logger->truncate(); // limpia el archivo
$logger->tail(10); // obtiene últimos 10 registros
```

**Formato de salida:**
```
2026-05-01 14:30:45 [INFO] - Aplicación iniciada
2026-05-01 14:30:46 [WARNING] - Conexión a base de datos lenta
2026-05-01 14:30:47 [ERROR] - No se pudo guardar el archivo
2026-05-01 14:30:48 [INFO] - Usuario inició sesión
```

---

# class Upload

Representa un archivo subido por el cliente a través de formulario multipart/form-data.

**Características:**
- `save()` lanza `HttpException` si el cliente reportó un error (tamaño, carga parcial, etc.) y `FileSystemException` si no puede mover el archivo.
- Para comnplementar uso, ver `Http/Request`
```php
// Normaliza $_FILES en array estructurado de Upload
// Estructura: [ 'field' => [Upload, Upload, ...] ]
public static function fromGlobals(): array;
// Verifica si el upload es válido
public function isValid(): bool;
// Guarda el archivo subido en destino
// @param string|Directory $destination Ruta o instancia Directory
//   - String con '*' o '{filename}' se reemplaza con nombre original
//   - Directory: se crea archivo dentro con nombre original
public function save(string|Directory $destination): File;
```

---

# TODO LIST

- FileJson: para gestionar archivos json
- FileImage: para redimensionar, generar thumbnail y otras gestiones
- FileTemp: para archivos temporales
- FileCsv: para gestionar registros por filas, posibles métodos getRows(), addRows(), getHeaders()
- Directory: agregar gestión para convertir en archivo ZIP
- FileZip: para gestionar archivos ZIP

---