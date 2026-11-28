<?php
namespace Irbis\Orm;
use PDO;
use ArrayObject;
use InvalidArgumentException;
use Irbis\Orm\Model;
use Irbis\Orm\Model\Property;
use Irbis\Orm\Model\Properties\Types;
use Irbis\Orm\Model\Properties\ManyToOne;
use Irbis\Orm\Model\Properties\OneToMany;
use Irbis\Orm\Model\Properties\ManyToMany;
use Irbis\Common\Exceptions\OrmException;
use Irbis\Common\Tools\Json;
use Irbis\Orm\Types\Schema;


/**
 * Carácteristicas:
 * - Agrupa registros de un mismo modelo
 * - Permite realizar operaciones DML (insert, select, update, delete)
 * - Mantiene referencia al registro padre y la propiedad que lo originó
 */
class RecordSet extends ArrayObject
{
    public readonly Connector $connector;
    public readonly Backbone $backbone;
    public readonly ?Schema $schema;

    // referencia al registro de donde se originó este recordset
    public ?Record $parent_record = null;
    public ?Property $parent_property = null;

    // flags
    private array $inserting = [];
    private array $selecting = [];

    public function __construct(string $name, Schema|string|false|null $schema = null)
    {
        $this->connector = Connector::instance();
        $this->backbone = Backbone::instance($name);

        if ($schema === false) {
            $this->schema = null;
        } elseif ($schema === null) {
            $this->schema = $this->connector->getSchema();
        } else {
            $captured = $schema instanceof Schema ? $schema : new Schema($schema);
            $this->connector->activateSchema($captured);
            $this->schema = $captured;
        }
    }

    public function __toString ()
    { 
        return Json::encode($this->ids()); 
    }

    public function __debugInfo(): array
    {
        return $this->debug();
    }

    /**
     * @api, Devuelve un arreglo con los IDs de los registros en el RecordSet
     * Si se proporciona $subset, devuelve los IDs de ese subconjunto
     * 
     * @param array $subset
     * @return array
     */
    public function ids(array $subset = []): array
    {
        $records = $subset ?: (array) $this;
        
        return array_map(function ($i) { 
            return $i->id;
        }, $records);
    }

    /**
     * Asegura que solo se agreguen instancias de Record al RecordSet
     * Si el Record::id ya existe en el RecordSet, se aplica reemplazo
     * @param mixed $key
     * @param mixed $value
     * @throws InvalidArgumentException si $value no es una instancia de Record
     * @return void
     */
    public function offsetSet($key, $value): void
    {
        if (!$value instanceof Record) {
            throw new InvalidArgumentException(
                'only Record object instances are allowed on RecordSet'
            );
        }

        // busca su id dentro del recordset actual
        $id = $value->id;
        $exists = array_search($id, $this->ids(), true);

        // si el id existe y no es un registro nuevo, se reemplaza el key
        if ($id !== Model::NOID && $exists !== false) {
            $key = $exists;
        }

        parent::offsetSet($key, $value);
    }

    /**
     * Devuelve un arreglo estructurado con los datos
     * principales del conjunto
     * @return array
     */
    public function debug (): array
    {
        $data = array_map(function ($i) {
            return $i->debug(true);
        }, (array) $this);

        $parent_record = false;
        if ($this->parent_record) {
            $o = $this->parent_record->debug();
            $parent_record = "{$o['model']}({$this->parent_record->id})";
        }

        $parent_property = false;
        if ($this->parent_property) {
            $parent_property = "{$this->parent_property->name}({$this->parent_property->getType()->value})";
        }

        return [
            'model' => $this->backbone->name,
            'parent' => $parent_record,
            'relation' => $parent_property,
            'data' => $data
        ];
    }


    /**
     * @api, Verifica si el RecordSet contiene un registro específico
     * @param Record $record, el registro a verificar
     * @return bool, true si el registro está presente, false en caso contrario
     */
    public function contains(Record $record): bool
    {
        foreach ((array) $this as $r) {
            if ($r->id != Model::NOID && $r->id == $record->id) {
                return true;
            }
        }
        return false;
    }

