<?php

declare(strict_types=1);

$basePath = dirname(__DIR__, 4);
$tempState = 'tmp/irbis-transaction-selfcheck.ini';
$tempDatabase = sys_get_temp_dir().'/irbis-transaction-selfcheck-'.bin2hex(random_bytes(4)).'.db3';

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

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    $connector = Irbis\Orm\Connector::instance();
    $connector->exec(
        'CREATE TABLE transaction_items (id INTEGER PRIMARY KEY AUTOINCREMENT, value VARCHAR(255))'
    );

    $assert(
        $connector->rollBack() === false,
        'Full rollback outside a transaction did not return false'
    );

    try {
        $connector->savepoint('outside');
        throw new RuntimeException('Savepoint outside a transaction was accepted');
    } catch (LogicException) {
    }

    try {
        $connector->release('outside');
        throw new RuntimeException('Savepoint release outside a transaction was accepted');
    } catch (LogicException) {
    }

    $assert(
        $connector->rollBack('outside') === false,
        'Named rollback outside a transaction did not return false'
    );

    try {
        $connector->savepoint('bad-name');
        throw new RuntimeException('Invalid savepoint syntax was accepted');
    } catch (InvalidArgumentException) {
    }

    try {
        $connector->release('bad.name');
        throw new RuntimeException('Invalid release savepoint syntax was accepted');
    } catch (InvalidArgumentException) {
    }

    try {
        $connector->rollBack('bad-name');
        throw new RuntimeException('Invalid rollback savepoint syntax was accepted');
    } catch (InvalidArgumentException) {
    }

    $connector->beginTransaction();
    $assert(
        $connector->savepoint('sp_1') === true,
        'Savepoint creation did not return true'
    );
    $connector->exec("INSERT INTO transaction_items(value) VALUES ('inside')");
    $assert(
        $connector->rollBack('sp_1') === true,
        'Savepoint rollback did not return true'
    );
    $connector->exec("INSERT INTO transaction_items(value) VALUES ('released')");
    $connector->release('sp_1');
    $assert(
        $connector->query('SELECT COUNT(*) FROM transaction_items')->fetchColumn() === 1,
        'Released savepoint did not preserve the outer transaction'
    );
    $connector->commit();

    $assert(
        $connector->query('SELECT value FROM transaction_items')->fetchColumn() === 'released',
        'Commit did not persist savepoint work'
    );

    $connector->beginTransaction();
    $connector->exec("INSERT INTO transaction_items(value) VALUES ('outer')");
    $connector->withSavepoint('sp_success', function () use ($connector): void {
        $connector->exec("INSERT INTO transaction_items(value) VALUES ('success')");
    });
    $connector->commit();
    $assert(
        $connector->query(
            "SELECT COUNT(*) FROM transaction_items WHERE value IN ('outer', 'success')"
        )->fetchColumn() === 2,
        'Successful withSavepoint did not persist its work'
    );

    $connector->beginTransaction();
    $connector->exec("INSERT INTO transaction_items(value) VALUES ('outer-kept')");
    try {
        $connector->withSavepoint('sp_failure', function () use ($connector): void {
            $connector->exec("INSERT INTO transaction_items(value) VALUES ('discarded')");
            throw new RuntimeException('operation failed');
        });
        throw new RuntimeException('withSavepoint did not rethrow the operation exception');
    } catch (RuntimeException $error) {
        $assert(
            $error->getMessage() === 'operation failed',
            'withSavepoint changed the original exception'
        );
    }
    $assert(
        $connector->query(
            "SELECT COUNT(*) FROM transaction_items WHERE value = 'discarded'"
        )->fetchColumn() === 0,
        'withSavepoint did not roll back failed savepoint work'
    );
    $assert(
        $connector->query(
            "SELECT COUNT(*) FROM transaction_items WHERE value = 'outer-kept'"
        )->fetchColumn() === 1,
        'withSavepoint leaked its savepoint operation into the outer transaction'
    );
    $connector->rollBack();
    $assert(
        $connector->query(
            "SELECT COUNT(*) FROM transaction_items WHERE value = 'outer-kept'"
        )->fetchColumn() === 0,
        'Full rollback did not remove outer transaction work'
    );

    echo "Transaction SQLite self-check passed.\n";
} finally {
    if (isset($connector) && $connector->inTransaction()) {
        $connector->rollBack();
    }
    @unlink($tempDatabase);
    @unlink($basePath.'/'.$tempState);
}
