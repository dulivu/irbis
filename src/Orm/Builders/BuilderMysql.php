<?php
namespace Irbis\Orm\Builders;

use InvalidArgumentException;
use Irbis\Common\Exceptions\OrmException;
use Irbis\Common\Interfaces\QueryInterface;
use Irbis\Orm\Backbone;
use Irbis\Orm\Connector;
use Irbis\Orm\Model\Property;
use Irbis\Orm\Model\Enums\PropertyType as Types;
use Irbis\Orm\Model\Properties\{Decimal, ManyToMany, ManyToOne};
use Irbis\Orm\Types\Schema;

class BuilderMysql implements QueryInterface {
    // ponytail: ilike depende del collation; los *_ci ya son insensibles a mayúsculas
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

    private const ID = 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
    private const REF_TYPE = 'INT UNSIGNED';

    public function __construct() {}

    public function initQueries(): array {
        $GLOBALS['DEFAULT_QUOTE'] = '`';
        return [];
    }

    public function attachSchemaQuery(Schema $schema): string|array
    {
        return '';
    }

    public function insertedIds(int $last_insert_id, int $insert_row_count): array {
        // mysql devuelve el id del primer registro insertado, contar hacia adelante
        $ids = [];
        for ($i = 0; $i < $insert_row_count; $i++) {
            $ids[] = $last_insert_id + $i;
        }
        return $ids;
    }

    /* -= DML =- */

    // values: lista de filas asociativas o posicionales, en el orden de fields
    public function insertQuery(string $table, array $fields, array $values, bool $ignore = false, bool $statement = false, ?Schema $schema = null): string|array {
        if (!$fields) throw new InvalidArgumentException("insert sin campos");
        if (!$values) throw new InvalidArgumentException("insert sin filas");

        $params = [];
        $tuples = [];
        foreach ($values as $row) {
            $row = array_is_list($row) ? $row : $this->orderRow($row, $fields);
            if (count($row) !== count($fields))
                throw new InvalidArgumentException("La cantidad de valores no coincide con la de campos");
            $tuples[] = '('.implode(', ', $this->bindAll($row, !$statement, $params)).')';
        }

        $sql = 'INSERT '.($ignore ? 'IGNORE ' : '').'INTO '.str_dot_quote($this->tableName($table, $schema))
            .' ('.$this->quoteList($fields).') VALUES '.implode(', ', $tuples);
        return $statement ? [$sql, $params] : $sql;
    }

    public function selectQuery(string $table, array $joins = [], array $fields = ['*'], array $where = [], ?array $order = null, ?int $limit = null, ?int $offset = null, bool $statement = false, ?Schema $schema = null): string|array {
        $params = [];
        $cols = $fields ? $this->quoteList($fields) : '*';
        $from = str_dot_quote($this->tableName($table, $schema));
        foreach ($joins as $join) {
            if (!empty($join['fields'])) {
                $cols .= ', '.$this->quoteList(array_map(
                    fn($field) => $join['table'].'.'.(is_array($field) ? ($field['column'] ?? $field['name'] ?? '') : $field),
                    $join['fields']
                ));
            }
            $from .= ' '.$this->compileJoin($join, $this->tableName($table, $schema), $schema);
        }
        $sql = "SELECT {$cols} FROM ".$from
            .$this->buildWhere($where, !$statement, $params)
            .$this->buildOrder($order)
            .$this->buildPaging($limit, $offset);
        return $statement ? [$sql, $params] : $sql;
    }

    public function updateQuery(string $table, array $set, array $where = [], bool $allow_without_where = false, bool $statement = false, ?Schema $schema = null): string|array {
        if (!$set) throw new InvalidArgumentException("update sin valores en set");

        $params = [];
        $assign = [];
        foreach ($set as $field => $value)
            $assign[] = str_dot_quote($field).' = '.$this->bind($value, !$statement, $params);

        $sql = 'UPDATE '.str_dot_quote($this->tableName($table, $schema)).' SET '.implode(', ', $assign)
            .$this->requireWhere($this->buildWhere($where, !$statement, $params), $allow_without_where, 'update');
        return $statement ? [$sql, $params] : $sql;
    }

