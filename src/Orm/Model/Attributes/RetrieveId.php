<?php
namespace Irbis\Orm\Model\Attributes;
use Attribute;
use Irbis\Common\Interfaces\ListenerInterface;
use Irbis\Common\Tools\Event;


#[Attribute(Attribute::TARGET_PROPERTY)]
class RetrieveId implements ListenerInterface
{
    public readonly string $event;
    public readonly mixed $no_id_value;

    public function __construct(mixed $no_id_value)
    {
        $this->event = 'getter';
        $this->no_id_value = $no_id_value;
    }

    public function __invoke(Event $event): void
    {
        $value = $event['value'];
        $record = $event['record'];
        $event['value'] = $value ?: $this->no_id_value;
    }
}