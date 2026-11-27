<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use Irbis\Orm\Record;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Image extends Varchar
{
    public function __construct (bool $storable=true, mixed ...$args)
    {
        
        parent::__construct(255, $storable, ...$args);
    }

    public function applySave(mixed $value, Record $record): mixed
    {
        return !$value ? null : ltrim(str_replace('\\', '/', (string) $value), '/');
    }

    // __get reescribe el valor leído en data_raw; ltrim evita duplicar el '/' inicial en lecturas repetidas
    public function applyRead(mixed $value, Record $record): mixed
    {
        return !$value ? null : '/' . ltrim((string) $value, '/');
    }
}