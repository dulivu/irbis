<?php
namespace Irbis\Common\Traits;
use Closure;
use InvalidArgumentException;
use Irbis\Common\Tools\Event;
use Irbis\Common\Interfaces\ListenerInterface;


trait Events 
{
    private array $events = [];

    public function on(string|ListenerInterface $event, ?callable $callback=null, int $priority = 50): void
    {
        if ($event instanceof ListenerInterface) {
            $name = $event->event ?? null;
            if (!is_string($name) || $name === '') {
                throw new InvalidArgumentException('Event name must be a non-empty string.');
            }

            $priority = $event->priority ?? $priority;
            if (!is_int($priority)) {
                throw new InvalidArgumentException('Event priority must be an int.');
            }

            $callback = $event;
            $event = $name;
        } elseif ($callback === null) {
            throw new InvalidArgumentException('Callback must be provided.');
        }

        $this->events[$event] = $this->events[$event] ?? [];
        $this->events[$event][] = [
            'callback' => $callback,
            'priority' => $priority
        ];
        
        usort($this->events[$event], function($a, $b) {
            return $a['priority'] <=> $b['priority'];
        });
    }

    /**
     * Se recomienda que para funciones anonimas se utilice parámetros nombrados
     * al llamar a Events::fire, para mayor claridad y evitar errores.
     * 
     * ej:
     * $this->fire('eventName', word: 'example', anotherParam: 'value');
     * 
     * Esto se documente, y que al registrar el listener se tenga en cuenta esto:
     * $this->on('eventName', function($word, $anotherParam) {
     *     // lógica del listener
     * });
     * 
     * El uso del objeto Event y ListenerInterface, se recomienda para casos donde se 
     * desee tener datos que puedan viajar entre listeners ya que el objeto pasa 
     * por referencia desde fuera del EventManager.
     */
    public function fire(string|Event $event, ...$params): void
    {
        $event = !$event instanceof Event ? new Event((string) $event) : $event;
        $event->merge($params);

        if (isset($this->events[$event->name])) {
            foreach ($this->events[$event->name] as $listener) {
                $callback = $listener['callback'];
                
                if ($callback instanceof ListenerInterface) {
                    $callback($event);
                } elseif ($callback instanceof Closure) {
                    $callback->call($this, ...(array) $event);
                } else {
                    ($callback)(...(array) $event);
                }
            }
        }
    }

    public function off(string|ListenerInterface $event, ?callable $callback = null): void
    {
        if ($event instanceof ListenerInterface) {
            $name = $event->event ?? null;
            if (!is_string($name) || $name === '') {
                throw new InvalidArgumentException('Event name must be a non-empty string.');
            }
            $callback = $event;
        }
        
        if (isset($this->events[$event])) {
            if ($callback === null) {
                unset($this->events[$event]);
            } else {
                $events = $this->events[$event];
                $events = array_filter($events, function($listener) use ($callback) {
                    return $listener['callback'] !== $callback;
                });
                $this->events[$event] = array_values($events);
                if (empty($this->events[$event])) {
                    unset($this->events[$event]);
                }
            }
        }
    }
}