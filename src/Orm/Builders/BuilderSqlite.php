<?php
namespace Irbis\Orm\Builders;
use InvalidArgumentException;
use PDO;
use Irbis\Common\Exceptions\OrmException;
use Irbis\Orm\Backbone;
use Irbis\Orm\Connector;
use Irbis\Common\Interfaces\QueryInterface;
use Irbis\Orm\Record;
use Irbis\Orm\Model\Property;
use Irbis\Orm\Model\Enums\PropertyType as Types;
use Irbis\Orm\Model\Properties\{Decimal, ManyToMany, OneToMany, ManyToOne};


class BuilderSqlite implements QueryInterface
{
    // SQLite no tiene ILIKE; LIKE es case-insensitive solo para ASCII
    private const OPERATORS = [
        '='         => '=',
        '!='        => '!=',
        '<>'        => '<>',
        '>'         => '>',
        '>='        => '>=',
        '<'         => '<',
        '<='        => '<=',
        'like'      => 'LIKE',
        'not like'  => 'NOT LIKE',
        'ilike'     => 'LIKE',
        'not ilike' => 'NOT LIKE',
        'is'        => 'IS',
        'is not'    => 'IS NOT',
    ];

    private const ID = 'INTEGER PRIMARY KEY AUTOINCREMENT';
    private string $model = ''; // nombre del modelo actual
    private string $table = ''; // nombre de la tabla actual
    private array $joins = []; // joins actuales
    private bool $statement = false; // modo de ejecución: true = prepared statement, false = query directa

    public function initQueries(): array
    {
        $GLOBALS['DEFAULT_QUOTE'] = '"';
        return ["PRAGMA foreign_keys = ON;"];
    }

    public function insertedIds(int $last_insert_id, int $insert_row_count): array
    {
        // sqlite devuelve el id del último registro insertado, contar hacia atras
        $ids = [];
        for ($i = $insert_row_count - 1; $i >= 0; $i--) {
            $ids[] = $last_insert_id - $i;
        }
        return $ids;
    }

    public function reset(): void
    {
        $this->model = '';
        $this->table = '';
        $this->joins = [];
        $this->statement = false;
    }

    // DML: "tabla"."campo"; '*' sin comillas
    private function quoteId(string $name): string {
        return implode('.', array_map(
            fn($part) => $part === '*' ? '*' : str_quote($part),
            explode('.', $name)
        ));
    }

    /* -= DML =- */

    public function selectNmQuery(Record $parent, Property $relation): string
    {
        $query = "SELECT \"{$relation->target_table}\".* 
            FROM \"{$relation->target_table}\"
            INNER JOIN \"{$relation->nm_table}\" 
                ON \"{$relation->nm_table}\".\"{$relation->name}\" = \"{$relation->target_table}\".\"id\"
            WHERE \"{$relation->nm_table}\".\"{$relation->target_property}\" = {$parent->id};";
        
        return $query;
    }

    // values: lista de filas asociativas o posicionales, en el orden de fields
    public function insertQuery(
        string $table, 
        array $fields, 
        array $values, 
        bool $ignore = false, 
        bool $statement = false
    ): string|array 
    {
        if (!$fields) throw new InvalidArgumentException("insert sin campos");
        if (!$values) throw new InvalidArgumentException("insert sin filas");

        $this->model = $table;
        $this->table = str_camel_to_snake($table);
        $this->statement = $statement;

        $params = [];
        $tuples = [];

        foreach ($values as $row) {
            $row = array_is_list($row) ? $row : $this->orderRow($row, $fields);
            if (count($row) !== count($fields))
                throw new InvalidArgumentException("La cantidad de valores no coincide con la de campos");
            $tuples[] = '('.implode(', ', $this->bindAll($row, $params)).')';
        }

        $fields = implode(', ', array_map('str_quote', $fields));

        $sql = 'INSERT '.($ignore ? 'OR IGNORE ' : '').'INTO '.str_quote($this->table)
            .' ('.$fields.') VALUES '.implode(', ', $tuples);

        $this->reset();
        return $statement ? [$sql, $params] : $sql;
    }

