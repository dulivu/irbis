<?php

declare(strict_types=1);

$basePath = dirname(__DIR__, 4);
$tempState = 'tmp/irbis-bind-selfcheck.ini';
$tempDatabase = sys_get_temp_dir().'/irbis-bind-selfcheck-'.bin2hex(random_bytes(4)).'.db3';

@mkdir($basePath.'/tmp', 0777, true);
file_put_contents(
    $basePath.'/'.$tempState,
    "[server]\ndebug = off\n\n"
    ."[database]\ndsn = \"sqlite:{$tempDatabase}\"\nuser = \"\"\npass = \"\"\n\n"
    ."[applications]\n"
);
putenv("BASE_PATH={$basePath}");
putenv("STATE_FILE={$tempState}");

require $basePath.'/vendor/autoload.php';

eval(
    'namespace IrbisBindCheck; '
    .'class Controller extends \Irbis\App\Controller { public static $name = "bind-check"; }'
);
eval(
    'namespace IrbisBindCheck\Models; '
    .'use Irbis\Orm\Model; '
    .'use Irbis\Orm\Model\Properties\Varchar; '
    .'use Irbis\Orm\Model\Properties\ManyToOne; '
    .'use Irbis\Orm\Model\Properties\OneToMany; '
    .'class BindItems extends Model { '
    .'#[Varchar(required: true, unique: true, column: "display_name")] public $name; '
    .'#[Varchar] public $optional; '
    .'}'
    .'class BindParents extends Model { '
    .'#[Varchar(required: true)] public $name; '
    .'#[OneToMany("BindChildren(parent)")] public $children; '
    .'}'
    .'class BindChildren extends Model { '
    .'#[Varchar(required: true)] public $name; '
    .'#[ManyToOne("BindParents", column: "parent_id")] public $parent; '
    .'}'
);

$database = new PDO("sqlite:{$tempDatabase}");
$database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$scopedDatabase = null;

try {
    $server = Irbis\Server::instance();
    $server->addController(new IrbisBindCheck\Controller());

    Irbis\Orm\RecordSet::bind('BindItems');
    try {
        Irbis\Orm\RecordSet::bind('BindItems');
        throw new RuntimeException('A second bind should fail');
    } catch (Irbis\Common\Exceptions\OrmException) {
    }

    $database->exec(
        "INSERT INTO bind_items (display_name, optional) VALUES ('kept', 'value')"
    );
    Irbis\Orm\RecordSet::bind('BindItems', true);
    $assert(
        $database->query('SELECT COUNT(*) FROM bind_items')->fetchColumn() === 1,
        'Compatible rebuild did not preserve rows'
    );
    $record = new Irbis\Orm\Record('BindItems', 1);
    $assert($record->name === 'kept', 'preparedRaw did not map column names');
    $record->update(['name' => 'updated']);
    $assert(
        $database->query('SELECT display_name FROM bind_items')->fetchColumn() === 'updated',
        'Record update did not map column names'
    );

    Irbis\Orm\RecordSet::bind('BindParents');
    Irbis\Orm\RecordSet::bind('BindChildren');
    $parents = new Irbis\Orm\RecordSet('BindParents');
    $parents->insert(['name' => 'Parent', 'children' => [['name' => 'Child']]]);
    $assert(
        $database->query('SELECT parent_id FROM bind_children')->fetchColumn() === 1,
        'OneToMany insert did not map the physical foreign-key column'
    );

    $database->exec('DROP TABLE bind_items');
    $database->exec(
        'CREATE TABLE bind_items (id INTEGER PRIMARY KEY AUTOINCREMENT, optional VARCHAR(255))'
    );
    $database->exec("INSERT INTO bind_items (optional) VALUES ('rollback')");
    try {
        Irbis\Orm\RecordSet::bind('BindItems', true);
        throw new RuntimeException('A new required column should reject the rebuild');
    } catch (RuntimeException $error) {
        $assert(
            str_contains($error->getMessage(), 'required new column'),
            'Unexpected required-column error'
        );
    }
    $assert(
        $database->query('SELECT optional FROM bind_items')->fetchColumn() === 'rollback',
        'Rejected rebuild did not roll back'
    );

    $scopedRelative = 'tmp/irbis-bind-scoped-'.bin2hex(random_bytes(4)).'.db3';
    $scopedSchema = Irbis\Orm\Types\Schema::fromBasePath('tenant_bind', $scopedRelative);
    $scopedDatabase = $scopedSchema->url;

    Irbis\Orm\RecordSet::bind('BindItems', false, $scopedSchema);
    try {
        Irbis\Orm\RecordSet::bind('BindItems', false, $scopedSchema);
        throw new RuntimeException('A repeated scoped bind should fail');
    } catch (Irbis\Common\Exceptions\OrmException) {
    }

    $connector = Irbis\Orm\Connector::instance();
    $connector->exec(
        "INSERT INTO tenant_bind.bind_items(display_name, optional) VALUES ('scoped-kept', 'tenant')"
    );
    Irbis\Orm\RecordSet::bind('BindItems', true, $scopedSchema);
    $assert(
        $connector->query('SELECT COUNT(*) FROM tenant_bind.bind_items')->fetchColumn() === 1,
        'Scoped rebuild did not preserve rows'
    );
    $assert(
        $connector->getSchema() === null,
        'Scoped bind captured or changed the default schema'
    );

    $mainCount = $database->query('SELECT COUNT(*) FROM bind_items')->fetchColumn();
    $tenantCount = $connector->query('SELECT COUNT(*) FROM tenant_bind.bind_items')->fetchColumn();
    $assert((int) $mainCount >= 0 && (int) $tenantCount === 1, 'Main and scoped bind did not coexist');

    $property = new Irbis\Orm\Model\Properties\ManyToOne('MissingModel');
    $record = (new ReflectionClass(Irbis\Orm\Record::class))->newInstanceWithoutConstructor();
    $assert(
        $property->applyRead(null, $record) === null,
        'A null ManyToOne did not return null'
    );

    echo "Bind SQLite self-check passed.\n";
} finally {
    @unlink($tempDatabase);
    if ($scopedDatabase !== null) {
        @unlink($scopedDatabase);
    }
    @unlink($basePath.'/'.$tempState);
}
