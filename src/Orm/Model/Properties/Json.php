<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use RuntimeException;
use Irbis\Common\Tools\Json as JsonTool;
use Irbis\Common\Exceptions\OrmException;
use Irbis\Orm\Record;
use Irbis\Orm\Model\Property;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Json extends Property {
    public Types $type = Types::JSON;

    // ponytail: el texto 'null' almacenado lanza error porque Common\Tools\Json::decode no distingue el literal null
    public function computeRetrievedValue(Record $bind, mixed $value): mixed {
        if (is_string($value)) {
            try {
                $value = JsonTool::decode($value);
            } catch (RuntimeException $e) {
                throw new OrmException("JSON almacenado inválido en '{$this->name}': {$e->getMessage()}");
            }
        }
        return parent::computeRetrievedValue($bind, $value);
    }

    public function computeStoredValue(Record $bind, mixed $value): mixed
    {
        try {
            if (is_array($value) || is_object($value)) {
                $value = JsonTool::encode($value);
            } elseif (is_string($value)) {
                // valida el texto; se guarda tal cual
                JsonTool::decode($value);
            }
        } catch (RuntimeException $e) {
            throw new OrmException("JSON inválido para '{$this->name}': {$e->getMessage()}");
        }
        return parent::computeStoredValue($bind, $value);
    }
}