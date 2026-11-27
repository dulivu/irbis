# Correcciones por realizar

--- 

ORM: Bug de OneToMany (sin corregir, como decidiste): RecordSet::contains() no cuenta los ids que están en selecting. Al asignar ids de hijos que ya pertenecen al padre, esos hijos pueden borrarse en lugar de conservarse. Lo inferí del código y no lo ejecuté. Está documentado en Notas del README de ORM. Te recomiendo confirmarlo con una prueba en SQLite.

--- 

ORM: P1 — executeUpdate (línea 447): si no hay propiedades computadas, aplica $to_update[0] a todos los registros. Si los registros tienen cambios distintos, se pierden cambios y se escriben valores ajenos. Si el primero no tiene cambios y otro sí, el UPDATE queda con set vacío.

---

ORM: P4 — Sin transacción: save() encadena inserts, updates de FK, deletes de huérfanos y deletes/inserts NM sin savepoint. Un fallo a mitad deja la BD inconsistente. Connector ya expone savepoint, commit y rollBack. (falta implementar transactions)

---

ORM: P9 — insertedIds (SQLite) calcula ids restando desde lastInsertId, asumiendo ids contiguos. Falla con huecos (rollback, IGNORE, concurrencia). Preferible RETURNING o una consulta posterior.

---

SEGURIDAD (revisar antes de producción):

Terminal: contraseña compartida con la bandera (alto): el terminal abierto en la instalación es intencional (setup inicial). El problema es que `server.terminal` guarda a la vez la bandera on/off y el hash de la contraseña. Por eso `terminal off` (`cmdTerminal`) sobrescribe el hash y, sin aplicaciones, el terminal queda abierto sin contraseña. `AuthorizationConstraint` debería exigir login sólo cuando exista una contraseña. Propuesta: `server.password` para el hash (lo que `passwd` escribe), `server.terminal` sólo como bandera, y que el constraint valide únicamente si `server.password` existe. Así cada aplicación podrá definir su propio login. Pendiente: definir qué pasa con `terminal off` cuando no hay aplicaciones.

---

Command injection en CommandService (alto): `set()` sólo bloquea `;`, `&&` y `||`, pero el argumento va a `shell_exec` sin escapar. Permite `|`, backticks, `$()` y `&`, por ejemplo `date $(id)`. Requiere estar autenticado, pero con el default anterior no lo está. Propuesta: `escapeshellarg` por argumento o `proc_open` con array de argumentos, y lista blanca de argumentos.

---

CSRF no protege (alto): `CsrfConstraint` compara `_csrf` con `$_SESSION['_csrf_token']`, pero nadie llama a `session_start()` ni genera el token. Con ambos vacíos, `hash_equals('', '')` devuelve `true`, así que un POST sin `_csrf` pasa. Verificado con PHP. Además el constraint no se usa en ningún lado. Propuesta: generar y guardar el token, y rechazar cuando el token esperado esté vacío.

---

Cifrado débil (medio): `str_encrypt`/`str_decrypt` usan AES-256-CBC sin autenticación (sin HMAC ni AEAD). `CRYPT_KEY` por defecto es `irbis123` (8 bytes) y `openssl_encrypt` la acepta sin error para AES-256 (verificado). Propuesta: derivar una clave de 32 bytes (hash o KDF), exigir `CRYPT_KEY` configurado y usar AES-256-GCM.

---

Rate limit bypass (medio): `RateLimitConstraint` toma la IP de `X-Forwarded-For`, que controla el cliente, en lugar de `REMOTE_ADDR`. Además depende de APCu, que no está declarada como requisito. Propuesta: usar `REMOTE_ADDR`, y confiar en `X-Forwarded-For` sólo desde proxies conocidos.

---

Subida y guardado de archivos (bajo): `System::normalizePath` ya bloquea `..`, así que no hay path traversal. Falta validar extensión y tipo MIME del archivo subido en `Upload::save()` y `Response::save()`.

---

Verificación TLS desactivada (medio): `Curl` deja `SSL_VERIFYPEER` y `SSL_VERIFYHOST` en `false` por defecto. Está documentado como modo desarrollo en Http/README, pero el default debería ser seguro.

---

BUGS:

Constraints de prueba: `CsrfConstraint` y `RateLimitConstraint` (archivo `RateLimitContraint.php`) son de prueba y no están documentados. Probarlos y mejorarlos antes de usarlos.

---

RateLimitContraint.php (bajo): el archivo tiene typo (`Contraint`) y la clase se llama `RateLimitConstraint`. El autoloader busca `RateLimitConstraint.php` y no lo encuentra. Propuesta: renombrar el archivo.

---

BindCommand --rebuild (medio, confirmado): `DROP TABLE IF EXISTS {$modelName}` usa el nombre del modelo sin pasar por `tableName()` (por ejemplo `Post` en lugar de `post`), así que puede no borrar nada. Después `CREATE TABLE IF NOT EXISTS` no recrea la tabla, aunque el mensaje dice "recreada". Además borra datos sin confirmación. Propuesta: migrar el comando al ORM (`RecordSet`/builder) para regenerar la tabla, usar `tableName()`, pedir confirmación y corregir el mensaje.

---

