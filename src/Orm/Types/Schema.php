<?php
namespace Irbis\Orm\Types;

use InvalidArgumentException;
use PDOException;
use WeakMap;
use Irbis\Orm\Connector;

/**
 * Identifica un esquema SQL sin activar ni configurar conexiones.
 *
 * Los alias "main" y "temp" quedan reservados: representan bases especiales
 * de SQLite y no deben requerir calificación ni ATTACH.
 */
class Schema
{
    private static WeakMap $attachments;

    public readonly string $alias;
    public readonly ?string $url;

    public function __construct(string $alias, ?string $url = null)
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            throw new InvalidArgumentException("Schema alias '{$alias}' is not a safe SQL identifier");
        }

        $normalized = strtolower($alias);
        if ($normalized === 'main' || $normalized === 'temp') {
            throw new InvalidArgumentException("Schema alias '{$alias}' is reserved");
        }

        $this->alias = $alias;
        $this->url = $url;
    }

    /**
     * Crea un esquema SQLite seguro a partir de una URL relativa a BASE_PATH.
     */
    public static function fromBasePath(string $alias, string $relativeUrl): Schema
    {
        if ($relativeUrl === '' || str_contains($relativeUrl, "\0")) {
            throw new InvalidArgumentException('Schema URL must be a relative path');
        }

        $normalizedSeparators = str_replace('\\', '/', $relativeUrl);
        if (
            str_starts_with($normalizedSeparators, '/') ||
            preg_match('/^[A-Za-z]:/', $normalizedSeparators) ||
            str_starts_with($normalizedSeparators, '//')
        ) {
            throw new InvalidArgumentException('Schema URL must not be absolute');
        }

        foreach (explode('/', $normalizedSeparators) as $segment) {
            if ($segment === '..') {
                throw new InvalidArgumentException('Schema URL must not contain traversal');
            }
        }

        $base = realpath(\BASE_PATH);
        if ($base === false) {
            throw new InvalidArgumentException('BASE_PATH is not accessible');
        }

        $candidate = $base.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativeUrl);
        $parent = dirname($candidate);
        $realParent = realpath($parent);
        if ($realParent === false) {
            throw new InvalidArgumentException('Schema URL parent directory does not exist');
        }

        $basePrefix = rtrim($base, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if ($realParent !== rtrim($base, DIRECTORY_SEPARATOR)
            && !str_starts_with($realParent.DIRECTORY_SEPARATOR, $basePrefix)) {
            throw new InvalidArgumentException('Schema URL escapes BASE_PATH');
        }

        $basename = basename($candidate);
        if ($basename === '' || $basename === '.' || $basename === '..') {
            throw new InvalidArgumentException('Schema URL has no valid target name');
        }

        if (file_exists($candidate) || is_link($candidate)) {
            if (is_dir($candidate)) {
                throw new InvalidArgumentException('Schema target must be a file, not a directory');
            }
            $realTarget = realpath($candidate);
            if ($realTarget === false) {
                throw new InvalidArgumentException('Schema target is not accessible');
            }
            if ($realTarget !== rtrim($base, DIRECTORY_SEPARATOR)
                && !str_starts_with($realTarget.DIRECTORY_SEPARATOR, $basePrefix)) {
                throw new InvalidArgumentException('Schema target escapes BASE_PATH');
            }
            $canonical = $realTarget;
        } else {
            $canonical = rtrim($realParent, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$basename;
        }

        return new self($alias, $canonical);
    }

    public function attach(Connector $connector): void
    {
        if ($connector->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            if ($this->url !== null) {
                throw new PDOException('Schema URL only applies to SQLite');
            }
            return;
        }

        if ($this->url === null || $this->url === '') {
            throw new PDOException("SQLite schema '{$this->alias}' requires a URL");
        }

        self::$attachments ??= new WeakMap();
        $attached = self::$attachments[$connector] ?? [];

        if (isset($attached[$this->alias])) {
            if ($attached[$this->alias] !== $this->url) {
                throw new PDOException(
                    "SQLite schema alias '{$this->alias}' is already attached to a different URL"
                );
            }
            return;
        }

        [$sql, $params] = $connector->builder->attachSchemaQuery($this);
        $statement = $connector->prepare($sql);
        $statement->execute($params);

        $attached[$this->alias] = $this->url;
        self::$attachments[$connector] = $attached;
    }
}
