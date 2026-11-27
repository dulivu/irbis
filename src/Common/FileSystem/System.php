<?php
namespace Irbis\Common\FileSystem;
use RuntimeException;
use Irbis\Common\Exceptions\FileSystemException;
use Irbis\Common\Traits\EnsureString;


abstract class System
{
    use EnsureString;

    public readonly string $path;
    protected static string $root = BASE_PATH;
    protected static array $aliases = [];

    public static function setRoot(string $root): void 
    {
        $realRoot = realpath($root);
        
        if ($realRoot === false) {
            throw new FileSystemException("Invalid root path: {$root}");
        }

        self::$root = rtrim($realRoot, DIRECTORY_SEPARATOR);
    }

    public static function setAlias(string $alias, string $path): void
    {
        if ($alias === '') {
            throw new FileSystemException('Alias cannot be empty');
        }
        self::$aliases["@{$alias}"] = trim($path, DIRECTORY_SEPARATOR);
    }

    public function __construct(string $path) 
    {
        $path = $this->parseAlias($path);
        $path = $this->removeRoot($path);
        $path = $this->normalizePath($path);

        $this->path = $path;
    }

    protected function parseAlias(string $path): string 
    {
        $key = strtok($path, DIRECTORY_SEPARATOR);
        $value = self::$aliases[$key] ?? null;
        if ($value) return $value . substr($path, strlen($key));
        return $path;
    }

    protected function removeRoot(string $path): string
    {
        $path = trim($path, DIRECTORY_SEPARATOR);
        $root = trim(self::$root, DIRECTORY_SEPARATOR);

        if ($path === $root) {
            return '';
        }

        if (str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
            return substr($path, strlen($root) + 1);
        }

        return $path;
    }

    protected function normalizePath(string $path): string 
    {
        $parts = [];
        foreach (explode(DIRECTORY_SEPARATOR, $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                if ($part === '..') {
                    throw new FileSystemException("Path traversal detected: {$path}");
                }
                continue;
            }
            $parts[] = $part;
        }
        return implode(DIRECTORY_SEPARATOR, $parts);
    }

    public function getPath(): string 
    {
        // devuelve la ruta completa del archivo, incluyendo la raíz del sistema de archivos
        return $this->path === '' ? self::$root : self::$root . DIRECTORY_SEPARATOR . $this->path;
    }

    public function __toString(): string 
    {
        return $this->getPath();
    }

    abstract public function exists(): bool;
}