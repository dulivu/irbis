<?php
namespace Irbis\Cli;

use Exception;
use Irbis\Server;

/**
 * Clase base abstracta para todos los comandos CLI
 */
abstract class Command
{
    protected array $arguments = [];
    protected array $options = [];
    protected ?Server $server = null;
    public string $name = '';
    public string $description = '';
    public string $usage = '';

    /**
     * Ejecutar el comando
     */
    abstract public function handle(): int;

    /**
     * Establece los argumentos y opciones del comando
     */
    public function setInput(array $arguments, array $options, Server $server): void
    {
        $this->arguments = $arguments;
        $this->options = $options;
        $this->server = $server;
    }

    /**
     * Obtiene un argumento por índice
     */
    protected function argument(int $index, $default = null)
    {
        return $this->arguments[$index] ?? $default;
    }

    /**
     * Obtiene una opción
     */
    protected function option(string $name, $default = false)
    {
        return $this->options[$name] ?? $default;
    }

    /**
     * Verifica si existe un argumento
     */
    protected function hasArgument(int $index): bool
    {
        return isset($this->arguments[$index]);
    }

    /**
     * Verifica si existe una opción
     */
    protected function hasOption(string $name): bool
    {
        return isset($this->options[$name]);
    }

    /**
     * Lanza una excepción con mensaje de error
     */
    protected function fail(string $message): void
    {
        throw new Exception($message);
    }

    /**
     * Muestra la ayuda del comando
     */
    public function showHelp(): void
    {
        Output::title($this->name);
        Output::line($this->description);
        Output::line();
        Output::line(Output::color('Uso:', 'yellow'));
        Output::line('  ' . $this->usage);
        Output::line();
    }
}
