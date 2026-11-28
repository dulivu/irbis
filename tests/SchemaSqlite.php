<?php

declare(strict_types=1);

$basePath = dirname(__DIR__, 4);
$mainDatabase = sys_get_temp_dir().'/irbis-schema-main-'.bin2hex(random_bytes(4)).'.db3';
$tenantDatabase = sys_get_temp_dir().'/irbis-schema-tenant-'.bin2hex(random_bytes(4)).'.db3';
$otherDatabase = sys_get_temp_dir().'/irbis-schema-other-'.bin2hex(random_bytes(4)).'.db3';
$tempState = 'tmp/irbis-schema-selfcheck.ini';

@mkdir($basePath.'/tmp', 0777, true);
file_put_contents(
    $basePath.'/'.$tempState,
    "[server]\ndebug = off\n\n"
    ."[database]\ndsn = \"sqlite:{$mainDatabase}\"\nuser = \"\"\npass = \"\"\n\n"
    ."[applications]\n"
);
putenv("STATE_FILE={$tempState}");

require $basePath.'/vendor/autoload.php';

eval(
    'namespace IrbisSchemaCheck; '
    .'class Controller extends \Irbis\App\Controller { public static $name = "schema-check"; }'
);
eval(
    'namespace IrbisSchemaCheck\Models; '
    .'use Irbis\Orm\Model; '
    .'use Irbis\Orm\Model\Properties\Varchar; '
    .'use Irbis\Orm\Model\Properties\ManyToOne; '
    .'use Irbis\Orm\Model\Properties\OneToMany; '
    .'class SchemaParents extends Model { '
    .'#[Varchar(required: true)] public $name; '
    .'#[OneToMany("SchemaChildren(parent)")] public $children; '
    .'}'
    .'class SchemaChildren extends Model { '
    .'#[Varchar(required: true)] public $name; '
    .'#[ManyToOne("SchemaParents", ondelete: "NO ACTION")] public $parent; '
    .'}'
    .'class SchemaBoundItems extends Model { '
    .'#[Varchar(required: true, unique: true)] public $name; '
    .'#[Varchar] public $optional; '
    .'}'
);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$boundDatabase = null;

