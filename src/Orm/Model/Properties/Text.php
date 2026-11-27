<?php
namespace Irbis\Orm\Model\Properties;
use Attribute;
use Irbis\Orm\Model\Property;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Text extends Property {
    public Types $type = Types::TEXT;
}