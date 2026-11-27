<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use Irbis\Orm\Record;
use Irbis\Orm\Model\Property;
use Irbis\Orm\Model\Enums\PropertyType;
use Irbis\Common\Exceptions\OrmException;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Boolean extends Property
{
    public function __construct (bool $storable=true, mixed ...$args)
    {
        parent::__construct(...$args, storable: $storable);
    }

    public function getType(): PropertyType
    {
        return PropertyType::BOOLEAN;
    }

    // PostgreSQL devuelve 't'/'f' y (bool) de 'f' es true, por eso no se usa cast directo
    public function applyRead(mixed $value, Record $record): mixed
    {
        return in_array(strtolower((string) $value), ['1', 't', 'true'], true);
    }

    // Se guarda 1/0: PDO envía false como '' y MySQL estricto y PostgreSQL lo rechazan
    public function applySave(mixed $value, Record $record): mixed
    {
        $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($bool === null) {
            throw new OrmException("Valor booleano inválido '{$value}'");
        }
        return $bool ? 1 : 0;
    }
}