<?php
namespace Irbis\Orm\Model;
use Attribute;
use Irbis\Orm\Record;
use Irbis\Orm\Model\Enums\PropertyType;
use Irbis\Common\Traits\Events;
use Irbis\Common\Tools\Event;


#[Attribute(Attribute::TARGET_PROPERTY)]
class Property
{
    use Events;
    public string $name; // nombre de la propiedad, se obtiene del ReflectionProperty
    public string $label; // etiqueta de la propiedad, para interfaz de usuario
    public string $oSQL; // TODO: definición SQL de la propiedad, puede varia entre motores de bd
    public string $column; // nombre de la columna en la base de datos

    public bool $required; // true: la propiedad es obligatoria
    public bool $unique; // propiedades true se combinan con llave única
    public bool $readonly; // true: la propiedad sólo se obtiene de bd no se puede guardar
    public bool $storable; // true: la propiedad se puede almacenar en la base de datos

    public int $sequence; // ordenamiento de la propiedad
    public bool $hidden; // true: para ocultar la propiedad del getter

    public array $aplicators = []; // eventos aplicadores de la propiedad

    public function __construct (
        string $name='', string $label='', string $oSQL='', string $column='',
        bool $required=false, bool $unique=false, bool $readonly=false, 
        bool $storable=false, bool $hidden=false,
        int $sequence=100
    ) {
        $this->name = $name;
        $this->label = $label;
        $this->oSQL = $oSQL;
        $this->column = $column ?: $name;
        $this->required = $required;
        $this->unique = $unique;
        $this->readonly = $readonly;
        $this->storable = $storable;
        $this->sequence = $sequence;
        $this->hidden = $hidden;
    }

    // tipo de dato para SQL
    public function getType(): PropertyType
    {
        return PropertyType::UNKNOWN;
    }

    // se llama luego del constructor, porque el nombre de la propiedad
    // es conocido luego de construir el objeto ReflectionProperty
    public function applyProperty(string $name): void {
        $this->name = $name;
    }

    // se llama cuando se lee un valor del Record
    public function applyRead(mixed $value, Record $record): mixed
    {
        return $value;
    }

    // se llama cuando se guarda un valor en el Record
    public function applySave(mixed $value, Record $record): mixed
    {
        return $value;
    }

    // $storable=true, se llama cuando la propiedad prepara un valor para almacenar en bd
    public function applyStore(mixed $value, Record $record): mixed
    {
        return $value;
    }

    // se llama la obtener un valor del record, ejecuta lógica personalizada
    public function applyGetter(mixed $value, Record $record): mixed
    {
        if ($value !== null) {
            $event = new Event('getter');
            $this->fire($event, record: $record, property: $this, value: $value);
            $value = $event['value'];
        }

        return $value;
    }

    public function applySetter(mixed $value, Record $record): mixed
    {
        if ($value !== null) {
            $event = new Event('setter');
            $this->fire($event, record: $record, property: $this, value: $value);
            $value = $event['value'];
        }

        return $value;
    }

    public function applyDefault(Record $record): mixed
    {
        $event = new Event('default');
        $this->fire($event, record: $record, property: $this, value: null);
        $value = $event['value'];

        return $value;
    }
}