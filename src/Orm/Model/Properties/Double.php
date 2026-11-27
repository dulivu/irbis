<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use Irbis\Orm\Model\Property;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Double extends Property {
    public Types $type = Types::DOUBLE;
}