<?php
namespace Irbis\Common\FileSystem;
use Irbis\Common\Exceptions\FileSystemException;


class Directory extends System 
{
    public function exists(): bool 
    {
        return is_dir($this->getPath());
    }

    public function create(int $permissions = 0755, bool $recursive = true): bool 
    {
        if ($this->exists()) {
            return true;
        }

        if (!mkdir($this->getPath(), $permissions, $recursive)) {
            throw new FileSystemException(
                "Unable to create directory: {$this->path}"
            );
        }

        return true;
    }

    public function delete(bool $recursive = false): bool 
    {
        if (!$this->exists()) return true;

        if (!$recursive) {
            return rmdir($this->getPath());
        }

        return $this->deleteRecursive($this->getPath());
    }

    private function deleteRecursive(string $dir): bool 
    {
        $items = scandir($dir);

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $dir . DIRECTORY_SEPARATOR . $item;

            if (is_dir($fullPath)) {
                $this->deleteRecursive($fullPath);
            } else {
                if (!unlink($fullPath)) {
                    throw new FileSystemException(
                        "Unable to delete file: {$fullPath}"
                    );
                }
            }
        }

        if (!rmdir($dir)) {
            throw new FileSystemException(
                "Unable to delete directory: {$dir}"
            );
        }

        return true;
    }

    public function copy(string $newPath): static 
    {
        if (!$this->exists()) {
            throw new FileSystemException(
                "Directory not found: {$this->path}"
            );
        }

        $copy = new static($newPath);

        if ($copy->getPath() === $this->getPath()) {
            throw new FileSystemException(
                "Cannot copy directory to itself: {$this->path}"
            );
        }

        if (!$copy->exists()) $copy->create();

        $this->copyRecursive($this->getPath(), $copy->getPath());

        return $copy;
    }

    private function copyRecursive(string $source, string $destination): void 
    {
        $items = scandir($source);

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $srcPath = $source . DIRECTORY_SEPARATOR . $item;
            $dstPath = $destination . DIRECTORY_SEPARATOR . $item;

            if (is_dir($srcPath)) {
                $this->copyRecursive($srcPath, $dstPath);
            } else {
                copy($srcPath, $dstPath);
            }
        }
    }

    public function move(string $newPath): static 
    {
        $newDir = $this->copy($newPath);
        $this->delete(true);
        return $newDir;
    }

    public function getContent(string $glob = '*', bool $fullPath = false): array 
    {
        if (!$this->exists()) {
            return [];
        }

        $path = $this->getPath();
        $pattern = $path . DIRECTORY_SEPARATOR . $glob;
        $content = glob($pattern, GLOB_NOSORT | GLOB_BRACE) ?: [];
        if (!$fullPath) {
            $content = array_map(
                fn($item) => substr($item, strlen($path) + 1), 
                $content
            );
        }

        return $content;
    }

    public function getFiles(string $glob = '*'): array 
    {
        return array_map(
            fn($path) => new File($path),
            array_filter($this->getContent($glob, true), fn($item) => is_file($item))
        );
    }

    public function getDirectories(string $glob = '*'): array 
    {
        return array_map(
            fn($path) => new Directory($path),
            array_filter($this->getContent($glob, true), fn($item) => is_dir($item))
        );
    }

    public function getFile(string $path): File 
    {
        $this->create(); // asegurar que el directorio existe
        $filePath = $this->getPath() . DIRECTORY_SEPARATOR 
            . trim($path, DIRECTORY_SEPARATOR);
        return new File($filePath);
    }

    public function getDirectory(string $path): Directory 
    {
        $this->create(); // asegurar que el directorio existe
        $dirPath = $this->getPath() . DIRECTORY_SEPARATOR 
            . trim($path, DIRECTORY_SEPARATOR);
        return new Directory($dirPath);
    }

    public function isEmpty(): bool
    {
        return count($this->getContent()) === 0;
    }

    public function count(): int
    {
        return count($this->getContent());
    }
}