<?php
namespace Irbis\Cli\Commands;

use Throwable;
use Irbis\Cli\Command;
use Irbis\Cli\Output;
use Irbis\App\Controller;
use Irbis\App\Services;


class ConnCommand extends Command
{
    public string $name = 'conn';
    public string $description = 'Gestiona la conexión a la base de datos';
    public string $usage = 'irbis conn <key> <valor>';

    public function handle(): int
    {
        $key = $this->argument(0);
        $value = $this->argument(1);

        if (!in_array($key, ['reset', 'dsn', 'user', 'pass'])) {
            Output::error('Clave inválida. Debe ser una de: reset, dsn, user, pass');
            return 0;
        }

        if ($key === 'reset') {
            $this->server->state->set('database.dsn', 'sqlite:database.db3');
            $this->server->state->set('database.user', "");
            $this->server->state->set('database.pass', "");
            Output::success('Conexión a la base de datos restablecida a SQLite por defecto');
            return 0;
        }

        if (!$value) {
            Output::error('Debe especificar un valor para la conexión');
            Output::line();
            Output::line($this->usage);
            return 1;
        }

        try {
            $this->server->state->set("database.$key", $value);
            $this->server->state->save();
            Output::success("Clave '$key' actualizada");
            return 0;
        } catch (Throwable $e) {
            Output::error("Error al establecer: " . $e->getMessage());
            return 1;
        }
    }
}
