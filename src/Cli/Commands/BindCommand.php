<?php
namespace Irbis\Cli\Commands;

use Throwable;
use Irbis\Cli\Command;
use Irbis\Cli\Output;
use Irbis\Orm\RecordSet;
use Irbis\Orm\Connector;
use Irbis\Orm\Types\Schema;

class BindCommand extends Command
{
    public string $name = 'bind';
    public string $description = 'Enlaza un modelo a la base de datos (crea la tabla)';
    public string $usage = 'irbis bind <model_name> [--schema ALIAS|--schema=ALIAS] [--schema_url VALUE|--schema_url=VALUE] [--rebuild]';

    public function handle(): int
    {
        $modelName = $this->argument(0);

        if (!$modelName) {
            Output::error('Debe especificar un nombre de modelo');
            Output::line();
            Output::line($this->usage);
            return 1;
        }
        if (count($this->arguments) !== 1) {
            Output::error('El comando bind solo acepta un nombre de modelo');
            Output::line();
            Output::line($this->usage);
            return 1;
        }

        foreach (array_keys($this->options) as $name) {
            if (!in_array($name, ['rebuild', 'schema', 'schema_url'], true)) {
                Output::error("Opción desconocida para bind: --{$name}");
                return 1;
            }
        }

        $rebuildOption = $this->option('rebuild', false);
        if ($rebuildOption !== false && $rebuildOption !== true) {
            Output::error('La opción --rebuild no acepta valores');
            return 1;
        }
        $rebuild = $rebuildOption === true;

        $schemaAlias = $this->option('schema', false);
        $schemaUrl = $this->option('schema_url', false);
        if ($schemaAlias === null || $schemaUrl === null) {
            Output::error('Falta el valor de una opción --schema o --schema_url');
            return 1;
        }
        if ($schemaAlias === false && $schemaUrl !== false) {
            Output::error('La opción --schema_url requiere --schema');
            return 1;
        }
        if ($schemaAlias !== false && ($schemaAlias === '' || !is_string($schemaAlias))) {
            Output::error('La opción --schema requiere un alias');
            return 1;
        }
        if ($schemaUrl !== false && ($schemaUrl === '' || !is_string($schemaUrl))) {
            Output::error('La opción --schema_url requiere una URL');
            return 1;
        }

        try {
            $schema = null;
            if ($schemaAlias !== false) {
                $connector = Connector::instance();
                $driver = $connector->getAttribute(\PDO::ATTR_DRIVER_NAME);
                if ($driver === 'sqlite') {
                    if ($schemaUrl === false) {
                        throw new \InvalidArgumentException("SQLite schema '{$schemaAlias}' requires a URL");
                    }
                    $schema = Schema::fromBasePath((string) $schemaAlias, (string) $schemaUrl);
                } else {
                    if ($schemaUrl !== false) {
                        throw new \InvalidArgumentException('schema_url only applies to SQLite');
                    }
                    $schema = new Schema((string) $schemaAlias);
                }
            }

            if ($rebuild) {
                Output::warning("Reconstruyendo y migrando tabla del modelo '{$modelName}'...");
            } else {
                Output::info("Enlazando modelo '{$modelName}'...");
            }

            RecordSet::bind($modelName, $rebuild, $schema);

            Output::success("Modelo '{$modelName}' enlazado correctamente");
            if ($rebuild) {
                Output::info('Reconstrucción completada; las columnas comunes conservan sus datos.');
            }
            return 0;
        } catch (Throwable $e) {
            Output::error($e->getMessage());
            return 1;
        }
    }
}
