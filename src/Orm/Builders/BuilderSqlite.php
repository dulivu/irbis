<?php
namespace Irbis\Orm\Builders;
use InvalidArgumentException;
use RuntimeException;
use PDO;
use Irbis\Common\Exceptions\OrmException;
use Irbis\Orm\Backbone;
use Irbis\Orm\Connector;
use Irbis\Common\Interfaces\QueryInterface;
use Irbis\Orm\Model\Property;
use Irbis\Orm\Model\Enums\PropertyType as Types;
use Irbis\Orm\Model\Properties\{Decimal, ManyToMany, ManyToOne};
use Irbis\Orm\Types\Schema;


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
    private string $table = ''; // nombre de la tabla actual
    private array $joins = []; // joins actuales
    private bool $statement = false; // modo de ejecución: true = prepared statement, false = query directa
    private ?Schema $schema = null;

    public function initQueries(): array
    {
        $GLOBALS['DEFAULT_QUOTE'] = '"';
        return ["PRAGMA foreign_keys = ON;"];
    }

    public function attachSchemaQuery(Schema $schema): string|array
    {
        return [
            'ATTACH DATABASE ? AS '.str_quote($schema->alias),
            [$schema->url]
        ];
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

    /* -= DML =- */

    // values: lista de filas asociativas o posicionales, en el orden de fields
    public function insertQuery(
        string $table, 
        array $fields, 
        array $values, 
        bool $ignore = false, 
        bool $statement = false,
        ?Schema $schema = null
    ): string|array 
    {
        $this->table = str_camel_to_snake($table);
        $this->schema = $schema;
        $this->joins = [];
        $this->statement = $statement;
        if (!$fields) throw new InvalidArgumentException("insert sin campos");
        if (!$values) throw new InvalidArgumentException("insert sin filas");

        $params = [];
        $tuples = [];

        foreach ($values as $row) {
            $row = array_is_list($row) ? $row : $this->orderRow($row, $fields);
            if (count($row) !== count($fields))
                throw new InvalidArgumentException("La cantidad de valores no coincide con la de campos");
            $tuples[] = '('.implode(', ', $this->bindAll($row, $params)).')';
        }

        $fields = implode(', ', array_map('str_quote', $fields));

        $sql = 'INSERT '.($ignore ? 'OR IGNORE ' : '').'INTO '.$this->qualifiedTable($this->table)
            .' ('.$fields.') VALUES '.implode(', ', $tuples);

        return $statement ? [$sql, $params] : $sql;
    }

    public function selectQuery(
        string $table, 
        array $joins=[], 
        array $fields = ['*'], 
        array $where = [], 
        ?array $order = null, 
        ?int $limit = null, 
        ?int $offset = null, 
        bool $statement = false,
        ?Schema $schema = null
    ): string|array
    {
        $this->table = str_camel_to_snake($table);
        $this->schema = $schema;
        $this->joins = $joins;
        $this->statement = $statement;

        $params = [];
        $from = $this->qualifiedTable($this->table);

        if (!$fields) {
            $cols = $this->columnReference('*', $this->table);
        } else {
            $cols = implode(', ', 
                array_map(
                    fn($name) => $this->columnReference($name, $this->table),
                    $fields
                )
            );
        }

        if ($joins) {
            foreach ($joins as $join) {
                if (!empty($join['fields'])) {
                    $cols .= ", " . implode(', ', array_map(
                        fn($field) => str_dot_quote(
                            is_array($field) ? ($field['column'] ?? $field['name'] ?? '') : $field,
                            $this->schema ? $this->schema->alias.'.'.$join['table'] : $join['table']
                        ),
                        $join['fields']
                    ));
                }
                $from .= ' '.$this->compileJoin($join);
            }
        }

        $sql = "SELECT {$cols} FROM {$from}"
            .$this->buildWhere($where, $params)
            .$this->buildOrder($order)
            .$this->buildPaging($limit, $offset);

        return $statement ? [$sql, $params] : $sql;
    }

    public function updateQuery(
        string $table, 
        array $set, 
        array $where = [], 
        bool $allow_without_where = false, 
        bool $statement = false,
        ?Schema $schema = null
    ): string|array
    {
        $this->table = str_camel_to_snake($table);
        $this->schema = $schema;
        $this->joins = [];
        $this->statement = $statement;
        if (!$set) throw new InvalidArgumentException("update sin valores en set");

        $params = [];
        $assign = [];
        foreach ($set as $field => $value)
            $assign[] = str_quote($field).' = '.$this->bind($value, $params);

        $sql = 'UPDATE '.$this->qualifiedTable($this->table).' SET '.implode(', ', $assign)
            .$this->requireWhere($this->buildWhere($where, $params), $allow_without_where, 'update');

        return $statement ? [$sql, $params] : $sql;
    }

    public function deleteQuery(
        string $table, 
        array $where = [], 
        bool $allow_without_where = false, 
        bool $statement = false,
        ?Schema $schema = null
    ): string|array
    {
        $this->table = str_camel_to_snake($table);
        $this->schema = $schema;
        $this->joins = [];
        $this->statement = $statement;

        $params = [];
        $sql = 'DELETE FROM '.$this->qualifiedTable($this->table)
            .$this->requireWhere($this->buildWhere($where, $params), $allow_without_where, 'delete');

        return $statement ? [$sql, $params] : $sql;
    }

    /* -= DDL =- */

    public function bindModel(Connector $connector, Backbone $backbone, bool $rebuild = false, ?Schema $schema = null): void
    {
        if ($schema !== null) {
            $schema->attach($connector);
            if ($schema->url === null || $schema->url === '') {
                throw new OrmException("SQLite schema '{$schema->alias}' requires a URL");
            }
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
        $table = str_camel_to_snake($model);
        $qualifiedTable = $schema
            ? str_dot_quote($table, $schema->alias)
            : str_quote($table);
        $parts = array_map(fn($col) => $this->columnDefinition($col), $props);

        if ($unqs) {
            $uniqueColumns = array_map(
                fn(Property $col) => str_quote($col->column ?: $col->name),
                $unqs
            );
            $parts[] = 'UNIQUE('.implode(', ', $uniqueColumns).')';
        }

        if ($n1s) {
            $fks = array_map(fn($col) => $this->foreignKeyFragment($table, $col), $n1s);
            $parts = array_merge($parts, $fks);
        }

        $content = implode(', ', $parts);
        $tableExists = $this->tableExists($connector, $table, $schema);

        if (!$rebuild) {
            if ($tableExists) {
                throw new OrmException("Table '".str_camel_to_snake($model)."' already exists; use bind --rebuild to migrate it");
            }
            $this->withSqliteTransaction($connector, function () use ($connector, $table, $qualifiedTable, $content, $nms, $schema) {
                $connector->exec("CREATE TABLE {$qualifiedTable} ($content);");
                foreach ($nms as $nm) {
                    if ($this->tableExists($connector, $nm->target_table, $schema)) {
                        $connector->exec($this->bindNm($table, $nm, $schema));
                    }
                }
            });
            return;
        }

        if (!$tableExists) {
            throw new OrmException("Cannot rebuild table '".str_camel_to_snake($model)."': the table does not exist");
        }

        $this->rebuildTable($connector, $backbone, $table, $props, $unqs, $n1s, $nms, $content, $schema);
    }

    private function rebuildTable(
        Connector $connector,
        Backbone $backbone,
        string $table,
        array $props,
        array $unqs,
        array $n1s,
        array $nms,
        string $content,
        ?Schema $schema
    ): void {
        $foreignKeys = (int) $connector->query('PRAGMA foreign_keys')->fetchColumn();
        if ($connector->inTransaction()) {
            throw new RuntimeException('SQLite rebuild cannot start while an active transaction is open');
        }
        $connector->exec('PRAGMA foreign_keys = OFF');

        $snapshot = '__irbis_snapshot_'.$table;
        $qTable = $schema
            ? str_dot_quote($table, $schema->alias)
            : str_quote($table);
        $qSnapshot = str_quote($snapshot);

        try {
            // Elimina cualquier snapshot residual de una ejecución anterior.
            $connector->exec("DROP TABLE IF EXISTS {$qSnapshot}");
            $connector->beginTransaction();
            $connector->exec("CREATE TEMP TABLE {$qSnapshot} AS SELECT * FROM {$qTable}");

            // Validar desde el snapshot mantiene una lectura coherente con los datos
            // que se van a copiar y evita observar cambios entre prevalidación y DDL.
            $oldInfo = $this->tableColumns($connector, $snapshot, null);
            $oldNames = array_keys($oldInfo);
            $desiredNames = [];
            foreach ($props as $prop) {
                $desiredNames[$prop->column ?: $prop->name] = $prop;
            }

            $rowCount = (int) $connector->query(
                'SELECT COUNT(*) FROM '.str_quote($snapshot)
            )->fetchColumn();

            foreach ($desiredNames as $name => $prop) {
                if (!isset($oldInfo[$name]) && $prop->required && $rowCount > 0) {
                    throw new RuntimeException(
                        "Cannot rebuild '{$table}': required new column '{$name}' has existing rows"
                    );
                }
            }

            $this->validateExistingConstraints(
                $connector,
                $snapshot,
                $oldNames,
                $desiredNames,
                $unqs,
                $n1s,
                $rowCount,
                $schema
            );

            $connector->exec("DROP TABLE {$qTable}");
            $connector->exec("CREATE TABLE {$qTable} ({$content})");

            $common = array_values(array_filter(
                array_keys($desiredNames),
                fn(string $name) => isset($oldInfo[$name])
            ));
            if ($common) {
                $quotedCommon = implode(', ', array_map('str_quote', $common));
                $connector->exec(
                    "INSERT INTO {$qTable} ({$quotedCommon}) "
                    ."SELECT {$quotedCommon} FROM {$qSnapshot}"
                );
            }

            foreach ($nms as $nm) {
                if ($this->tableExists($connector, $nm->target_table, $schema)) {
                    $connector->exec($this->bindNm($table, $nm, $schema));
                }
            }

            // El snapshot ya no se necesita antes de cerrar la transacción.
            $connector->exec("DROP TABLE {$qSnapshot}");

            $foreignCheck = $schema
                ? 'PRAGMA '.str_quote($schema->alias).'.foreign_key_check'
                : 'PRAGMA foreign_key_check';
            $violations = $connector->query($foreignCheck)->fetchAll(PDO::FETCH_ASSOC);
            if ($violations) {
                $first = $violations[0];
                throw new RuntimeException(
                    "Foreign key violation after rebuild: table '{$first['table']}', rowid {$first['rowid']}, "
                    ."foreign key '{$first['fkid']}'"
                );
            }

            $connector->commit();
        } catch (\Throwable $e) {
            try {
                if ($connector->inTransaction()) {
                    $connector->rollBack();
                }
            } finally {
                try {
                    $connector->exec("DROP TABLE IF EXISTS {$qSnapshot}");
                } finally {
                    $connector->exec('PRAGMA foreign_keys = '.($foreignKeys ? 'ON' : 'OFF'));
                }
            }
            throw $e;
        }

        $connector->exec('PRAGMA foreign_keys = '.($foreignKeys ? 'ON' : 'OFF'));
    }

    private function validateExistingConstraints(
        Connector $connector,
        string $table,
        array $oldNames,
        array $desiredNames,
        array $unqs,
        array $n1s,
        int $rowCount,
        ?Schema $schema = null
    ): void {
        if ($rowCount === 0) return;

        foreach ($desiredNames as $name => $prop) {
            if (!in_array($name, $oldNames, true)) continue;

            if ($prop->required) {
                $count = (int) $connector->query(
                    'SELECT COUNT(*) FROM '.str_quote($table).' WHERE '.str_quote($name).' IS NULL'
                )->fetchColumn();
                if ($count > 0) {
                    throw new RuntimeException(
                        "Cannot rebuild '{$table}': existing NULL values in required column '{$name}'"
                    );
                }
            }

            $values = $connector->query(
                'SELECT '.str_quote($name).' AS value FROM '.str_quote($table).' '
                .'WHERE '.str_quote($name).' IS NOT NULL'
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($values as $value) {
                if (!$this->sqliteValueCompatible($this->sqlType($prop), $value)) {
                    throw new RuntimeException(
                        "Cannot rebuild '{$table}': incompatible existing type in column '{$name}' "
                        ."for declared SQLite type '".$this->sqlType($prop)."'"
                    );
                }
            }
        }

        $uniqueCommon = array_values(array_filter(
            array_map(fn(Property $prop) => $prop->column ?: $prop->name, $unqs),
            fn(string $name) => in_array($name, $oldNames, true)
        ));
        if (count($uniqueCommon) === count($unqs) && $uniqueCommon) {
            $fields = implode(', ', array_map('str_quote', $uniqueCommon));
            $notNull = implode(' AND ', array_map(
                fn(string $name) => str_quote($name).' IS NOT NULL',
                $uniqueCommon
            ));
            $duplicate = $connector->query(
                'SELECT 1 FROM '.str_quote($table).' '
                .'WHERE '.$notNull.' GROUP BY '.$fields.' HAVING COUNT(*) > 1 LIMIT 1'
            )->fetchColumn();
            if ($duplicate !== false) {
                throw new RuntimeException(
                    "Cannot rebuild '{$table}': existing rows violate UNIQUE(".implode(', ', $uniqueCommon).")"
                );
            }
        }

        foreach ($n1s as $n1) {
            $name = $n1->column ?: $n1->name;
            if (!in_array($name, $oldNames, true)) continue;
            $target = str_camel_to_snake($n1->target);
            $qualifiedTarget = $schema
                ? str_dot_quote($target, $schema->alias)
                : str_quote($target);
            $orphan = $connector->query(
                'SELECT '.str_quote($name).' FROM '.str_quote($table)
                .' WHERE '.str_quote($name).' IS NOT NULL '
                .'AND '.str_quote($name).' NOT IN (SELECT "id" FROM '.$qualifiedTarget.') LIMIT 1'
            )->fetchColumn();
            if ($orphan !== false) {
                throw new RuntimeException(
                    "Cannot rebuild '{$table}': orphan foreign key value '{$orphan}' in column '{$name}'"
                );
            }
        }
    }

    private function sqliteValueCompatible(string $declaredType, mixed $value): bool
    {
        if ($value === null) return true;
        $type = strtoupper(trim(preg_replace('/\(.*\)$/', '', $declaredType)));

        if (str_starts_with($type, 'INTEGER') || str_starts_with($type, 'BOOLEAN')) {
            return is_int($value) || (is_string($value) && preg_match('/^[+-]?\d+$/', $value));
        }
        if (str_starts_with($type, 'REAL') || str_starts_with($type, 'NUMERIC')) {
            return is_int($value) || is_float($value)
                || (is_string($value) && is_numeric($value));
        }
        if (str_starts_with($type, 'BLOB')) {
            return true;
        }
        // SQLite TEXT-affinity columns accept scalar text representations; reject binary blobs.
        return is_string($value) || is_int($value) || is_float($value);
    }

    private function tableColumns(Connector $connector, string $table, ?Schema $schema = null): array
    {
        $safeTable = str_replace('"', '""', $table);
        $pragma = $schema
            ? 'PRAGMA '.str_quote($schema->alias).'.table_info('.str_quote($safeTable).')'
            : 'PRAGMA table_info('.str_quote($safeTable).')';
        $rows = $connector->query($pragma)->fetchAll(PDO::FETCH_ASSOC);
        $columns = [];
        foreach ($rows as $row) {
            $columns[$row['name']] = $row;
        }
        return $columns;
    }

    private function withSqliteTransaction(Connector $connector, callable $operation): void
    {
        if ($connector->inTransaction()) {
            $savepoint = 'irbis_bind_'.bin2hex(random_bytes(6));
            $connector->withSavepoint($savepoint, $operation);
            return;
        }

        $connector->beginTransaction();
        try {
            $operation();
            $connector->commit();
        } catch (\Throwable $e) {
            if ($connector->inTransaction()) {
                $connector->rollBack();
            }
            throw $e;
        }
    }

    private function tableExists(Connector $connector, string $table, ?Schema $schema = null): bool
    {
        $table = str_camel_to_snake($table);
        $master = $schema
            ? str_quote($schema->alias).'.sqlite_master'
            : 'sqlite_master';
        $query = "SELECT name FROM {$master} WHERE type='table' AND name=:table";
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
        $name = $column->column ?: $column->name;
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

    private function bindNm(string $origin, ManyToMany $relation, ?Schema $schema = null): string {
        $nm1 = str_quote($relation->nm1);
        $nm2 = str_quote($relation->nm2);
        $nm = str_quote($relation->nm_table);
        $qualifiedNm = $schema
            ? str_dot_quote($relation->nm_table, $schema->alias)
            : $nm;
        $tables = ($relation->nm1 == $relation->name) ?
            [$relation->target_table, $origin]: 
            [$origin, $relation->target_table];

        $parts = [];
        $parts[] = "$nm1 INTEGER NOT NULL";
        $parts[] = "$nm2 INTEGER NOT NULL";
        $parts[] = "PRIMARY KEY ($nm1, $nm2)";
        $parts[] = "CONSTRAINT fk_{$relation->nm_table}_{$relation->nm1} "
            ."FOREIGN KEY ($nm1) REFERENCES ".str_quote($tables[0]).' ("id") '
            ."ON DELETE CASCADE ON UPDATE CASCADE";
        $parts[] = "CONSTRAINT fk_{$relation->nm_table}_{$relation->nm2} "
            ."FOREIGN KEY ($nm2) REFERENCES ".str_quote($tables[1]).' ("id") '
            ."ON DELETE CASCADE ON UPDATE CASCADE";

        $content = implode(', ', $parts);
        return "CREATE TABLE IF NOT EXISTS $qualifiedNm ($content);";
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
            $parts[] = $this->columnReference($tokens[0], $this->table).' '.$dir;
        }
        return ' ORDER BY '.implode(', ', $parts);
    }

    private function qualifiedTable(string $table): string
    {
        $table = str_camel_to_snake($table);
        return $this->schema
            ? str_dot_quote($table, $this->schema->alias)
            : str_quote($table);
    }

    private function columnReference(string $field, string $table): string
    {
        if ($field === '*') {
            return '*';
        }
        if (str_contains($field, '.')) {
            $parts = explode('.', $field);
            if ($this->schema && count($parts) === 2) {
                array_unshift($parts, $this->schema->alias);
            }
            return implode('.', array_map('str_quote', $parts));
        }

        $prefix = $this->schema ? $this->schema->alias.'.'.$table : $table;
        return str_dot_quote($field, $prefix);
    }

    // SQLite exige LIMIT para usar OFFSET; -1 significa sin límite
    private function buildPaging(?int $limit, ?int $offset): string {
        if (($limit !== null && $limit < 0) || ($offset !== null && $offset < 0))
            throw new InvalidArgumentException("limit y offset no pueden ser negativos");
        if ($limit === null && $offset === null) return '';
        $sql = ' LIMIT '.($limit ?? -1);
        return $offset === null ? $sql : $sql.' OFFSET '.$offset;
    }

    private function compileJoin(array $join): string
    {
        $type = in_array(strtoupper($join['type'] ?? ''), ['INNER', 'LEFT'], true)
            ? strtoupper($join['type'])
            : 'LEFT';
        $table = $this->qualifiedTable($join['table']);
        $localTable = $join['local']['table'] === '{{base}}'
            ? $this->table
            : $join['local']['table'];
        $foreignTable = $join['foreign']['table'] === '{{base}}'
            ? $this->table
            : $join['foreign']['table'];
        $left = $this->columnReference($join['local']['column'], $localTable);
        $right = $this->columnReference($join['foreign']['column'], $foreignTable);
        return "{$type} JOIN {$table} ON {$left} = {$right}";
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
            foreach ($join['fields'] ?? [] as $joinField) {
                $fieldName = is_array($joinField) ? ($joinField['name'] ?? null) : $joinField;
                $fieldColumn = is_array($joinField) ? ($joinField['column'] ?? $fieldName) : $joinField;
                if ($field === $fieldName || $field === $fieldColumn)
                    $table = $join['table'];
            }
        }

        $col = $this->columnReference($field, $table);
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
