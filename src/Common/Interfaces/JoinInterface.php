<?php
namespace Irbis\Common\Interfaces;
use Irbis\Orm\Model\Property;


interface JoinInterface
{
    /**
     * Construye un arreglo que representa la relación de join
     * con la tabla, la relación y los campos a unir.
     * Para que pueda ser procesado por el constructor SQL
     */
    public function buildJoinArray(): array;

    /**
     * Construye una propiedad que representa la relación de join
     * para ser utilizada en el backbone, preferentemente ManyToOne.
     */
    public function buildJoinProperty(): Property;
}