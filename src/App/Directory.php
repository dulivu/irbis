<?php
namespace Irbis\App;
use Irbis\Common\FileSystem\Directory as iDirectory;


class Directory extends iDirectory
{
    private string $namespace;

    public function __construct (string $klass, string $dir = '') 
    {
        $namespace = implode('/', array_slice(explode('\\', $klass), 0, -1));
        $dir = $dir ?: str_replace('/', DIRECTORY_SEPARATOR, $namespace);

        $this->namespace = $namespace;
        parent::__construct($dir);
    }

    public function namespace(string $mode = ''): string
    {
        $namespace = $this->namespace;
        if ($mode == 'php')
            return '\\'.str_replace('/', '\\', $namespace).'\\';
        if ($mode == 'snake')
            return strtolower(str_replace('/', '_', $namespace)).'_';
        if ($mode == 'slug')
            return strtolower(str_replace('/', '-', $namespace)).'-';
        return $namespace;
    }

    public function asset(string $asset): string
    {
        return $this->getFile("Assets/{$asset}");
    }
}