<?php
namespace Irbis\Orm\Model\Attributes;
use Attribute;
use Irbis\Orm\Record;
use Irbis\Orm\Model\Properties\ManyToOne;
use Irbis\Common\Tools\Event;
use Irbis\Common\Interfaces\ListenerInterface;


#[Attribute(Attribute::TARGET_PROPERTY)]
class DefaultValue implements ListenerInterface
{
    public readonly string $event;
    public readonly mixed $value;

    public function __construct(mixed $value)
    {
        $this->event = 'default';
        $this->value = $value;
    }

    public function __invoke(Event $event): void
    {
        if (is_array($this->value) && $event['property'] instanceof ManyToOne) {
            $default = $this->value;
            foreach ($default as $key => $val) {
                if (str_starts_with($val, 'record::$')) {
                    $skey = substr($val, 9);
                    $default[$key] = $event['record']->{$skey} ?? null;
                }
            }

            $event['value'] = $default;
        } else {
            $event['value'] = $this->value;
        }
    }
}