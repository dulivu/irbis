<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use Irbis\Orm\Model\Property;
use Irbis\Orm\Model\Enums\PropertyType;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Varchar extends Property
{
    public int $length;

    public function __construct (int $length=255, bool $storable=true, mixed ...$args)
    {
        $this->length = $length;
        parent::__construct(...$args, storable: $storable);
    }

    public function getType(): PropertyType
    {
        return PropertyType::VARCHAR;
    }
}