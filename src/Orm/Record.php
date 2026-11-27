<?php
namespace Irbis\Orm;
use Irbis\Orm\Model;
use Irbis\Orm\Model\Property;
use Irbis\Common\Exceptions\OrmException;
use Irbis\Orm\Model\Properties\OneToMany;
use Irbis\Orm\Model\Properties\ManyToMany;
use Irbis\Orm\Model\Properties\ManyToOne;


/**
 * Carácteristicas:
 * - Mantiene referencia al recordset y backbone
 * - Permite acceder y modificar propiedades del registro
 * - Gestiona datos por guardar y relaciones para ejecutar
 */
class Record
{
    public const PREPARED_CHILDREN = 1 << 0; // 01
    public const PREPARED_DATA     = 1 << 1; // 10

    public int $index;
    private RecordSet $recordset;
    private Backbone $backbone;

    private array $data_raw = [];
    private array $data_prepared = [];
    private array $data_children = [];
    private array $method_cache = [];

    /**
     * Normalmente un Record se crea desde un RecordSet, utilizando insert o select
     * 
     * @api, es posible crear registros sueltos de ser necesarios
     * 
     * $record = new Record('Model'); // crear un nuevo registro
     * $record->name = 'Jhon';
     * $record->save();
     * 
     * $record = new Record('Model', 1); // captura un registro con id=1 para editarlo
     * $record->name = 'Jhon';
     * $record->save();
     * 
     * @param string|RecordSet $recordset, el RecordSet o el nombre del modelo
     * @param mixed $data_raw, datos crudos o id del registro a capturar
     */
    public function __construct (string|RecordSet $recordset, mixed $data_raw = [])
    {
        if (is_string($recordset)) {
            $recordset = new RecordSet($recordset);
        }
        if (is_numeric($data_raw) || is_string($data_raw)) {
            $data_raw = $recordset->preparedRaw($data_raw);
        }
        
        $this->recordset = $recordset;
        $this->backbone = $recordset->backbone;

        $this->data_raw = is_array($data_raw) ? $data_raw : [];
    }

    public function __debugInfo(): array
    {
        return $this->debug();
    }

    /**
     * @api, por compatibilidad devuelve el id del registro como un array
     * @return array
     */
    public function ids(): array
    {
        return [$this->id !== Model::NOID ? $this->id : null];
    }

    /**
     * devuelve la información del registro como un array
     * 
     * @param bool $only_data, si es true devuelve solo los datos crudos
     * @return array
     */
    public function debug(bool $only_data = false): array
    {
        return $only_data ? $this->data_raw : [
            'model' => $this->backbone->name,
            'data' => $this->data_raw
        ];
    }

    /**
     * Valida y entrega una propiedad del modelo
     * 
     * @throws \Irbis\Common\Exceptions\OrmException, si no existe la propiedad
     * @return Property, la propiedad validada
     */
    public function __validateProperty ($key): Property
    {
        if (!$this->backbone->hasProperty($key)) {
            throw new OrmException("property $key not defined for model {$this->backbone->name}");
        }
        return $this->backbone->getProperty($key);
    }

    public function __isset ($key): bool
    {
        return $this->backbone->hasProperty($key);
    }

    public function __toString ()
    { 
        return "".$this->id;
    }

    /**
     * @api, al solicitar un valor del registro
     * este valor se calcula desde los datos crudos
     * y se aplican calculos según su tipo de propiedad
     *
     * @param string $key, la clave de la propiedad
     * @return mixed, el valor calculado
     */
    public function __get ($key): mixed
    {
        $property = $this->__validateProperty($key);

        if ($property->hidden) {
            throw new OrmException("'{$key}' es una propiedad oculta");
        }

        $value = $property->applyRead($this->data_raw[$key] ?? null, $this);
        $value = $property->applyGetter($value, $this);

        $this->data_raw[$key] = $value;
        return $value;
    }

    /**
     * @api, al asignar un valor a una propiedad del registro este valor se procesa
     * según su tipo de propiedad y se aplican validaciones correspondientes
     * De estas asignaciones se preparan datos para almacenar en la base de datos
     * Si el elemento asignado es un conjunto relación, se queda listo para ser ejecutado
     *
     * @param string $key, la clave de la propiedad
     * @param mixed $value, el valor a asignar
     * @return void
     */
    public function __set ($key, $value): void
    {
        $property = $this->__validateProperty($key);

        if ($value === null && $property->required) {
            throw new OrmException("Se requiere un valor para '{$key}'");
        }

        $value = $property->applySave($value, $this);
        $value = $property->applySetter($value, $this);
        
        if ($property instanceof OneToMany || $property instanceof ManyToMany) {
            $this->data_children[$key] = $value; // incluso si es null
        }

        $this->data_raw[$key] = $value;
        
        if ($property->storable && !$property->readonly) {
            $value = $property->applyStore($value, $this);
            $this->data_prepared[$key] = $value;
        }
    }

