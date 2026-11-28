<?php
namespace Irbis\Orm\Model\Attributes;
use Attribute;
use Irbis\Common\Interfaces\JoinInterface;
use Irbis\Orm\Model\Property;
use Irbis\Orm\Model\Attributes\DefaultValue;
use Irbis\Orm\Model\Properties\ManyToOne;


/**
 * Un Join representa una relación de tipo OneToOne
 * 1 -> 1 (activo -> pasivo) en una sola dirección, haciendo que 
 * el modelo activo se comporte como uno sólo con el modelo pasivo
 * 
 * Internamente utiliza una relación ManyToOne para hacer el JOIN
 */
#[Attribute(Attribute::TARGET_CLASS)]
class Join implements JoinInterface
{
    public readonly string $join_model; // modelo relación
    public readonly string $join_table; // tabla SQL
    public readonly string $join_relation; // nombre de campo ManyToOne a generar
    public readonly array $join_fields; // campos a unir del modelo pasivo

    public function __construct(string $join_model, string $join_relation, array $join_fields = [])
    {
        $this->join_model = $join_model;
        $this->join_table = str_camel_to_snake($join_model);
        $this->join_relation = $join_relation;
        $this->join_fields = $join_fields;
    }

    public function buildJoinArray(): array
    {
        // Las tablas declaradas aquí son nombres de modelo. El builder aplica
        // la calificación del Schema capturado por el RecordSet en ejecución.
        return [
            'type' => 'LEFT',
            'join_model' => $this->join_model,
            'table' => $this->join_table,
            'fields' => $this->join_fields,
            'relation' => $this->join_relation,
            'local' => ['table' => '{{base}}', 'column' => $this->join_relation],
            'foreign' => ['table' => $this->join_table, 'column' => 'id']
        ];
    }

    public function buildJoinProperty(): Property
    {
        $default = [];
        foreach ($this->join_fields as $field) {
            $default[$field] = "record::\${$field}";
        }

        $prop = new ManyToOne($this->join_model, hidden: true);
        $prop->applyProperty($this->join_relation);
        $prop->on(new DefaultValue($default));

        return $prop;
    }
}