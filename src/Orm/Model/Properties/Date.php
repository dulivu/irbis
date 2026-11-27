<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use DateTime as PhpDateTime;
use DateTimeInterface;
use Exception;
use Irbis\Common\Exceptions\OrmException;
use Irbis\Orm\Record;
use Irbis\Orm\Model\Property;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Date extends Property {
    public Types $type = Types::DATE;

    private function toDateTime(string $value): PhpDateTime {
        try {
            $date = new PhpDateTime($value);
        } catch (Exception $e) {
            throw new OrmException("Fecha inválida para '{$this->name}': {$value}");
        }
        // PHP desborda fechas como 2024-02-30 sin lanzar excepción; solo lo reporta como warning
        $errors = PhpDateTime::getLastErrors();
        if ($errors !== false && $errors['warning_count'] > 0) {
            throw new OrmException("Fecha inválida para '{$this->name}': {$value}");
        }
        return $date;
    }

    public function computeRetrievedValue(Record $bind, mixed $value): mixed {
        if (is_string($value)) {
            $value = new PhpDateTime($value);
        }
        if ($value instanceof DateTimeInterface) {
            $value = $value->setTime(0, 0, 0);
        }
        return parent::computeRetrievedValue($bind, $value);
    }

    public function computeStoredValue(Record $bind, mixed $value): mixed
    {
        // new DateTime('') devuelve la fecha actual; un string vacío se trata como null
        if ($value === '') {
            $value = null;
        }
        if (is_string($value)) {
            $value = $this->toDateTime($value);
        }
        if ($value instanceof DateTimeInterface) {
            $value = $value->format('Y-m-d');
        }
        return parent::computeStoredValue($bind, $value);
    }
}