    /**
     * @api, el backbone tiene métodos definidos por sus Modelos
     * al llamar a un método del Record este busca en el backbone
     * y ejecuta el método correspondiente como si fuera del Record
     * Backbone devuelve un clon, lo que permite repetir la llamada
     */
    public function __call ($key, $args)
    {
        if (!array_key_exists($key, $this->method_cache)) {
            $method = $this->backbone->getMethod($key);
            if (!$method) {
                throw new OrmException("undefined method $key for model {$this->backbone->name}");
            }
            $this->method_cache[$key] = $method;
        }

        $r = $this->method_cache[$key]->call($this, $args);
        unset($this->method_cache[$key]);
        return $r;
    }

    /**
     * @api, ejecuta el almacenamiento de los datos preparador en bd
     * distingue si se requiere una inserción o actualización
     * 
     * @return void
     */
    public function save(): void
    {
        if ($this->id === Model::NOID) {
            $this->__failToDefault(); // aplica valores por defecto
            $this->__executeInsert(); // guarda el registro en bd
            $this->__saveChildSets(); // ejecuta los campos relacionados (OneToMany y ManyToMany)
            $this->__clearPrepared(); // limpia los datos pendientes
        } else {
            $this->__executeUpdate(); // guarda los cambios en bd
            $this->__saveChildSets(); // ejecuta los campos relacionados (OneToMany y ManyToMany)
            $this->__executeJoins(); // actualiza los registros relacionados (joins)
            $this->__clearPrepared(); // limpia los datos pendientes
        }
    }

    /**
     * @api, permite asignar valores por medio de un arreglo
     * útil cuando se quiere aplicar en una sola línea
     * 
     * en lugar de:
     * $record->field1 = 'value1';
     * $record->field2 = 'value2';
     * $record->save();
     *
     * aplica:
     * $data = ['field1'=>'value1', 'field2'=>'value2'];
     * $record->fill($data);
     * $record->save();
     * 
     * @return void
     */
    public function fill(array $data): void
    {
        $props = $this->backbone->getProperties();

        foreach ($props as $prop) {
            $key = $prop->name;
            if (array_key_exists($key, $data)) {
                $this->{$key} = $data[$key];
            }
        }
    }

    /**
     * Devuelve la etiqueta de un campo, si no tiene etiqueta definida
     */
    public function __label(string $field): string
    {
        $prop = $this->backbone->getProperty($field);
        return $prop?->label ?: str_snake_to_phrase($field);
    }

    /**
     * Envolturo para delegar la inserción al RecordSet y 
     * mantener coherencia con el código de Record
     * @return void
     */
    public function __executeInsert(): void
    {
        $this->recordset->executeInsert([$this]);
    }

    /**
     * Devuelve los datos preparados para su ejecución/almacenamiento
     * Se utiliza cuando se quiere almacenar los datos del registro insert/update
     * @param int $flags, que datos debe devolver
     * @return array, lista de datos preparados
     */
    public function __getPrepared(int $flags = self::PREPARED_DATA): array
    {
        $data = [];

        if ($flags & self::PREPARED_DATA) {
            $data = array_merge($data, $this->data_prepared);
        }

        if ($flags & self::PREPARED_CHILDREN) {
            $data = array_merge($data, $this->data_children);
        }

        return $data;
    }

    /**
     * Cuando se establece un valor de un campo relación (OneToMany o ManyToMany)
     * estos conjuntos relación se preparan en una variable $data_children
     * Este método se encarga de ejecutar las operaciones de relacionamiento
     * @return void
     */
    public function __saveChildSets(): void
    {
        foreach ($this->data_children as $key => $newset) {
            $prop = $this->backbone->getProperty($key);

            // obtener registros actuales, reales
            $currentset = $prop->applyRead(null, $this);

            if ($prop instanceof OneToMany) {
                // filtrar del current los posibles ids que esten en new
                if ($newset !== null) {
                    $currentset = $currentset->filter(fn($r) => !$newset->contains($r));
                }
                // eliminar los registros huerfanos
                $currentset->delete();
            }

            $newset?->executeInsert();
            $newset?->executeSelect();
            $newset?->clearSelect();
            $newset?->clearInsert();

            if ($prop instanceof ManyToMany) {
                // limpiar la relación con los registros actuales
                $currentset->executeNmDelete();

                // crear la nueva relación, si $recordset tiene elementos
                $newset?->executeNmInsert();
            }
        }
    }

