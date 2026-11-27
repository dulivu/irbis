<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use DateTime as PhpDateTime;
use DateTimeInterface;
use Exception;
use Irbis\Common\Exceptions\OrmException;
use Irbis\Orm\Record;
use Irbis\Orm\Model\Property;
use Irbis\Orm\Model\Enums\PropertyType;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Time extends Property
{
    public function getType(): PropertyType
    {
        return PropertyType::TIME;
    }

    // ponytail: TIME de MySQL negativos o mayores a 24h no son soportados
    private function toDateTime(string $value): PhpDateTime
    {
        try {
            return new PhpDateTime("1970-01-01 {$value}");
        } catch (Exception $e) {
            throw new OrmException("Hora inválida para '{$this->name}': {$value}");
        }
    }

    public function computeRetrievedValue(Record $bind, mixed $value): mixed
    {
        if (is_string($value)) {
            $value = $this->toDateTime($value);
        }
        return parent::computeRetrievedValue($bind, $value);
    }

    public function computeStoredValue(Record $bind, mixed $value): mixed
    {
        if ($value === '') {
            $value = null;
        }
        if (is_string($value)) {
            $value = $this->toDateTime($value);
        }
        if ($value instanceof DateTimeInterface) {
            $value = $value->format('H:i:s');
        }
        return parent::computeStoredValue($bind, $value);
    }
}