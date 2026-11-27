<?php
namespace Irbis\Common\FileSystem;
use Irbis\Common\Exceptions\FileSystemException;


class File extends System 
{
    public function exists(): bool 
    {
        return is_file($this->getPath());
    }

    public function read(int $maxSize = 10 * 1024 * 1024): string
    {
        if (!$this->exists()) {
            throw new FileSystemException(
                "File not found: {$this->path}"
            );
        }

        $size = filesize($this->getPath());

        if ($size > $maxSize) {
            throw new FileSystemException(
                "File {$this->path} exceeds maximum allowed size ({$maxSize} bytes)"
            );
        }

        return file_get_contents($this->getPath());
    }

    public function write(string $content): int 
    {
        $path = $this->getPath();
        $dir = dirname($path);

        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $result = file_put_contents($path, $content, FILE_APPEND | LOCK_EX);
        if ($result === false) {
            throw new FileSystemException(
                "Unable to write to file: {$this->path}"
            );
        }
        return $result;
    }

    public function truncate(): bool 
    {
        return false !== file_put_contents(
            $this->getPath(),
            '',
            LOCK_EX
        );
    }

    public function delete(): bool 
    {
        if (!$this->exists()) return true;
        if (!unlink($this->getPath())) {
            throw new FileSystemException(
                "Unable to delete file: {$this->path}"
            );
        }
        return true;
    }

    public function copy(string $newPath): static 
    {
        if (!$this->exists()) {
            throw new FileSystemException(
                "File not found: {$this->path}"
            );
        }

        $copy = new static($newPath);
        $newPath = $copy->getPath();
        $newDir = dirname($newPath);

        if (!is_dir($newDir)) {
            mkdir($newDir, 0777, true);
        }

        if (!copy($this->getPath(), $newPath)) {
            throw new FileSystemException(
                "Unable to copy file to: {$copy->path}"
            );
        }

        return $copy;
    }

    public function move(string $newPath): static
    {
        $newFile = $this->copy($newPath);
        $this->delete();
        return $newFile;
    }

    // info: dirname, basename, extension, filename, mime, size
    public function info(string $key = ''): mixed
    {
        if (!$this->exists()) {
            if ($key) return null;
            return [];
        }

        if ($key) {
            if ($key == 'mime') {
                return $this->mimeType();
            }
            if ($key == 'size') {
                return filesize($this->getPath());
            }
            if ($key == 'updated') {
                return filemtime($this->getPath());
            }
            if ($key == 'created') {
                return filectime($this->getPath());
            }
            $info = pathinfo($this->getPath());
            return $info[$key] ?? null;
        }

        $info = pathinfo($this->getPath());
        $info['mime'] = $this->mimeType();
        $info['size'] = filesize($this->getPath());
        $info['updated'] = filemtime($this->getPath());
        $info['created'] = filectime($this->getPath());
        return $info;
    }

    private function mimeType(): ?string
    {
        $mime = 'application/octet-stream'; // default
        
        if (function_exists('finfo_open') && $this->exists()) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = finfo_file($finfo, $this->getPath());
                finfo_close($finfo);
                
                if ($detected) {
                    $mime = $detected;
                }
            }
        }

        // Correcciones específicas por extensión
        $extension = pathinfo($this->getPath(), PATHINFO_EXTENSION);
        switch ($extension) {
            case 'css': $mime = 'text/css'; break;
            case 'js': $mime = 'application/javascript'; break;
            default: break;
        }
        
        return $mime;
    }
}