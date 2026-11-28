<?php
namespace Irbis\Cli;

use Irbis\Server;
use Exception;
use Throwable;

/**
 * Aplicación CLI principal - Router de comandos
 */
class Application
{
    private array $commands = [];
    private Server $server;

    public function __construct()
    {
        $this->server = Server::instance();

        // Registrar todos los comandos disponibles
        $this->registerCommand(new Commands\AttachCommand());
        $this->registerCommand(new Commands\DetachCommand());
        $this->registerCommand(new Commands\InfoCommand());
        $this->registerCommand(new Commands\ListCommand());
        $this->registerCommand(new Commands\BindCommand());
        $this->registerCommand(new Commands\ConnCommand());
    }

    /**
     * Registra un comando
     */
    private function registerCommand(Command $command): void
    {
        $this->commands[$command->name] = $command;
    }

    /**
     * Ejecuta la aplicación
     */
    public function run(array $argv): int
    {
        // Remover el nombre del script
        array_shift($argv);

        // Si no hay argumentos, mostrar ayuda
        if (empty($argv)) {
            $this->showHelp();
            return 0;
        }

        $commandName = array_shift($argv);

        // Comandos especiales
        if (in_array($commandName, ['--version', '-v'])) {
            $this->showVersion();
            return 0;
        }

        if (in_array($commandName, ['--help', '-h', 'help'])) {
            $this->showHelp();
            return 0;
        }

        // Buscar el comando
        if (!isset($this->commands[$commandName])) {
            Output::error("Comando no encontrado: {$commandName}");
            Output::line();
            Output::line("Usa 'irbis --help' para ver los comandos disponibles.");
            return 1;
        }

        $command = $this->commands[$commandName];

        // Parsear argumentos y opciones
        [$arguments, $options] = $this->parseInput($argv);

        // Verificar si se solicita ayuda para el comando
        if (isset($options['help']) || isset($options['h'])) {
            $command->showHelp();
            return 0;
        }

        // Ejecutar el comando
        try {
            $command->setInput($arguments, $options, $this->server);
            return $command->handle();
        } catch (Throwable $e) {
            Output::error($e->getMessage());
            if ($this->server->state->get('server.debug')) {
                Output::line();
                Output::line($e->getTraceAsString());
            }
            return 1;
        }
    }

    /**
     * Retorna true si el comando está registrado en esta aplicación.
     */
    public function hasCommand(string $name): bool
    {
        return isset($this->commands[$name]);
    }

    /**
     * Parsea los argumentos de entrada separando argumentos de opciones
     */
    private function parseInput(array $input): array
    {
        $arguments = [];
        $options = [];
        $valueOptions = ['schema', 'schema_url'];

        for ($i = 0, $count = count($input); $i < $count; $i++) {
            $arg = $input[$i];
            if (str_starts_with($arg, '--')) {
                // Opción larga: --name=value o --flag
                $name = substr($arg, 2);
                if (str_contains($name, '=')) {
                    [$name, $value] = explode('=', $name, 2);
                    $options[$name] = $value;
                } else {
                    if (in_array($name, $valueOptions, true)) {
                        if (!isset($input[$i + 1]) || str_starts_with($input[$i + 1], '-')) {
                            $options[$name] = null;
                        } else {
                            $options[$name] = $input[++$i];
                        }
                    } else {
                        $options[$name] = true;
                    }
                }
            } elseif (str_starts_with($arg, '-') && $arg !== '-') {
                // Opción corta: -f
                $name = substr($arg, 1);
                $options[$name] = true;
            } else {
                // Argumento posicional
                $arguments[] = $arg;
            }
        }

        return [$arguments, $options];
    }

    /**
     * Muestra la versión
     */
    private function showVersion(): void
    {
        Output::line('Irbis Framework CLI v' . Server::VERSION);
    }

    /**
     * Muestra la ayuda general
     */
    private function showHelp(): void
    {
        Output::title('Irbis Framework CLI v' . Server::VERSION);
        Output::line('Herramienta de línea de comandos para gestionar aplicaciones Irbis');
        Output::line();
        Output::line(Output::color('Uso:', 'yellow'));
        Output::line('  irbis <comando> [argumentos] [opciones]');
        Output::line();
        Output::line(Output::color('Comandos disponibles:', 'yellow'));

        $maxLength = max(array_map(function($cmd) {
            return strlen($cmd->name);
        }, $this->commands));

        foreach ($this->commands as $command) {
            $name = str_pad($command->name, $maxLength + 2);
            Output::line('  ' . Output::color($name, 'green') . $command->description);
        }

        Output::line();
        Output::line(Output::color('Opciones globales:', 'yellow'));
        Output::line('  --help, -h     Muestra esta ayuda');
        Output::line('  --version, -v  Muestra la versión del framework');
        Output::line();
        Output::line('Para obtener ayuda de un comando específico:');
        Output::line('  irbis <comando> --help');
        Output::line();
    }
}
