<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use Irbis\Orm\Record;
use Irbis\Orm\Model\Property;
use Irbis\Orm\Model\Enums\PropertyType;
use Irbis\Common\Exceptions\OrmException;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Integer extends Property
{
    public int $length;

    public function __construct (int $length=11, bool $storable=true, mixed ...$args)
    {
        $this->length = $length;
        parent::__construct(...$args, storable: $storable);
    }

    public function getType(): PropertyType
    {
        return PropertyType::INTEGER;
    }

    public function applyRead(mixed $value, Record $record): mixed
    {
        return (int) $value;
    }

    // ponytail: no valida el rango de la columna (p. ej. INT de 32 bits); el motor lo rechaza al guardar
    public function applySave(mixed $value, Record $record): mixed
    {
        $int = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT);
        if ($int === false) {
            throw new OrmException("Valor entero inválido '{$value}'");
        }
        return $int;
    }
}