<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use InvalidArgumentException;
use Irbis\Orm\Model;
use Irbis\Orm\Record;
use Irbis\Orm\RecordSet;
use Irbis\Orm\Model\Property;
use Irbis\Orm\Model\Enums\PropertyType;
use Irbis\Orm\Model\Attributes\Getter;
use Irbis\Orm\Model\Attributes\Setter;


#[Attribute(Attribute::TARGET_PROPERTY)]
class ManyToOne extends Property
{
    public string $target;
    public string $ondelete;
    public string $onupdate;

    public function __construct (
        string $target,
        string $ondelete = 'CASCADE',
        string $onupdate = 'CASCADE',
        bool $storable = true,
        int $sequence = 200,
        mixed ...$args
    ) {
        $this->target = $target;
        $this->ondelete = $ondelete;
        $this->onupdate = $onupdate;

        parent::__construct(...$args, storable: $storable, sequence: $sequence);
    }

    public function getType(): PropertyType
    {
        // un foreign key, normalmente se guarda como un entero el ID referenciado
        return PropertyType::INTEGER;
    }

    public function applyRead(mixed $value, Record $record): mixed
    {
        if ($value === null) {
            return null;
        }

        if (!$value instanceof Record) {
            // $value = ID del registro referenciado
            $rs = new RecordSet($this->target, $record->getSchema() ?: false);
            $rs->select($value);
            $value = $rs[0] ?? null;
        }

        return $value;
    }

    public function applySave(mixed $value, Record $record): mixed
    {
        if ($value === null) return $value;

        if (!$value instanceof Record) {
            $rs = new RecordSet($this->target, $record->getSchema() ?: false);

            if (is_assoc($value)) {
                $rs->insert($value);
            } else {
                $rs->select($value);
            }

            $value = $rs[0] ?? null;
        }
        
        return $value;
    }

    public function applyStore(mixed $value, Record $record): mixed
    {
        if ($value instanceof Record) {
            $value = $value->id;
        }

        return $value;
    }
}