    public function deleteQuery(string $table, array $where = [], bool $allow_without_where = false, bool $statement = false, ?Schema $schema = null): string|array {
        $params = [];
        $sql = 'DELETE FROM '.str_dot_quote($this->tableName($table, $schema))
            .$this->requireWhere($this->buildWhere($where, !$statement, $params), $allow_without_where, 'delete');
        return $statement ? [$sql, $params] : $sql;
    }

    /* -= DDL =- */

    private function tableName(string $name, ?Schema $schema = null): string {
        $table = str_camel_to_snake($name);
        return $schema ? $schema->alias.'.'.$table : $table;
    }

    public function bindModel(Connector $connector, Backbone $backbone, bool $rebuild = false, ?Schema $schema = null): void {
        if ($rebuild) {
            throw new \Irbis\Common\Exceptions\OrmException('Rebuild is only implemented and validated for SQLite');
        }
        if ($schema !== null && $schema->url !== null) {
            throw new \Irbis\Common\Exceptions\OrmException("MySQL schema '{$schema->alias}' must not have a URL");
        }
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
            if (!$this->tableExists($connector, $n1->target, $schema)) {
                throw new OrmException("model {$n1->target} still not binded");
            }
        }

        $model = $backbone->name;
        $table = $this->tableName($model, $schema);
        if ($this->tableExists($connector, $table, $schema)) {
            throw new OrmException("Table '".$table."' already exists; use rebuild only with SQLite");
        }
        $table_q = str_dot_quote($table);
        $parts = array_map(fn($col) => $this->columnDefinition($col), $props);

        if ($unqs) {
            $parts[] = 'UNIQUE('.implode(', ', array_map(
                fn($col) => str_quote($col->column ?: $col->name),
                $unqs
            )).')';
        }

        if ($n1s) {
            $fks = array_map(fn($col) => $this->foreignKeyFragment($table, $col, $schema), $n1s);
            $parts = array_merge($parts, $fks);
        }

        $content = implode(', ', $parts);
        $connector->exec("CREATE TABLE $table_q ($content);");