    /**
     * @api, Filtra los registros del RecordSet según una función de callback
     * @param callable $fn, función que recibe ($record, $key) y devuelve true si se debe incluir
     * @return RecordSet, nuevo RecordSet con los registros que cumplen la condición
     */
    public function filter (callable $fn): RecordSet
    {
        // el nuevo recordset no tiene relacion con este, se pierde el parent
        $newset = new RecordSet($this->backbone->name, $this->schema ?: false);

        foreach ((array) $this as $k => $record) {
            if ($fn($record, $k)) { $newset[] = $record; }
        }
        return $newset;
    }

    /**
     * Crea un nuevo registro y lo agrega al conjunto
     * Si $prepare_data=true, prepara datos para su almacenamiento, agrega valores por defecto
     * Si $prepare_data=false, establece datos en crudo, para lectura
     * 
     * @param array $data, datos establecer en el nuevo registro
     * @param bool $prepare_data, true para preparar su almacenamiento
     * @return Record, el nuevo registro creado
     */
    public function newRecord(array $data = [], bool $prepare_data = true): Record
    {
        $record = new Record($this);
        if ($prepare_data) {
            $record->__setOrDefault($data);
        } else {
            $record->__setRawValues($this->mapRowColumnsToNames($data));
        }
        $this[] = $record;
        return $record;
    }

    /**
     * @api, Elimina un registro del RecordSet
     * @param Record $record, el registro a eliminar
     * @return void
     */
    public function unset(Record $record): void
    {
        foreach ($this as $key => $item) {
            if ($item->id === $record->id) {
                unset($this[$key]);
                break;
            }
        }
    }
    
    /**
     * Indica si este conjunto pertenece a una relación ManyToMany
     * @return bool, true si es ManyToMany, false en caso contrario
     */
    public function isManyToMany(): bool
    {
        return $this->parent_record && $this->parent_property instanceof ManyToMany;
    }

    /**
     * Indica si este conjunto pertenece a una relación OneToMany
     * @return bool, true si es OneToMany, false en caso contrario
     */
    public function isOneToMany(): bool
    {
        return $this->parent_record && $this->parent_property instanceof OneToMany;
    }

    /**
     * Recibe arreglos de datos para crear nuevos registros y añadirlos al conjunto
     * Los nuevos registros tambien se agregar a un subconjunto bandera $inserting
     * Al establecer un valor de un record, este queda preparado para su almacenamiento
     *   $record->name = 'Jhon';
     * 
     * @internal $inserting = subconjunto bandera de nuevos registros
     * @param array $inserts, [[$data], [$data], ...]
     * @return array, conjunto nuevo de registros
     */
    public function prepareInsert(array $inserts): array
    {
        $prepared = [];

        foreach ($inserts as $insert) {
            $prepared[] = $this->newRecord($insert);
        }

        return $this->inserting = $prepared;
    }

    private function mapPreparedColumns(array $data): array
    {
        $mapped = [];
        foreach ($data as $name => $value) {
            $prop = $this->backbone->getProperty((string) $name);
            $column = $prop ? ($prop->column ?: $prop->name) : (string) $name;
            $mapped[$column] = $value;
        }
        return $mapped;
    }

    private function mapRowColumnsToNames(array $row): array
    {
        $mapped = [];
        foreach ($row as $column => $value) {
            $name = null;
            foreach ($this->backbone->getProperties() as $prop) {
                if (($prop->column ?: $prop->name) === (string) $column) {
                    $name = $prop->name;
                    break;
                }
            }
            if ($name === null) {
                foreach ($this->prepareJoinDescriptors() as $join) {
                    foreach ($join['fields'] as $field) {
                        $fieldName = is_array($field) ? ($field['name'] ?? null) : $field;
                        $fieldColumn = is_array($field) ? ($field['column'] ?? $fieldName) : $field;
                        if ($fieldColumn === (string) $column) {
                            $name = $fieldName;
                            break 2;
                        }
                    }
                }
            }
            $mapped[$name ?? (string) $column] = $value;
        }
        return $mapped;
    }