    public function selectQuery(
        string $table, 
        array $joins=[], 
        array $fields = [], 
        array $where = [], 
        ?array $order = null, 
        ?int $limit = null, 
        ?int $offset = null, 
        bool $statement = false
    ): string|array
    {
        $this->model = $table;
        $this->table = str_camel_to_snake($table);
        $this->joins = $joins;
        $this->statement = $statement;

        $params = [];
        $from = str_quote($this->table);

        if (!$fields) {
            $cols = str_dot_quote('*', $this->table);
        } else {
            $cols = implode(', ', 
                array_map(
                    fn($name) => str_dot_quote($name, $this->table),
                    $fields
                )
            );
        }

        if ($joins) {
            $base = str_quote($this->table);
            foreach ($joins as $join) {
                if (isset($join['fields'])) {
                    $cols .= ", " . implode(', ', array_map(
                        fn($field) => str_dot_quote($field, $join['table']),
                        $join['fields']
                    ));
                }

                $from .= " " . str_replace('{{table}}', $this->table, $join['query']);
            }
        }

        $sql = "SELECT {$cols} FROM {$from}"
            .$this->buildWhere($where, $params)
            .$this->buildOrder($order)
            .$this->buildPaging($limit, $offset);

        $this->reset();
        return $statement ? [$sql, $params] : $sql;
    }

    public function updateQuery(
        string $table, 
        array $set, 
        array $where = [], 
        bool $allow_without_where = false, 
        bool $statement = false
    ): string|array
    {
        if (!$set) throw new InvalidArgumentException("update sin valores en set");

        $this->model = $table;
        $this->table = str_camel_to_snake($table);
        $this->statement = $statement;

        $params = [];
        $assign = [];
        foreach ($set as $field => $value)
            $assign[] = str_quote($field).' = '.$this->bind($value, $params);

        $sql = 'UPDATE '.str_quote($this->table).' SET '.implode(', ', $assign)
            .$this->requireWhere($this->buildWhere($where, $params), $allow_without_where, 'update');

        $this->reset();
        return $statement ? [$sql, $params] : $sql;
    }

    public function deleteQuery(
        string $table, 
        array $where = [], 
        bool $allow_without_where = false, 
        bool $statement = false
    ): string|array
    {
        $this->model = $table;
        $this->table = str_camel_to_snake($table);
        $this->statement = $statement;

        $params = [];
        $sql = 'DELETE FROM '.str_quote($this->table)
            .$this->requireWhere($this->buildWhere($where, $params), $allow_without_where, 'delete');

        $this->reset();
        return $statement ? [$sql, $params] : $sql;
    }

    /* -= DDL =- */

    public function bindModel(Connector $connector, Backbone $backbone): void
    {
        $properties = $backbone->getProperties();
        $props = []; $unqs = []; $n1s = []; $nms = [];

        foreach ($properties as $prop) {
            if ($prop->storable) {
                $props[] = $prop;
                if ($prop->unique) {
                    $unqs[] = $prop;
                }
            }

            if ($prop instanceof ManyToOne) {
                $n1s[] = $prop; // para foreign_keys
            }

            if ($prop instanceof ManyToMany) {
                $nms[] = $prop; // para nm_tables
            }
        }

        foreach ($n1s as $n1) {
            if (!$this->tableExists($connector, $n1->target)) {
                throw new OrmException("model {$n1->target} still not binded");
            }
        }

        $model = $backbone->name;
        $table = str_camel_to_snake($model);
        $parts = array_map(fn($col) => $this->columnDefinition($col), $props);

        if ($unqs) {
            $unqs = array_map(fn($col) => str_quote($col->name), $unqs);
            $parts[] = 'UNIQUE('.implode(', ', $unqs).')';
        }

        if ($n1s) {
            $fks = array_map(fn($col) => $this->foreignKeyFragment($table, $col), $n1s);
            $parts = array_merge($parts, $fks);
        }

        $content = implode(', ', $parts);
        $query = "CREATE TABLE IF NOT EXISTS ".str_quote($table)." ($content);";
        $connector->exec($query);

        foreach ($nms as $nm) {
            $origin_exists = $this->tableExists($connector, $nm->target_table);
            if ($origin_exists) {
                $query = $this->bindNm($table, $nm);
                $connector->exec($query);
            }
        }
    }

    private function tableExists(Connector $connector, string $table): bool
    {
        $table = str_camel_to_snake($table);
        $query = "SELECT name FROM sqlite_master WHERE type='table' AND name=:table";
        $stmt = $connector->prepare($query);
        $stmt->execute([':table' => $table]);
        return (bool) $stmt->fetchColumn();
    }

    private function columnDefinition(Property $column): string
    {
        $name = $column->column ?: $column->name;
        // ':ID' es el token de Model::id; el builder aporta la definición completa
        if ($column->oSQL === ':ID') return str_quote($name).' '.self::ID;

        $sql = str_quote($name).' '.$this->sqlType($column);
        if ($column->required) $sql .= ' NOT NULL';
        // TODO: no se está validando el valor de oSQL
        if ($column->oSQL) $sql .= ' '.$column->oSQL;
        return $sql;
    }

