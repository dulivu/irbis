<?php
namespace Irbis\Orm;
use PDO;
use PDOException;
use SQLite3;
use InvalidArgumentException;
use LogicException;
use Throwable;
use Irbis\Server;
use Irbis\Common\Traits\Singleton;
use Irbis\Common\Interfaces\QueryInterface;
use Irbis\Orm\Builders\BuilderSqlite;
use Irbis\Orm\Builders\BuilderMysql;
use Irbis\Orm\Builders\BuilderPostgresql;
use Irbis\Orm\Types\Schema;


class Connector extends PDO
{
    use Singleton;

    private ?Schema $defaultSchema = null;

    private static $builders = [
        'sqlite' => BuilderSqlite::class,
        'mysql' => BuilderMysql::class,
        'pgsql' => BuilderPostgresql::class
    ];
    public readonly QueryInterface $builder;

    public static function registerBuilder(string $driver, string $builder_class): void
    {
        self::$builders[$driver] = $builder_class;
    }

    private function __validateBuilder(string $driver): QueryInterface
    {
        if (!isset(self::$builders[$driver])) {
            throw new PDOException("Database driver '{$driver}' not supported");
        }
        return new self::$builders[$driver]();
    }

    private function __construct ()
    {
        if (!$o = Server::instance()->state->get('database'))
            throw new PDOException("Options is required for database config, check server state file");
        parent::__construct($o['dsn'], $o['user'] ?? null, $o['pass'] ?? null, $o['attr'] ?? null);

        // configurar PDO
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        // establecer el builder
        $driver = $this->getAttribute(PDO::ATTR_DRIVER_NAME);
        $this->builder = $this->__validateBuilder($driver);
        $this->execs($this->builder->initQueries());
    }

    public function execs(array $queries): void
    {
        foreach ($queries as $query) {
            $this->exec($query);
        }
    }

    /**
     * Establece el esquema por defecto y activa SQLite antes de usarlo.
     * MySQL y PostgreSQL conservan el esquema como contexto pero no hacen ATTACH.
     */
    public function setSchema(Schema $schema): void
    {
        $this->activateSchema($schema);
        $this->defaultSchema = $schema;
    }

    /**
     * Activa un esquema explícito sin convertirlo en el esquema por defecto.
     */
    public function activateSchema(Schema $schema): void
    {
        $schema->attach($this);
    }

    public function getSchema(): ?Schema
    {
        return $this->defaultSchema;
    }

    public function resetSchema(): void
    {
        $this->defaultSchema = null;
    }

    private function validateSavepointName(string $name): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name)) {
            throw new InvalidArgumentException("Invalid savepoint name '{$name}'");
        }
    }

    public function savepoint (string $name): bool
    {
        $this->validateSavepointName($name);
        if (!$this->inTransaction()) {
            throw new LogicException('A savepoint requires an active transaction');
        }
        return $this->exec('SAVEPOINT '.str_quote($name)) !== false;
    }

    public function commit (): bool
    {
        if ($this->inTransaction()) {
            parent::commit();
        } return true;
    }

    public function rollBack (string $savepoint = ''): bool
    {
        if ($savepoint !== '') {
            $this->validateSavepointName($savepoint);
        }
        if (!$this->inTransaction()) {
            return false;
        }
        if ($savepoint !== '') {
            return $this->exec('ROLLBACK TO SAVEPOINT '.str_quote($savepoint)) !== false;
        }
        return parent::rollBack();
    }

    public function release (string $name): void
    {
        $this->validateSavepointName($name);
        if (!$this->inTransaction()) {
            throw new LogicException('A savepoint release requires an active transaction');
        }
        $this->exec('RELEASE SAVEPOINT '.str_quote($name));
    }

    public function withSavepoint(string $name, callable $operation): mixed
    {
        $this->savepoint($name);

        try {
            $result = $operation();
        } catch (Throwable $operationError) {
            $cleanupErrors = [];
            try {
                $this->rollBack($name);
            } catch (Throwable $rollbackError) {
                $cleanupErrors[] = 'rollback: '.$rollbackError->getMessage();
            }
            try {
                $this->release($name);
            } catch (Throwable $releaseError) {
                $cleanupErrors[] = 'release: '.$releaseError->getMessage();
            }

            if ($cleanupErrors) {
                throw new RuntimeException(
                    "Savepoint '{$name}' cleanup failed (".implode('; ', $cleanupErrors).')',
                    previous: $operationError
                );
            }
            throw $operationError;
        }

        $this->release($name);
        return $result;
    }
    
    /**
     * devuelve información sobre la conexión
     */
    public function getInfo(): array
    {
        $driver = $this->getAttribute(PDO::ATTR_DRIVER_NAME);
        $client_version = $this->getAttribute(PDO::ATTR_CLIENT_VERSION) ?? 'N/A';
        $server_info = 'N/A';
        if ($driver == 'mysql') {
            $server_info = $this->getAttribute(PDO::ATTR_SERVER_INFO) ?? 'N/A';
        } elseif ($driver == 'pgsql') {
            $server_info = $this->query('SELECT version()')->fetchColumn() ?: 'N/A';
        } elseif ($driver == 'sqlite') {
            $server_info = SQLite3::version()['versionString'] ?? 'N/A';
        }
        return [
            'driver' => $driver,
            'server_info' => $server_info,
            'client_version' => $client_version
        ];
    }
}
