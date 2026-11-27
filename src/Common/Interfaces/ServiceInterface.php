<?php
namespace Irbis\Common\Interfaces;

/**
 * Un servicio debe ser una clase que encapsula lógica especifica de negocio
 * Sólo debería poder ser accedida/instanciada desde el manejador de servicios Services::instance()
 * Cada servicio mantiene una sola instancia dentro del manejador de servicios
 * 
 * Su proposito es ser accesible, global, reutilizable y reemplazable de forma transparente
 */
interface ServiceInterface {
}