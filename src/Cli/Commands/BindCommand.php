<?php
namespace Irbis\Cli\Commands;

use Throwable;
use Irbis\Cli\Command;
use Irbis\Cli\Output;
use Irbis\Orm\RecordSet;
use Irbis\Orm\Connector;

// TODO: aun falta terminar de implementar el ORM
class BindCommand extends Command
{
    public string $name = 'bind';
    public string $description = 'Enlaza un modelo a la base de datos (crea la tabla)';
    public string $usage = 'irbis bind <model_name> [--rebuild]';

    public function handle(): int
    {
        $modelName = $this->argument(0);

        if (!$modelName) {
            Output::error('Debe especificar un nombre de modelo');
            Output::line();
            Output::line($this->usage);
            return 1;
        }

        $rebuild = $this->hasOption('rebuild');

        if ($rebuild) {
            Output::warning("Reconstruyendo tabla '{$modelName}'...");
            
            // Eliminar tabla existente
            $db = Connector::instance();
            $db->query("DROP TABLE IF EXISTS {$modelName}");
            
            Output::info('Tabla eliminada');
        }

        // Enlazar el modelo (crea la tabla)
        Output::info("Enlazando modelo '{$modelName}'...");
        $model = RecordSet::bind($modelName);

        Output::success("Modelo '{$modelName}' enlazado correctamente");
        
        if ($rebuild) {
            Output::warning('La tabla ha sido recreada. Los datos anteriores se han perdido.');
        }

        return 0;
    }
}