try {
    $server = Irbis\Server::instance();
    $server->addController(new IrbisSchemaCheck\Controller());
    $connector = Irbis\Orm\Connector::instance();

    $connector->exec(
        'CREATE TABLE schema_parents (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(255) NOT NULL)'
    );
    $connector->exec(
        'CREATE TABLE schema_children ('
        .'id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(255) NOT NULL, parent INTEGER)'
    );
    $connector->exec("INSERT INTO schema_parents(name) VALUES ('main')");

    $tenantSchema = new Irbis\Orm\Types\Schema('tenant', $tenantDatabase);
    $connector->setSchema($tenantSchema);
    $connector->exec(
        'CREATE TABLE tenant.schema_parents ('
        .'id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(255) NOT NULL)'
    );
    $connector->exec(
        'CREATE TABLE tenant.schema_children ('
        .'id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(255) NOT NULL, parent INTEGER)'
    );
    $connector->exec("INSERT INTO tenant.schema_parents(name) VALUES ('tenant')");

    $defaultSet = new Irbis\Orm\RecordSet('SchemaParents');
    $defaultSet->select();
    $assert($defaultSet[0]->name === 'tenant', 'Default schema was not applied');

    $explicit = new Irbis\Orm\RecordSet('SchemaParents', $tenantSchema);
    $connector->resetSchema();
    $defaultAfterReset = new Irbis\Orm\RecordSet('SchemaParents');
    $defaultAfterReset->select();
    $assert($defaultAfterReset[0]->name === 'main', 'Main table was not restored');

    $explicit->select();
    $assert($explicit[0]->name === 'tenant', 'Explicit scope was not frozen');
    $explicit[0]->children->insert(['name' => 'Child']);
    $childName = $connector->query(
        'SELECT name FROM tenant.schema_children'
    )->fetchColumn();
    $assert($childName === 'Child', 'Relation did not inherit schema');

    $mainSet = new Irbis\Orm\RecordSet('SchemaParents', false);
    $mainSet->select();
    $assert($mainSet[0]->name === 'main', 'False did not force main database');

    try {
        $connector->activateSchema(
            new Irbis\Orm\Types\Schema('tenant', $otherDatabase)
        );
        throw new RuntimeException('Conflicting schema URL was accepted');
    } catch (PDOException $error) {
        $assert(
            str_contains($error->getMessage(), 'different URL'),
            'Unexpected schema conflict error'
        );
    }

    $connector->beginTransaction();
    $mainSet[0]->name = 'committed';
    $mainSet[0]->save();
    $connector->commit();
    $assert(
        $connector->query('SELECT name FROM schema_parents')->fetchColumn() === 'committed',
        'Commit did not persist data'
    );

    $connector->beginTransaction();
    $mainSet[0]->name = 'rolled-back';
    $mainSet[0]->save();
    $connector->rollBack();
    $assert(
        $connector->query('SELECT name FROM schema_parents')->fetchColumn() === 'committed',
        'Rollback did not restore data'
    );

    $boundRelative = 'tmp/irbis-schema-bound-'.bin2hex(random_bytes(4)).'.db3';
    $boundSchema = Irbis\Orm\Types\Schema::fromBasePath('bound', $boundRelative);
    $boundDatabase = $boundSchema->url;
    $assert(
        str_starts_with(realpath(dirname($basePath.'/'.$boundRelative)) ?: '', realpath($basePath).DIRECTORY_SEPARATOR),
        'fromBasePath did not keep the database under BASE_PATH'
    );

    Irbis\Orm\RecordSet::bind('SchemaBoundItems', false, $boundSchema);
    try {
        Irbis\Orm\RecordSet::bind('SchemaBoundItems', false, $boundSchema);
        throw new RuntimeException('A repeated scoped bind should fail');
    } catch (Irbis\Common\Exceptions\OrmException) {
    }

    $connector->exec("INSERT INTO bound.schema_bound_items(name, optional) VALUES ('tenant-row', 'kept')");
    Irbis\Orm\RecordSet::bind('SchemaBoundItems', true, $boundSchema);
    $assert(
        $connector->query('SELECT COUNT(*) FROM bound.schema_bound_items')->fetchColumn() === 1,
        'Scoped rebuild did not preserve rows'
    );

    Irbis\Orm\RecordSet::bind('SchemaBoundItems');
    $assert(
        $connector->query('SELECT COUNT(*) FROM schema_bound_items')->fetchColumn() === 0,
        'Main bind did not coexist independently with scoped bind'
    );

    $assert($connector->getSchema() === null, 'Scoped bind mutated the default schema');

    try {
        Irbis\Orm\RecordSet::bind('SchemaBoundItems', false, new Irbis\Orm\Types\Schema('missing_url'));
        throw new RuntimeException('SQLite bind without schema URL was accepted');
    } catch (PDOException $error) {
        $assert(
            str_contains($error->getMessage(), 'requires a URL'),
            'Unexpected missing-URL error'
        );
    }

    foreach (['../outside.db3', '/absolute.db3', 'C:\\\\outside.db3', '\\\\server\\share\\db3', "bad\0name.db3"] as $unsafe) {
        try {
            Irbis\Orm\Types\Schema::fromBasePath('unsafe', $unsafe);
            throw new RuntimeException('Unsafe schema URL was accepted: '.$unsafe);
        } catch (InvalidArgumentException) {
        }
    }

    $response = new Irbis\Http\Response();
    $returned = $response->redirect('/tenant');
    $assert($returned === $response, 'Redirect did not return the response');
    $assert($response->isTerminal(), 'Redirect was not marked terminal');
    $assert($response->headers->get('Location') === '/tenant', 'Redirect location is invalid');

    echo "Schema SQLite self-check passed.\n";
} finally {
    @unlink($mainDatabase);
    @unlink($tenantDatabase);
    @unlink($otherDatabase);
    if ($boundDatabase !== null) {
        @unlink($boundDatabase);
    }
    @unlink($basePath.'/'.$tempState);
}
