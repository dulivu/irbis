<?php
namespace Irbis\Orm\Model\Attributes;
use Closure;
use Attribute;
use Irbis\Common\Tools\Event;
use Irbis\Common\Interfaces\ListenerInterface;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Setter implements ListenerInterface
{
    public readonly string $event;
    public readonly string $method;

    public function __construct(string $method)
    {
        $this->event = 'setter';
        $this->method = $method;
    }

    public function __invoke(Event $event): void
    {
        $value = $event['value'];
        $record = $event['record'];

        $value = $record->{$this->method}($value);
        
        $event['value'] = $value;
    }
}