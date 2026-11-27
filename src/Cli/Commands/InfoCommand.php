<?php
namespace Irbis\Cli\Commands;

use Irbis\Cli\Command;
use Irbis\Cli\Output;
use Irbis\App\Controller;
use Throwable;


class InfoCommand extends Command
{
    public string $name = 'info';
    public string $description = 'Muestra información de una aplicación instalada';
    public string $usage = 'irbis info <namespace|alias>';

    public function handle(): int
    {
        $namespace = $this->argument(0);

        if (!$namespace) {
            Output::error('Debe especificar el namespace de la aplicación');
            Output::line();
            Output::line($this->usage);
            return 1;
        }

        try {
            $controller = $this->server->getController($namespace);
            $attached = True;
            if (!$controller) {
                $attached = False;
                $controller = Controller::fromNamespace($namespace);
            }

            Output::title("Información de la aplicación");

            Output::line(Output::color('Nombre:', 'yellow') . '        ' . ($controller::$name ?? 'n/a'));
            Output::line(Output::color('Namespace:', 'yellow') . '     ' . ($controller->directory->namespace()));
            Output::line(Output::color('Versión:', 'yellow') . '       ' . ($controller::$version ?? 'n/a'));
            Output::line(Output::color('Autor:', 'yellow') . '         ' . ($controller::$author ?? 'desconocido'));
            Output::line(Output::color('Estado:', 'yellow') . '        ' . 
                ($attached ? Output::color('Acoplada', 'green') : Output::color('Sin acoplar', 'gray')));

            // Dependencias
            $depends = $controller::$depends ?? [];
            if (!empty($depends)) {
                Output::line(Output::color('Dependencias:', 'yellow') . '  ' . implode(', ', $depends));
            } else {
                Output::line(Output::color('Dependencias:', 'yellow') . '  Ninguna');
            }

            // Descripción
            $description = $controller::$description ?? 'Sin descripción';
            Output::line();
            Output::line(Output::color('Descripción:', 'yellow'));
            Output::line($description);
            Output::line();

            return 0;

        } catch (Throwable $e) {
            Output::error("Error al obtener información: " . $e->getMessage());
            return 1;
        }
    }
}