    private function sqlType(Property $column): string
    {
        if ($column instanceof Decimal) return "NUMERIC({$column->precision}, {$column->scale})";

        $type = $column->getType();

        return match ($type) {
            Types::INTEGER, Types::BOOLEAN => 'INTEGER',
            Types::DOUBLE => 'REAL',
            Types::VARCHAR => "VARCHAR({$column->length})",
            Types::TEXT, Types::JSON, Types::ENUM => 'TEXT',
            Types::DATE => 'DATE',
            Types::DATETIME => 'DATETIME',
            Types::TIME => 'TIME',
            Types::BLOB => 'BLOB',
            default => throw new InvalidArgumentException("Tipo '{$type->value}' no soportado en SQLite"),
        };
    }

    private function foreignKeyFragment(string $table, Property $column): string
    {
        $name = $column->name;
        $target = str_camel_to_snake($column->target ?? '');
        $on_delete = $column->ondelete;
        $on_update = $column->onupdate;
        $id_string = str_quote('id');

        return 'CONSTRAINT '.str_quote("fk_{$table}_{$name}")
            .' FOREIGN KEY ('.str_quote($name).') REFERENCES '.str_quote($target)." ($id_string)"
            .' ON DELETE '.$this->action($on_delete).' ON UPDATE '.$this->action($on_update);
    }

    // valida la acción del fk
    private function action(string $action): string {
        $action = strtoupper(preg_replace('/\s+/', ' ', trim($action)));
        if (!in_array($action, ['CASCADE', 'SET NULL', 'RESTRICT', 'NO ACTION'], true))
            throw new InvalidArgumentException("Acción de FK no válida: '{$action}'");
        return $action;
    }

    private function bindNm(string $origin, ManyToMany $relation): string {
        $nm1 = str_quote($relation->nm1);
        $nm2 = str_quote($relation->nm2);
        $nm = str_quote($relation->nm_table);
        $tables = ($relation->nm1 == $relation->name) ?
            [$relation->target_table, $origin]: 
            [$origin, $relation->target_table];

        $parts = [];
        $parts[] = "$nm1 INTEGER NOT NULL";
        $parts[] = "$nm2 INTEGER NOT NULL";
        $parts[] = "PRIMARY KEY ($nm1, $nm2)";
        $parts[] = "CONSTRAINT fk_{$relation->nm_table}_{$relation->nm1} "
            ."FOREIGN KEY ($nm1) REFERENCES \"{$tables[0]}\" (\"id\") "
            ."ON DELETE CASCADE ON UPDATE CASCADE";
        $parts[] = "CONSTRAINT fk_{$relation->nm_table}_{$relation->nm2} "
            ."FOREIGN KEY ($nm2) REFERENCES \"{$tables[1]}\" (\"id\") "
            ."ON DELETE CASCADE ON UPDATE CASCADE";

        $content = implode(', ', $parts);
        return "CREATE TABLE IF NOT EXISTS $nm ($content);";
    }

    /* -= construcción =- */

    // update/delete sin where solo si se pidió explícitamente
    private function requireWhere(string $where, bool $allow_without_where, string $verb): string {
        if ($where === '' && !$allow_without_where)
            throw new InvalidArgumentException("{$verb} sin where: pasa where o \$allow_without_where = true");
        return $where;
    }

    // ['campo', 'otro DESC']
    private function buildOrder(?array $orderby): string {
        if (!$orderby) return '';
        $parts = [];
        foreach ($orderby as $item) {
            $tokens = preg_split('/\s+/', trim($item));
            if ($tokens[0] === '' || count($tokens) > 2)
                throw new InvalidArgumentException("orderby inválido: '{$item}'");
            $dir = strtoupper($tokens[1] ?? 'ASC');
            if (!in_array($dir, ['ASC', 'DESC'], true))
                throw new InvalidArgumentException("Dirección inválida en orderby: '{$dir}'");
            $parts[] = str_dot_quote($tokens[0], $this->table).' '.$dir;
        }
        return ' ORDER BY '.implode(', ', $parts);
    }

    // SQLite exige LIMIT para usar OFFSET; -1 significa sin límite
    private function buildPaging(?int $limit, ?int $offset): string {
        if (($limit !== null && $limit < 0) || ($offset !== null && $offset < 0))
            throw new InvalidArgumentException("limit y offset no pueden ser negativos");
        if ($limit === null && $offset === null) return '';
        $sql = ' LIMIT '.($limit ?? -1);
        return $offset === null ? $sql : $sql.' OFFSET '.$offset;
    }

