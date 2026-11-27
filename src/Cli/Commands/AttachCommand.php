<?php
namespace Irbis\Cli\Commands;

use Throwable;
use Irbis\Cli\Command;
use Irbis\Cli\Output;
use Irbis\App\Controller;
use Irbis\Server;
use Irbis\App\Services;


class AttachCommand extends Command
{
    public string $name = 'attach';
    public string $description = 'Acopla una aplicación disponible';
    public string $usage = 'irbis attach <namespace>';

    public function handle(): int
    {
        $namespace = $this->argument(0);

        if (!$namespace) {
            Output::error('Debe especificar el namespace de la aplicación');
            Output::line();
            Output::line($this->usage);
            return 1;
        }

        Output::info("Ejecutando acoplamiento de '{$namespace}'...");
        $controller = Controller::fromNamespace($namespace);
        $this->attach($controller);

        $appName = $controller::$name ?? $namespace;
        Output::success("Aplicación '{$appName}' acoplada correctamente");

        return 0;
    }

    public function attach (Controller $controller): void
    {
        $applications = $this->server->state->get('applications') ?: [];
        $depends = $controller::$depends;
        $name = $controller::$name;
        $namespace = $controller->directory->namespace();
        $helpers = [];

        # flag para indicar que la aplicación ya esta acoplada
        $exists = in_array(
            $name, array_keys($applications)) || 
            in_array($namespace, array_values($applications)
        );
        
        // validar dependencias
        if ($depends) {
            // filtrar dependencias faltantes
            $missing = array_filter(
                $depends, 
                function ($depend) use ($applications) {
                    return !in_array($depend, $applications);
                }
            );
            // instalar dependencias faltantes
            if ($missing) {
                foreach ($missing as $depend) {
                    $this->attach(Controller::fromNamespace($depend));
                }
            }
        }

        $this->server->addController($controller);
        if (method_exists($controller, 'attach')) {
            $helpers = $controller->attach($exists) ?: [];
        }

        // actualizar estado del servidor
        $this->server->state->set("applications.{$name}", $namespace);

        foreach ($helpers as $depend) {
            $this->attach(Controller::fromNamespace($depend));
        }

        $this->server->state->save();
    }
}