        foreach ($nms as $nm) {
            if ($this->tableExists($connector, $nm->target_model, $schema)) {
                $connector->exec($this->bindNm($table, $nm, $schema));
            }
        }
    }

    private function tableExists(Connector $connector, string $table, ?Schema $schema = null): bool {
        if (str_contains($table, '.')) {
            $table = substr($table, strrpos($table, '.') + 1);
        }
        $tableName = str_camel_to_snake($table);
        if ($schema !== null) {
            $stmt = $connector->prepare(
                "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = :schema AND TABLE_NAME = :table"
            );
            $stmt->execute([':schema' => $schema->alias, ':table' => $tableName]);
        } else {
            $stmt = $connector->prepare(
                "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table"
            );
            $stmt->execute([':table' => $tableName]);
        }
        return (bool) $stmt->fetchColumn();
    }

    public function bindNm(string $origin, ManyToMany $relation, ?Schema $schema = null): string {
        $nm1 = str_quote($relation->nm1);
        $nm2 = str_quote($relation->nm2);
        $nm = str_dot_quote($this->tableName($relation->nm_table, $schema));
        $tables = ($relation->nm1 == $relation->name) ?
            [$this->tableName($relation->target_model, $schema), $origin] :
            [$origin, $this->tableName($relation->target_model, $schema)];

        $parts = [];
        $parts[] = "$nm1 ".self::REF_TYPE.' NOT NULL';
        $parts[] = "$nm2 ".self::REF_TYPE.' NOT NULL';
        $parts[] = "PRIMARY KEY ($nm1, $nm2)";
        $parts[] = 'CONSTRAINT '.str_quote("fk_{$relation->nm_table}_{$relation->nm1}")
            ." FOREIGN KEY ($nm1) REFERENCES ".str_dot_quote($tables[0]).' ('.str_quote('id').') ON DELETE CASCADE ON UPDATE CASCADE';
        $parts[] = 'CONSTRAINT '.str_quote("fk_{$relation->nm_table}_{$relation->nm2}")
            ." FOREIGN KEY ($nm2) REFERENCES ".str_dot_quote($tables[1]).' ('.str_quote('id').') ON DELETE CASCADE ON UPDATE CASCADE';

        $content = implode(', ', $parts);
        return "CREATE TABLE IF NOT EXISTS $nm ($content);";
    }

    /* -= construcción =- */

    private function compileJoin(array $join, string $baseTable, ?Schema $schema = null): string
    {
        $type = in_array(strtoupper($join['type'] ?? ''), ['INNER', 'LEFT'], true)
            ? strtoupper($join['type'])
            : 'LEFT';
        $table = str_dot_quote($this->tableName($join['table'], $schema));
        $localTable = $join['local']['table'] === '{{base}}'
            ? $baseTable
            : $this->tableName($join['local']['table'], $schema);
        $foreignTable = $join['foreign']['table'] === '{{base}}'
            ? $baseTable
            : $this->tableName($join['foreign']['table'], $schema);
        $left = str_dot_quote($join['local']['column'], $localTable);
        $right = str_dot_quote($join['foreign']['column'], $foreignTable);
        return "{$type} JOIN {$table} ON {$left} = {$right}";
    }

    private function buildWhere(array $where, bool $inline, array &$params): string {
        $sql = $this->compileWhere($where, $inline, $params);
        return $sql === '' ? '' : " WHERE {$sql}";
    }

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
            $parts[] = str_dot_quote($tokens[0]).' '.$dir;
        }
        return ' ORDER BY '.implode(', ', $parts);
    }

    // MySQL exige LIMIT para usar OFFSET; el máximo de BIGINT UNSIGNED significa sin límite
    private function buildPaging(?int $limit, ?int $offset): string {
        if (($limit !== null && $limit < 0) || ($offset !== null && $offset < 0))
            throw new InvalidArgumentException("limit y offset no pueden ser negativos");
        if ($limit === null && $offset === null) return '';
        $sql = ' LIMIT '.($limit ?? '18446744073709551615');
        return $offset === null ? $sql : $sql.' OFFSET '.$offset;
    }

    // claves: 'campo' o 'campo:operador'; enteros: 'and'/'or' o grupo anidado
    private function compileWhere(array $where, bool $inline, array &$params): string {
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
                ? $this->compileWhere($value, $inline, $params)
                : $this->compileCondition($key, $value, $inline, $params);
            if ($part === '') continue;
            if (is_int($key)) $part = "({$part})";

            $sql .= ($sql === '' ? '' : ' '.($join ?? 'AND').' ').$part;
            $join = null;
        }

        if ($join !== null)
            throw new InvalidArgumentException("Conector '{$join}' sin condición siguiente");
        return $sql;
    }

    private function compileCondition(string $key, mixed $value, bool $inline, array &$params): string {
        [$field, $op] = array_pad(explode(':', $key, 2), 2, '');
        $col = str_dot_quote($field);
        $op = strtolower(trim($op)) ?: '=';

        // null no se compara con "= NULL", se traduce a IS NULL
        if ($value === null && in_array($op, ['=', 'is'], true)) return "{$col} IS NULL";
        if ($value === null && in_array($op, ['!=', '<>', 'is not'], true)) return "{$col} IS NOT NULL";

        if (isset(self::OPERATORS[$op]))
            return "{$col} ".self::OPERATORS[$op].' '.$this->bind($value, $inline, $params);

        if (in_array($op, ['in', 'not in'], true)) {
            if (!is_array($value)) throw new InvalidArgumentException("'{$field}:{$op}' requiere un array");
            // IN () no es SQL válido en MySQL; se traduce a una constante para mantener el mismo contrato
            if (!$value) return $op === 'in' ? '1 = 0' : '1 = 1';
            $list = $this->bindAll($value, $inline, $params);
            return "{$col} ".strtoupper($op).' ('.implode(', ', $list).')';
        }

        if (in_array($op, ['between', 'not between'], true)) {
            if (!is_array($value) || count($value) !== 2)
                throw new InvalidArgumentException("'{$field}:{$op}' requiere un array de 2 valores");
            [$from, $to] = $this->bindAll($value, $inline, $params);
            return "{$col} ".strtoupper($op)." {$from} AND {$to}";
        }

        throw new InvalidArgumentException("Operador no soportado: '{$op}'");
    }

    private function columnDefinition(Property $column): string {
        $name = $column->column ?: $column->name;
        // ':ID' es el token de Model::id; el builder aporta la definición completa
        if ($column->oSQL === ':ID') return str_quote($name).' '.self::ID;
        if ($name === '' || $name === 'id')
            throw new InvalidArgumentException("Nombre de columna inválido o reservado: '{$name}'");

        $sql = str_quote($name).' '.$this->sqlType($column);
        if ($column->required) $sql .= ' NOT NULL';
        // TODO: no se está validando el valor de oSQL
        if ($column->oSQL) $sql .= ' '.$column->oSQL;
        return $sql;
    }

    private function sqlType(Property $column): string {
        if ($column instanceof Decimal) return "DECIMAL({$column->precision}, {$column->scale})";

        $type = $column->getType();

        return match ($type) {
            Types::INTEGER => 'INT',
            Types::BOOLEAN => 'TINYINT(1)',
            Types::DOUBLE => 'DOUBLE',
            Types::VARCHAR => "VARCHAR({$column->length})",
            Types::TEXT, Types::ENUM => 'TEXT',
            Types::JSON => 'JSON',
            Types::DATE => 'DATE',
            Types::DATETIME => 'DATETIME',
            Types::TIME => 'TIME',
            Types::BLOB => 'BLOB',
            default => throw new InvalidArgumentException("Tipo '{$type->value}' no soportado en MySQL"),
        };
    }

    // ponytail: el nombre fk_{tabla}_{columna} no se trunca; MySQL rechaza identificadores de más de 64 caracteres
    private function foreignKeyFragment(string $table, ManyToOne $column, ?Schema $schema = null): string {
        $name = $column->column ?: $column->name;
        $target = $this->tableName($column->target ?? '', $schema);
        $tableBase = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
        return 'CONSTRAINT '.str_quote("fk_{$tableBase}_{$name}")
            .' FOREIGN KEY ('.str_quote($name).') REFERENCES '.str_dot_quote($target).' ('.str_quote('id').')'
            .' ON DELETE '.$this->action($column->ondelete).' ON UPDATE '.$this->action($column->onupdate);
    }

    private function action(string $action): string {
        $action = strtoupper(preg_replace('/\s+/', ' ', trim($action)));
        if (!in_array($action, ['CASCADE', 'SET NULL', 'RESTRICT', 'NO ACTION'], true))
            throw new InvalidArgumentException("Acción de FK no válida: '{$action}'");
        return $action;
    }

    /* -= valores y identificadores =- */

    private function bind(mixed $value, bool $inline, array &$params): string {
        if (is_array($value))
            throw new InvalidArgumentException("Valor array no permitido aquí; usa :in o :between");
        if (is_bool($value)) $value = (int) $value;
        if ($inline) return $this->literal($value);

        $params[] = $value;
        return '?';
    }

    private function bindAll(array $values, bool $inline, array &$params): array {
        $out = [];
        foreach ($values as $value) $out[] = $this->bind($value, $inline, $params);
        return $out;
    }

    private function literal(mixed $value): string {
        if ($value === null) return 'NULL';
        if (is_bool($value)) return $value ? '1' : '0';
        if (is_int($value)) return (string) $value;
        if (is_float($value) && is_finite($value)) return var_export($value, true);
        if (is_string($value) && !str_contains($value, "\0")) return Connector::instance()->quote($value);
        throw new InvalidArgumentException("Valor no representable como literal SQL");
    }

    private function quoteList(array $names): string {
        return implode(', ', array_map(fn($name) => str_dot_quote($name), $names));
    }

    // fila asociativa -> posicional en el orden de los campos
    private function orderRow(array $row, array $fields): array {
        if (array_diff($fields, array_keys($row)) || array_diff(array_keys($row), $fields))
            throw new InvalidArgumentException("Las claves de la fila no coinciden con los campos");
        return array_map(fn($field) => $row[$field], $fields);
    }
}