Connector: commit()/rollBack() (bajo): `commit()` reinicia una transacción siempre, pero el constructor tiene `beginTransaction()` comentado. El estado de transacción es inconsistente y afecta a P4. Revisar junto con P4.

---

PENDIENTES DETECTADOS EN CÓDIGO:

Http/Routing/Action.php (línea ~195): `makeAction` no considera los parámetros `data`, `file` y `error`.

App/Controller.php: `forward()` debe ejecutar internamente otra ruta (`$this->forward('/user/1')` devuelve una `Response`), hoy no está implementado y usa el tipo `Request` sin importarlo. `service()` se elimina (decisión del usuario); usar `Services::instance()`.

Paquete sin tests: no hay carpeta de tests ni configuración de PHPUnit. Cualquier cambio en el ORM o los builders se valida a mano.

Server::__construct: la variable `$ctrl` no se usa (menor).

---

Bugs de código detectados en la revisión de READMEs (no corregidos, sólo anotados):

- FileLogger.php importa `Irbis\Common\Exception\FileSystemException` (singular). La clase real es `Irbis\Common\Exceptions\FileSystemException`. `tail()` fallaría al lanzar su error. Propuesta: corregir el `use`.
- Upload::save(): `throw $this->getError()` lanza `null` cuando `error` es `UPLOAD_ERR_OK` pero `is_uploaded_file()` falla. PHP responde con un `Error` fatal ("Can only throw objects"). Propuesta: lanzar un `HttpException` o `FileSystemException` en ese caso.
- Common/Tools/Functions.php: los polyfills de `str_starts_with` y `str_ends_with` usan variables sin definir (`$prefix`, `$suffix`). Son código muerto en PHP 8.1+ (se usan las nativas), pero habría que corregirlos o borrarlos.
- Hooks.php: `attach`/`detach` y los Hooks de instalación son el mecanismo que usan las apps reales; sin documentar.
- Common/Tools/Xml.php: `Xml::decode()` con XML inválido recibe `false` de `simplexml_load_string()`, y el retorno tipado `array` falla con `TypeError`.
- Common/Tools/Json.php: `Json::decode('null')` lanza `RuntimeException` aunque el JSON sea válido, porque el resultado es `null`.
- Http/Request.php: `query()` e `input()` terminan el setter con `return undefined;`. `undefined` no es constante de PHP y la llamada lanza `Error`. Afecta también a `Request::get(..., query: [...])`, que usa el setter (alto). Propuesta: devolver `$this` o `null`, y que los shortcuts asignen sin depender del valor de retorno.
- Http/Routing/Action.php: `__invoke` aplica los emisores `file`, `data` y `error` (corregido: el de archivo se evalúa después de ejecutar la acción). Pendiente: un error lanzado dentro de la acción (500) no usa el emisor `error`, y los shortcuts `get/post/...` (`makeAction`) no reciben `data`, `file` ni `error`. Ver el TODO de `makeAction` (medio).

---

Apps de ejemplo desfasadas: `IrbisApps/Products` usa `Irbis\Routing\Action`, `Irbis\RecordSet`, `$use_routes` y `assemble()`, que ya no existen. `IrbisApps/Base` llama a `Server::getInstance()` (sólo existe `instance()`) y a una función global `redirect()` (no existe; es `Response::redirect()`). Actualizar o marcar como legado.

---

Documentación de App: `App/README.md` ya documenta propiedades estáticas, servicios y `forward()` pendiente. Pendiente: `attach`/`detach` y los Hooks de instalación (`Hooks.php`), y definir `super()`, que hoy vuelve a despachar el router.

---

Sesión y login: el framework no gestiona sesiones. `CsrfConstraint` depende de `$_SESSION` sin `session_start()`, y `Base` inicia sesión a mano. Definir un servicio o constraint de sesión documentado.

---

Vistas: `BaseEmitter::template()` hace `extract($data)` e `include`, sin escapado automático ni helper de layouts. `Base/Views` tiene `layout-base.html` y `macro-forms.html`, pero no hay documentación de esa convención.

---

Sin comando de scaffolding: el CLI sólo tiene attach, detach, info, list, bind y conn. Crear una app, un modelo o un controlador es manual. Existe `Terminal/Templates/new_controller.txt`, pero está desactualizada (usa `Irbis\Routing\Action` e `Irbis\Module\Controller`) y nada la consume. Reemplazarla por un comando `make:app`.

---

Agente del framework desactualizado: `.github/agents/irbis.agent.md` usa `Irbis\Module\Controller` y `@test/views/form.html` (el alias real no incluye `views/`). Además sus restricciones impiden generar apps: sólo permite cambios en `src/` y prohíbe ejecutar comandos sin permiso. Actualizar o separar del skill `.github/skills/irbis-app`.

---

Model README: las notas empiezan en 3, pero `Double` refiere a "nota 1" y "nota 2" que no existen.

---

DOCUMENTACIÓN (README raíz):

Los enlaces usan `\` (`src\Common\README.md`). Muchos renderizadores no los resuelven; usar `/`.

El ejemplo de `state.ini` usa `terminal = ""`, que no coincide con el default `"on"`, y el README no menciona el terminal ni su riesgo por defecto.

El bloque de Apache usa `Order allow,deny`, que es sintaxis de Apache 2.2 y requiere `mod_access_compat` en 2.4.

--- 