    private function mapWhereColumns(array $where): array
    {
        $mapped = [];
        foreach ($where as $key => $value) {
            if (is_int($key) && is_array($value)) {
                $mapped[$key] = $this->mapWhereColumns($value);
                continue;
            }
            if (is_int($key)) {
                $mapped[$key] = $value;
                continue;
            }
            [$field, $operator] = array_pad(explode(':', (string) $key, 2), 2, '');
            $prop = $this->backbone->getProperty($field);
            $column = $prop ? ($prop->column ?: $prop->name) : $field;
            if (!$prop) {
                foreach ($this->prepareJoinDescriptors() as $join) {
                    foreach ($join['fields'] as $joinField) {
                        $fieldName = is_array($joinField) ? ($joinField['name'] ?? null) : $joinField;
                        $fieldColumn = is_array($joinField) ? ($joinField['column'] ?? $fieldName) : $joinField;
                        if ($fieldName === $field) {
                            $column = $join['table'].'.'.$fieldColumn;
                            break 2;
                        }
                    }
                }
            }
            $mapped[$operator !== '' ? $column.':'.$operator : $column] = $value;
        }
        return $mapped;
    }

    private function prepareJoinDescriptors(): array
    {
        $joins = $this->backbone->getJoins();
        foreach ($joins as &$join) {
            $relationProp = $this->backbone->getProperty($join['relation'] ?? '');
            $join['local']['column'] = $relationProp
                ? ($relationProp->column ?: $relationProp->name)
                : ($join['local']['column'] ?? $join['relation']);

            if (!empty($join['join_model'])) {
                $target = Backbone::instance($join['join_model']);
                $join['fields'] = array_map(function ($field) use ($target): array {
                    $name = is_array($field) ? ($field['name'] ?? '') : $field;
                    $prop = $target->getProperty($name);
                    return [
                        'name' => $name,
                        'column' => $prop ? ($prop->column ?: $prop->name) : $name
                    ];
                }, $join['fields']);
            }
        }
        unset($join);
        return $joins;
    }

    /**
     * Ejecuta un insert de los registros preparados en bd
     * Si no se proporciona un subconjunto utiliza el subconjunto $inserting
     * Si el conjunto es OneToMany, añade la relación con su padre
     * Asigna los ids generados a los registros insertados
     * 
     * @param array $prepared, subconjunto preparado para inserción
     * @return void
     */
    public function executeInsert(array $prepared = []): void
    {
        $prepared = $prepared ?: $this->inserting;

        if (!$prepared) return;

        $builder = $this->connector->builder;
        $to_insert = array_map(
            fn($record) => $this->mapPreparedColumns($record->__getPrepared()),
            $prepared
        );

        if ($this->isOneToMany()) {
            // actualizar los fks relación 1-n
            $prop = $this->parent_property;
            $targetProp = $this->backbone->getProperty($prop->target_property);
            $targetColumn = $targetProp
                ? ($targetProp->column ?: $targetProp->name)
                : $prop->target_property;
            foreach ($to_insert as $i => $item) {
                $to_insert[$i][$targetColumn] = $this->parent_record->id;
                $prepared[$i]->__setRawValue($prop->target_property, $this->parent_record);
            }
        }

        $to_insert = array_filter($to_insert);
        if (!$to_insert) return;

        [$insert_query, $insert_params] = $builder->insertQuery(
            table: $this->backbone->name,
            fields: array_keys($to_insert[0] ?? []),
            values: array_map(fn($i) => array_values($i), $to_insert),
            statement: true,
            schema: $this->schema
        );
        
        $stmt = $this->connector->prepare($insert_query);
        $stmt->execute($insert_params);

        $inserted_ids = $builder->insertedIds(
            $this->connector->lastInsertId(), 
            count($to_insert)
        );

        // TODO: puede que, count($inserted_ids) sea distinto a count($prepared)
        // eso porque, se hace un filtro de $to_insert para quitar las inserciones vacias
        foreach($prepared as $i => $record) {
            $record->__setRawValue('id', $inserted_ids[$i]);
        }
    }

    public function executeRecordUpdate(Record $record): void
    {
        $to_update = $record->__getPrepared();
        if (!$to_update) return;

        [$query, $params] = $this->connector->builder->updateQuery(
            table: $this->backbone->name,
            set: $this->mapPreparedColumns($to_update),
            where: ['id' => $record->id],
            statement: true,
            schema: $this->schema
        );

        $stmt = $this->connector->prepare($query);
        $stmt->execute($params);
    }

