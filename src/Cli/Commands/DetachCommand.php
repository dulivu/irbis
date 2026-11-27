<?php
namespace Irbis\Cli\Commands;

use Irbis\Cli\Command;
use Irbis\Cli\Output;
use Irbis\App\Controller;
use Irbis\App\Services;
use Irbis\Server;
use Throwable;
use RuntimeException;


class DetachCommand extends Command
{
    public string $name = 'detach';
    public string $description = 'Desacopla una aplicación instalada';
    public string $usage = 'irbis detach <namespace|alias>';

    public function handle(): int
    {
        $namespace = $this->argument(0);

        if (!$namespace) {
            Output::error('Debe especificar el namespace ó alias de la aplicación');
            Output::line();
            Output::line($this->usage);
            return 1;
        }

        Output::warning("Ejecutando desacoplamiento de '{$namespace}'...");
        $controller = $this->server->getController($namespace);
        if ($controller) {
            $this->detach($controller);
        }

        $appName = $controller::$name ?? $namespace;
        Output::success("Aplicación '{$appName}' desacoplada correctamente");

        return 0;
    }

    public function detach (Controller $controller): void
    {
        $name = $controller::$name;
        $namespace = $controller->directory->namespace();

        // validar dependencias inversas
        $this->server->walkControllers(function($ctrl) use ($namespace) {
            if (in_array($namespace, $ctrl::$depends)) {
                $ns = $ctrl->directory->namespace();
                throw new RuntimeException(
                    "Se encontró una dependencia hacia '{$namespace}'. ".
                    "Primero desinstale '{$ns}' para poder continuar."
                );
            }
        });

        // ejecutar hook de desinstalación
        if (method_exists($controller, 'detach')) {
            $controller->detach();
        }

        // actualizar estado del servidor
        $this->server->state->set("applications.{$name}", null);
        $this->server->state->save();
    }
}
