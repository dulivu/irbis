<?php
namespace Irbis\Common\Interfaces;
use Irbis\Common\Tools\Event;
use Irbis\Orm\Record;
use Irbis\Orm\Model\Property;


/**
 * Interfaz para auto registro de listeners.
 * Marca los objetos que pueden registrarse con Irbis\Common\Traits\Events::on().
 * No impone un contrato en tiempo de compilación: on() valida las propiedades
 * al registrar el listener y lanza InvalidArgumentException si no se cumplen.
 */
interface ListenerInterface
{
    /**
     * Requisitos del objeto listener (validados por on()):
     * 
     * public string $event; obligatorio, nombre no vacío del evento al que se registra
     * public int $priority; opcional, por defecto 50. Menor número = mayor prioridad
     */

    public function __invoke(Event $event): void;
}

/**
 * Ejemplo:
 * El manejador es un trait: Irbis\Common\Traits\Events
 * 
 * $manager = new ManagerObject(); // que implemente el trait Events
 * 
 * de forma tradicional:
 * $manager->on('eventName', function($params) { 'do something'; });
 * 
 * usando la interfaz:
 * $manager->on(new ListenerObject());
 * 
 * siendo:
 * class ListenerObject implements ListenerInterface {
 *     public string $event = 'eventName';
 *     public int $priority = 50;
 *     public function __invoke(Event $event) {
 *         'do something';
 *     }
 * }
 * 
 * De esta forma, el objeto listener se autogestiona
 * se autoregistra a un evento en particular
 * y se auto-ejecuta cuando el evento ocurra
 */