    public function executeJoinUpdates(Record $record): void
    {
        foreach ($this->prepareJoinDescriptors() as $join) {
            $join_table = $join['table'];
            $join_relation = $join['relation'];
            $join_fields = $join['fields'];
            $join_id = (string) $record->__getRawValue($join_relation);
            $join_update = [];
            foreach ($join_fields as $field) {
                $fieldName = is_array($field) ? ($field['name'] ?? null) : $field;
                $fieldColumn = is_array($field) ? ($field['column'] ?? $fieldName) : $field;
                if ($fieldName !== null) {
                    $join_update[$fieldColumn] = (string) $record->__getRawValue($fieldName);
                }
            }

            if ($join_id && $join_update) {
                [$query, $params] = $this->connector->builder->updateQuery(
                    table: $join_table,
                    set: $join_update,
                    where: ['id' => $join_id],
                    statement: true,
                    schema: $this->schema
                );
                $stmt = $this->connector->prepare($query);
                $stmt->execute($params);
            }
        }
    }

    public function executeRecordDelete(Record $record): void
    {
        if ($record->id === Model::NOID) return;

        [$query, $params] = $this->connector->builder->deleteQuery(
            table: $this->backbone->name,
            where: ['id' => $record->id],
            statement: true,
            schema: $this->schema
        );
        $stmt = $this->connector->prepare($query);
        $stmt->execute($params);

        $this->unset($record);
    }

    /**
     * "Ya insertados los registros"
     * Ejecuta el guardado de los conjuntos hijos de cada registro insertado
     * Limpia los datos preparados de cada registro insertado
     * 
     * @internal $inserting = [] 
     * @return void
     */
    public function clearInsert(): void
    {
        foreach ($this->inserting as $record) {
            $record->__saveChildSets();
            $record->__clearPrepared();
        }
        $this->inserting = [];
    }

    /**
     * Mapea condiciones especiales para filtrado de registros
     * Si se le pasa un arreglo asociativo, lo devuelve tal cual
     * Sólo hace conversión bajo ciertos tipo de datos
     * 
     * Casos:
     * if @param numeric $where, => ['id:=' => 1] |
     * if @param string $where, => ['name:=' => 'juan']
     * if @param array $where, => ['id:in' => [1,2,3]]
     * @return array, una condición asegurada como arreglo asociativo
     */
    public function prepareWhere(mixed $where = null): array
    {
        if ($where !== null && !is_array($where))
            if (is_numeric($where))
                $where = ['id:=' => intval($where)]; 
            else
                $where = ['name:=' => $where];
        elseif ($where !== null && !is_assoc($where))
            $where = ['id:in' => $where];

        return $where ?: [];
    }

    /**
     * Devuelve el primer fetch encontrado como un arreglo asociativo
     * Realiza una consulta SQL para un id o nombre de registro
     * 
     * @param string|int $id, el id o nombre del registro a buscar
     * @return array, el primer registro encontrado como arreglo asociativo
     */
    public function preparedRaw(string|int $id): array
    {
        $where = $this->prepareWhere($id);
        $builder = $this->connector->builder;

        [$select_query, $select_params] = $builder->selectQuery(
            table: $this->backbone->name,
            joins: $this->prepareJoinDescriptors(),
            where: $this->mapWhereColumns($where),
            statement: true,
            schema: $this->schema
        );

        $stmt = $this->connector->prepare($select_query);
        $stmt->execute($select_params);

        $row = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $row ? $this->mapRowColumnsToNames($row[0]) : [];
    }

