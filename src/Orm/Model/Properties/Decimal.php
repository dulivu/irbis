<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use Irbis\Common\Exceptions\OrmException;
use Irbis\Orm\Record;
use Irbis\Orm\Model\Property;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Decimal extends Property {
    public Types $type = Types::DECIMAL;

    // ponytail: los args de Property van sin tipado; el ceiling es perder autocompletado de esos parámetros
    public function __construct(
        public int $precision = 10,
        public int $scale = 2,
        mixed ...$args
    ) {
        parent::__construct(...$args);
    }

    // ponytail: float intermedio, exacto hasta ~15 dígitos
    public function computeRetrievedValue(Record $bind, mixed $value): mixed {
        $value = (float) number_format((float) $value, $this->scale, '.', '');
        return parent::computeRetrievedValue($bind, $value);
    }

    public function computeStoredValue(Record $bind, mixed $value): mixed
    {
        if (!is_numeric($value)) {
            throw new OrmException("Valor decimal inválido para '{$this->name}'");
        }
        $value = number_format((float) $value, $this->scale, '.', '');
        if (abs((float) $value) >= 10 ** ($this->precision - $this->scale)) {
            throw new OrmException("Valor fuera de rango para DECIMAL({$this->precision},{$this->scale}) en '{$this->name}'");
        }
        return parent::computeStoredValue($bind, $value);
    }
}