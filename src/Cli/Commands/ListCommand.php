<?php
namespace Irbis\Cli\Commands;

use Throwable;
use Irbis\Cli\Command;
use Irbis\Cli\Output;
use Irbis\App\Controller;


class ListCommand extends Command
{
    public string $name = 'list';
    public string $description = 'Lista las aplicaciones disponibles y acopladas';
    public string $usage = 'irbis list [--all]';

    public function handle(): int
    {
        try {
            $showAll = $this->hasOption('all');
            $installedApps = $this->server->state->get('applications') ?: [];

            if ($showAll) {
                // Mostrar todas las aplicaciones disponibles
                $this->showAllApplications($installedApps);
            } else {
                // Mostrar solo las instaladas
                $this->showInstalledApplications($installedApps);
            }

            return 0;

        } catch (Throwable $e) {
            Output::error("Error: " . $e->getMessage());
            return 1;
        }
    }

    /**
     * Muestra solo las aplicaciones instaladas
     */
    private function showInstalledApplications(array $installed): void
    {
        if (empty($installed)) {
            Output::warning('No hay aplicaciones instaladas');
            Output::info('Usa "irbis list --all" para ver las aplicaciones disponibles');
            return;
        }

        Output::title('Aplicaciones instaladas');

        $rows = [];

        foreach ($installed as $alias => $namespace) {
            try {
                $controller = $this->server->getController($namespace);
                $rows[] = [
                    $controller::$name ?? 'n/a',
                    $namespace,
                    $controller::$version ?? 'n/a',
                    $controller::$author ?? 'desconocido',
                ];
            } catch (\Throwable $e) {
                $rows[] = [
                    'Error',
                    $namespace,
                    '-',
                    $e->getMessage(),
                ];
            }
        }

        Output::table(
            ['Nombre', 'Namespace', 'Versión', 'Autor'],
            $rows
        );
    }

    /**
     * Muestra todas las aplicaciones disponibles y marca las instaladas
     */
    private function showAllApplications(array $installed): void
    {
        // Buscar todos los controladores en *Apps/*/Controller.php
        $pattern = BASE_PATH . '/*Apps/*/Controller.php';
        $controllers = glob($pattern);

        if (empty($controllers)) {
            Output::warning('No se encontraron aplicaciones disponibles');
            return;
        }

        Output::title('Aplicaciones disponibles');

        $rows = [];

        foreach ($controllers as $controllerPath) {
            // Extraer namespace del path
            $namespace = str_replace(
                [BASE_PATH . '/', '/Controller.php'],
                '',
                $controllerPath
            );
            $namespace = str_replace('\\', '/', $namespace);

            $attached = in_array($namespace, $installed);
            $status = $attached ? Output::color('✓', 'green') : Output::color('○', 'gray');

            try {
                if ($attached) {
                    $controller = $this->server->getController($namespace);
                } else {
                    $controller = Controller::fromNamespace($namespace);
                }
                
                $rows[] = [
                    $status,
                    $controller::$name ?? 'n/a',
                    $namespace,
                    $controller::$version ?? 'n/a',
                    $controller::$author ?? 'desconocido',
                ];
            } catch (\Throwable $e) {
                $rows[] = [
                    Output::color('✗', 'red'),
                    'Error',
                    $namespace,
                    '-',
                    $e->getMessage(),
                ];
            }
        }

        Output::table(
            ['', 'Nombre', 'Namespace', 'Versión', 'Autor'],
            $rows
        );

        Output::line('Leyenda: ' . Output::color('✓', 'green') . ' Acoplada  ' 
                     . Output::color('○', 'gray') . ' Disponible  '
                     . Output::color('✗', 'red') . ' Error');
        Output::line();
    }
}