    /**
     * Ejecuta un select para capturar de bd registros según el modelo y condición
     * Los registros capturados se añaden al conjunto y a un subconjunto $selecting
     *
     * @internal $selecting = subconjunto bandera de registros capturados
     * @param mixed $where, condición de filtrado
     * @param string|array $order, orden de los resultados, ['col desc', 'otra'] o 'col desc, otra'
     * @param int|null $limit, límite de registros a obtener
     * @param int|null $offset, desplazamiento para la paginación
     * @return void
     */
    public function prepareSelect(mixed $where = null, $order = '', $limit = null, $offset = null): void
    {
        // esto evita relacionar todos los elementos a un padre
        // e: $record->1n_prop->select();
        // esta acción ataría todos los registros 1n_prop al padre
        if ($this->parent_record && !$where)
            throw new OrmException("can't perform select on related recordset without where condition");

        $where = $this->mapWhereColumns($this->prepareWhere($where));
        $prepared = [];
        $builder = $this->connector->builder;

        // acepta 'col desc, otra' o ['col desc', 'otra']
        $order = array_filter(array_map('trim', is_string($order) ? explode(',', $order) : (array) $order));
        $order = array_map(function (string $item): string {
            $tokens = preg_split('/\s+/', trim($item));
            if (!$tokens) return $item;
            $prop = $this->backbone->getProperty($tokens[0]);
            $tokens[0] = $prop ? ($prop->column ?: $prop->name) : $tokens[0];
            return implode(' ', $tokens);
        }, $order);

        [$select_query, $select_params] = $builder->selectQuery(
            table: $this->backbone->name,
            joins: $this->prepareJoinDescriptors(),
            where: $where,
            order: $order,
            limit: $limit,
            offset: $offset,
            statement: true,
            schema: $this->schema
        );

        $stmt = $this->connector->prepare($select_query);
        $stmt->execute($select_params);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $prepared[] = $this->newRecord($row, false);
        }