    private function buildWhere(array $where, array &$params): string {
        $sql = $this->compileWhere($where, $params);
        return $sql === '' ? '' : " WHERE {$sql}";
    }

    // claves: 'campo' o 'campo:operador'; enteros: 'and'/'or' o grupo anidado
    private function compileWhere(array $where, array &$params): string {
        $sql = '';
        $join = null;
        foreach ($where as $key => $value) {
            if (is_int($key) && !is_array($value)) {
                $op = strtoupper((string) $value);
                if (!in_array($op, ['AND', 'OR'], true) || $sql === '' || $join !== null)
                    throw new InvalidArgumentException("Conector inválido en where: '{$value}'");
                $join = $op;
                continue;
            }

            $part = is_int($key)
                ? $this->compileWhere($value, $params)
                : $this->compileCondition($key, $value, $params);
            if ($part === '') continue;
            if (is_int($key)) $part = "({$part})";

            $sql .= ($sql === '' ? '' : ' '.($join ?? 'AND').' ').$part;
            $join = null;
        }

        if ($join !== null)
            throw new InvalidArgumentException("Conector '{$join}' sin condición siguiente");
        return $sql;
    }

    private function compileCondition(string $key, mixed $value, array &$params): string {
        [$field, $op] = array_pad(explode(':', $key, 2), 2, '');

        // Determina la tabla a la que pertenece el campo, considerando los joins
        $table = $this->table;
        foreach ($this->joins as $join) {
            if (in_array($field, $join['fields'] ?? []))
                $table = $join['table'];
        }

        $col = str_dot_quote($field, $table);
        $op = strtolower(trim($op)) ?: '=';

        // null no se compara con "= NULL", se traduce a IS NULL
        if ($value === null && in_array($op, ['=', 'is'], true)) return "{$col} IS NULL";
        if ($value === null && in_array($op, ['!=', '<>', 'is not'], true)) return "{$col} IS NOT NULL";

        if (isset(self::OPERATORS[$op]))
            return "{$col} ".self::OPERATORS[$op].' '.$this->bind($value, $params);

        if (in_array($op, ['in', 'not in'], true)) {
            if (!is_array($value)) throw new InvalidArgumentException("'{$field}:{$op}' requiere un array");
            // IN () no es SQL válido en MySQL; se traduce a una constante para mantener el mismo contrato
            if (!$value) return $op === 'in' ? '1 = 0' : '1 = 1';
            $list = $this->bindAll($value, $params);
            return "{$col} ".strtoupper($op).' ('.implode(', ', $list).')';
        }

        if (in_array($op, ['between', 'not between'], true)) {
            if (!is_array($value) || count($value) !== 2)
                throw new InvalidArgumentException("'{$field}:{$op}' requiere un array de 2 valores");
            [$from, $to] = $this->bindAll($value, $params);
            return "{$col} ".strtoupper($op)." {$from} AND {$to}";
        }

        throw new InvalidArgumentException("Operador no soportado: '{$op}'");
    }

    /* -= valores e identificadores =- */

    private function bind(mixed $value, array &$params): string {
        if (is_array($value))
            throw new InvalidArgumentException("Valor array no permitido aquí; usa :in o :between");
        if (is_bool($value)) $value = (int) $value;
        if (!$this->statement) return $this->literal($value);

        $params[] = $value;
        return '?';
    }

    private function bindAll(array $values, array &$params): array {
        $out = [];
        foreach ($values as $value) $out[] = $this->bind($value, $params);
        return $out;
    }

    // fila asociativa -> posicional en el orden de los campos
    private function orderRow(array $row, array $fields): array {
        if (array_diff($fields, array_keys($row)) || array_diff(array_keys($row), $fields))
            throw new InvalidArgumentException("Las claves de la fila no coinciden con los campos");
        return array_map(fn($field) => $row[$field], $fields);
    }

    // convierte una variable en un literal SQL seguro
    private function literal(mixed $value): string {
        $connector = Connector::instance();

        if ($value === null) return 'NULL';
        if (is_bool($value)) return $value ? '1' : '0';
        if (is_int($value)) return (string) $value;
        if (is_float($value) && is_finite($value)) return var_export($value, true);
        if (is_string($value) && !str_contains($value, "\0")) return $connector->quote($value);
        throw new InvalidArgumentException("Valor no representable como literal SQL");
    }
}
