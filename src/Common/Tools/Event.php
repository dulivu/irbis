<?php
namespace Irbis\Common\Tools;
use ArrayObject;


class Event extends ArrayObject
{
    public string $name;

    public function __construct(string $name, ...$data)
    {
        $this->name = $name;
        parent::__construct($data);
    }

    public function merge(array $data): void
    {
        foreach ($data as $key => $value) {
            $this[$key] = $value;
        }
    }
}