        $this->selecting = $prepared;
    }

    /**
     * Realiza acciones finales con el subconjunto seleccionado $selecting
     * Si el conjunto es OneToMany, actualiza la relación con su padre
     * 
     * @return void
     */
    public function executeSelect(): void
    {
        $builder = $this->connector->builder;
        $prepared = $this->selecting;

        if (!$prepared) return;

        if ($this->isOneToMany()) {
            $prop = $this->parent_property;
            [$update_query, $update_params] = $builder->updateQuery(
                table: $this->backbone->name,
                set: $this->mapPreparedColumns([ $prop->target_property => $this->parent_record->id ]),
                where: [ 'id:in' => $this->ids($prepared) ],
                statement: true,
                schema: $this->schema
            );

            $stmt = $this->connector->prepare($update_query);
            $stmt->execute($update_params);

            foreach ($prepared as $record) {
                $record->__setRawValue($prop->target_property, $this->parent_record);
            }
        }
    }

    /**
     * Limpia el subconjunto $selecting
     * 
     * @internal $selecting = []
     * @return void
     */
    public function clearSelect(): void
    {
        $this->selecting = [];
    }

    /**
     * Elimina la relación ManyToMany entre este conjunto y su registro padre
     * Sólo si este conjunto tiene un padre y una relación ManyToMany
     * 
     * @return void
     */
    public function executeNmDelete(): void
    {
        $prepared = (array) $this;
        $builder = $this->connector->builder;
        $parent = $this->parent_record;
        $property = $this->parent_property;

        if (!$prepared || !$this->isManyToMany()) return;

        $where = $property->nmWhere($parent, $prepared);
        
        [$query, $params] = $builder->deleteQuery(
            table: $property->nm_table,
            where: $where,
            statement: true,
            schema: $this->schema
        );

        $stmt = $this->connector->prepare($query);
        $stmt->execute($params);
    }

    /**
     * Agrega la relación ManyToMany entre este conjunto y su registro padre
     * Sólo si este conjunto tiene un padre y una relación ManyToMany
     * 
     * @return void
     */
    public function executeNmInsert(): void
    {
        $prepared = (array) $this;
        $builder = $this->connector->builder;
        $parent = $this->parent_record;
        $property = $this->parent_property;

        if (!$prepared || !$this->isManyToMany()) return;

        $ids = array_map(fn($record) => $property->nmIds($parent, $record), $prepared);

        [$nm_query, $nm_params] = $builder->insertQuery(
            table: $property->nm_table,
            fields: [$property->nm1, $property->nm2],
            values: $ids,
            ignore: true,
            statement: true,
            schema: $this->schema
        );

        $stmt = $this->connector->prepare($nm_query);
        $stmt->execute($nm_params);
    }

    /**
     * Captura registros de las relaciones ManyToMany entre este conjunto y su registro padre
     * Sólo si este conjunto tiene un padre y una relación ManyToMany
     * Si el padre es un registro nuevo no insertado, no se puede capturar los registros
     * El conjunto es reiniciado antes de capturar los registros de la relación ManyToMany
     * 
     * @return void
     */
    public function executeNmSelect(): void
    {
        $builder = $this->connector->builder;
        $parent = $this->parent_record;
        $prop = $this->parent_property;

        if ($parent->id === Model::NOID || !$this->isManyToMany()) return;

        $joins = $this->prepareJoinDescriptors();

        array_unshift($joins, [
            'type' => 'INNER',
            'table' => $prop->nm_table,
            'fields' => [],
            'local' => ['table' => $prop->nm_table, 'column' => $prop->name],
            'foreign' => ['table' => '{{base}}', 'column' => 'id']
        ]);

        [$query_nm, $query_params] = $builder->selectQuery(
            table: $this->backbone->name,
            joins: $joins,
            where: ["{$prop->nm_table}.{$prop->target_property}" => $parent->id],
            statement: true,
            schema: $this->schema
        );

        $stmt = $this->connector->prepare($query_nm);
        $stmt->execute($query_params);

        $this->exchangeArray([]); // Limpia el conjunto

        while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $record = $this->newRecord($row, false);
        }
    }

    /**
     * @api, crea nuevos registros en bd y los añade al conjunto
     * funciona sobre conjuntos vacios o con elementos
     * 
     * $set = new RecordSet('Model');
     * $set->insert(['field' => 'value'], ['field' => 'value']);
     * $set->insert(['field' => 'value']); // el set tendrá 3 nuevos elementos
     * 
     * siendo $record un registro único y $children un conjunto relación
     * children::insert() añade un nuevo registro y lo relaciona al padre
     * $record->children->insert(['field' => 'value']);
     * 
     * @param array ...$inserts, [[$data], [$data], ...]
     * @return self
     */
    public function insert(array ...$inserts): self
    {
        $this->prepareInsert($inserts);
        $this->executeInsert();
        $this->clearInsert();
        // agrega la relación de los registros insertados
        $this->executeNmInsert();

        return $this;
    }

    /**
     * @api, captura registros de bd y los añade al conjunto
     * 
     * $set = new RecordSet('Model');
     * $set->select(1); // captura con id=1
     * $set->select('juan'); // captura con name='juan'
     * $set->select(['field' => 'value']); // captura con field='value'
     * 
     * El conjunto termina con 3 registros, si existen en bd
     * 
     * siendo $record un registro único y $children un conjunto relación
     * children::select() captura un registro y lo relaciona al padre
     * $record->children->select(['field' => 'value']);
     * 
     * @param mix $where, condición de selección
     * @param string $order, orden de los resultados
     * @param int|null $limit, límite de resultados
     * @param int|null $offset, desplazamiento de resultados
     * @return self
     */
    public function select (mixed $where = null, $order = '', $limit = null, $offset = null): self
    {
        $this->prepareSelect($where, $order, $limit, $offset);
        $this->executeSelect();
        $this->clearSelect();
        // agrega la relación de los registros seleccionados
        $this->executeNmInsert();

        return $this;
    }

    /**
     * @api, actualiza los registros del conjunto con los datos proporcionados
     * cada registro se encarga de realizar su actualización SQL
     * este metodo solo es un wrapper para todo el conjunto
     * 
     * @param array $data, datos a aplicar en los registros
     * @return self
     */
    public function update (array $data=[], bool $preventPropagation = false): self
    {
        $prepared = (array) $this;

        if ($data) {
            foreach ($prepared as $record) {
                $record->fill($data);
            }
        }

        foreach ($prepared as $record) {
            $record->save();
        }

        return $this;
    }

    public function delete (bool $preventPropagation = false): self
    {
        $prepared = (array) $this;
        
        foreach ($prepared as $record) {
            $record->delete();
        }

        return $this;
    }

    public static function bind (string $model, bool $rebuild = false, ?Schema $schema = null): RecordSet {
        // El bind sin esquema siempre fuerza main y nunca captura el esquema por defecto.
        $rs = new self($model, $schema ?? false);

        $rs
            ->connector
            ->builder
            ->bindModel(
                $rs->connector, 
                $rs->backbone,
                $rebuild,
                $schema
            );

        return $rs;
    }
}