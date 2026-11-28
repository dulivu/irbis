<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use Irbis\Orm\Record;
use Irbis\Orm\RecordSet;
use Irbis\Orm\Model\Property;
use Irbis\Orm\Model\Enums\PropertyType;
use Irbis\Orm\Model\Attributes\Getter;
use Irbis\Orm\Model\Attributes\Setter;
use Irbis\Common\Exceptions\OrmException;
use Irbis\Common\Tools\Json;


#[Attribute(Attribute::TARGET_PROPERTY)]
class OneToMany extends Property
{
    public string $target;
    public string $target_model;
    public string $target_table;
    public string $target_property;

    public function __construct (
        string $target, // Model(co-property) formato
        int $sequence = 200,
        mixed ...$args
    ) {
        $this->target = $target;

        parent::__construct(...$args, sequence: $sequence);
    }

    public function getType(): PropertyType
    {
        // si se almacena, se guardan los ids como Json
        return PropertyType::TEXT;
    }

    public function applyProperty(string $name): void
    {
        parent::applyProperty($name);
        $m = preg_split('/[()]+/', $this->target);
        $this->target_model = $m[0];
        $this->target_table = str_camel_to_snake($this->target_model);
        $this->target_property = $m[1] ?? '';

        if (!$this->target_property) {
            throw new OrmException("Target property cannot be empty for OneToMany properties");
        }
    }

    public function applyRead(mixed $value, Record $record): mixed
    {
        if ($value && !$value instanceof RecordSet) {
            // $value = si se almacena, debería ser un arreglo de ids
            if (is_string($value)) $value = Json::decode($value);
            $rs = new RecordSet($this->target_model, $record->getSchema() ?: false);
            $rs->parent_record = $record;
            $rs->parent_property = $this;
            $rs->select($value);

            $value = $rs;
        }

        if (!$value) {
            $value = new RecordSet($this->target_model, $record->getSchema() ?: false);
            $value->parent_record = $record;
            $value->parent_property = $this;
            $value->select(["{$this->target_property}:=" => $record->id]);
        }

        return $value;
    }

    public function applySave(mixed $value, Record $record): mixed
    {
        if ($value === null) return null;

        if ($value instanceof RecordSet) {
            $value->parent_record = $record;
            $value->parent_property = $this;
            return $value;
        }

        $rs = new RecordSet($this->target_model, $record->getSchema() ?: false);
        $rs->parent_record = $record;
        $rs->parent_property = $this;

        $arr = array_reduce($value, function ($carry, $item) {
            $carry[(is_assoc($item) ? 'i' : 's')][] = $item;
            return $carry;
        }, ['i' => [], 's' => []]);
        
        if ($arr['i']) $rs->prepareInsert($arr['i']);
        if ($arr['s']) $rs->prepareSelect($arr['s']);

        return $rs;
    }

    public function applyStore(mixed $value, Record $record): mixed
    {
        if ($value instanceof RecordSet) {
            $value = "$value";
        }

        return $value;
    }
}