    /**
     * Limpia los datos preparados, se recomienda usarlo luego de guardar datos en bd
     * @return void
     */
    public function __clearPrepared(): void
    {
        $this->data_children = [];
        $this->data_prepared = [];
    }

    /**
     * helper, para establecer por fuera los valores crudos del registro
     * utilizado en RecordSet cuando es necesario
     * @param string $key, el nombre del campo
     * @param mixed $value, el valor crudo a establecer
     * @return void
     */
    public function __setRawValue(string $key, mixed $value): void
    {
        $this->data_raw[$key] = $value;
    }

    /**
     * wrapper para establecer múltiples valores crudos a la vez
     * @param array $values, los valores crudos a establecer
     * @return void
     */
    public function __setRawValues(array $values): void
    {
        foreach ($values as $key => $value) {
            $this->__setRawValue($key, $value);
        }
    }

    /**
     * Asigna los valores proporcionados aplicando valores por defecto
     * este debe recibir todo el conjunto de valores por asignar,
     * no se recomienda pasarlo por partes individuales
     ** Usado durante la inserción de registros
     * @param array $values, los valores a asignar
     * @return void
     */
    public function __setOrDefault(array $values): void
    {
        $props = $this->backbone->getProperties();

        foreach ($props as $prop) {
            $key = $prop->name;
            if (array_key_exists($key, $values)) {
                $this->{$key} = $values[$key];
            } else {
                $this->{$key} = $prop->applyDefault($this);
            }
        }
    }

    /**
     * Una vez asignados los valores a diversos campos manualmente
     * este método aplica valores por defecto a las propiedades no establecidas
     * @return void
     */
    public function __failToDefault(): void
    {
        $props = $this->backbone->getProperties();

        foreach ($props as $prop) {
            $key = $prop->name;
            if (!array_key_exists($key, $this->data_raw)) {
                $this->{$key} = $prop->applyDefault($this);
            }
        }
    }

    /**
     * Ejecuta una sentecia update para almacenar los datos preparados en bd
     * Si no hay datos preparados, no hace nada
     * @return void
     */
    public function __executeUpdate(): void
    {
        $connector = $this->recordset->connector;
        $builder = $connector->builder;
        $model = $this->backbone->name;

        $to_update = $this->__getPrepared();
        if (!$to_update) return; // Saltar, no hay datos para actualizar

        [$update_query, $update_params] = $builder->updateQuery(
            table: $model,
            set: $to_update,
            where: ['id' => $this->id],
            statement: true
        );

        $stmt = $connector->prepare($update_query);
        $stmt->execute($update_params);
    }

    /**
     * Ejecuta sentencias update para los registros relacionados (joins)
     * Si no hay registros relacionados, no hace nada
     * @return void
     */
    public function __executeJoins(): void
    {
        $connector = $this->recordset->connector;
        $builder = $connector->builder;
        $joins = $this->backbone->getJoins();

        foreach ($joins as $join) {
            $join_table = $join['table'];
            $join_relation = $join['relation'];
            $join_fields = $join['fields'];
            $join_id = (string) $this->data_raw[$join_relation];
            $join_update = array_combine(
                $join_fields, 
                array_map(
                    fn($field) => (string) $this->data_raw[$field], 
                    $join_fields
                )
            );

            if ($join_id && $join_update) {
                [$update_query, $update_params] = $builder->updateQuery(
                    table: $join_table,
                    set: $join_update,
                    where: ['id' => $join_id],
                    statement: true
                );
                $stmt = $connector->prepare($update_query);
                $stmt->execute($update_params);
            }
        }
    }

    /**
     * Ejecuta una sentencia delete para eliminar el registro de bd
     * Si el registro no tiene ID (es nuevo), no hace nada
     * Quita el registro de su conjunto de registros perteneciente
     * @return void
     */
    public function __executeDelete(bool $propagate = false): void
    {
        if ($this->id === Model::NOID) return; // Saltar, no hay registro para eliminar

        $connector = $this->recordset->connector;
        $builder = $connector->builder;
        $model = $this->backbone->name;

        $delete_query = $builder->deleteQuery(
            table: $model,
            where: ['id:=' => [$this->id]],
            statement: false
        );

        $connector->exec($delete_query);

        if ($propagate) {
            
        }

        $this->recordset->unset($this);
    }
}