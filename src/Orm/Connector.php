<?php
namespace Irbis\Orm;
use PDO;
use PDOException;
use SQLite3;
use Irbis\Server;
use Irbis\Common\Traits\Singleton;
use Irbis\Common\Interfaces\QueryInterface;
use Irbis\Orm\Builders\BuilderSqlite;
use Irbis\Orm\Builders\BuilderMysql;
use Irbis\Orm\Builders\BuilderPostgresql;


class Connector extends PDO
{
    use Singleton;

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

        // iniciar transaccion
        // $this->beginTransaction();
    }

    public function execs(array $queries): void
    {
        foreach ($queries as $query) {
            $this->exec($query);
        }
    }

    public function savepoint (string $name): bool
    {
        $this->exec("SAVEPOINT {$name}");
        return true;
    }

    public function commit (): bool
    {
        if ($this->inTransaction()) {
            parent::commit();
            $this->beginTransaction();
        } return true;
    }

    public function rollBack ($savepoint = ''): bool
    {
        if ($this->inTransaction()) {
            if ($savepoint) {
                return $this->exec("ROLLBACK TO SAVEPOINT {$savepoint}") !== false;
            }
            return parent::rollBack();
        } return false;
    }

    public function release (string $savepoint): void
    {
        if ($this->inTransaction()) {
            $this->exec("RELEASE SAVEPOINT {$savepoint}");
        }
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
