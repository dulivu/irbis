<?php
namespace Irbis\Common\Interfaces;
use Irbis\Orm\Backbone;
use Irbis\Orm\Connector;
use Irbis\Orm\Record;
use Irbis\Orm\Model\Property;

/**
 * initQueries: sentencias sql para inicializar el motor de base de datos
 * statement (false|true): si es false devuelve el string a ejectuar, si es true devuelve un array con la sentencia y los parámetros
 * order: recibirá un array de string tipo: ['columna ASC', 'otra_columna DESC']
 * allow_without_where (false): si la sentencia no contiene un where lanza un error
 * tableName: los modelos normalmente se guardan como clases ModelClass, convertir a un formato para generar tablas SQL
 * where: condiciones para filtros, se debe entregar en formato siguiente:
 *      ['columna1' => 'valor', 'columna2' => 'valor2'] => "columna1 = 'valor' AND columna2 = 'valor2'"
 *      ['id:in' => [1,2,3]] => "id IN (1,2,3)", debe poder usar operadores between, >=, >, etc.
 *      [['col1' => 'valor1', 'or', 'col2' => 'valor2'], ['col3' => 'valor3']] => "(col1 = 'valor1' OR col2 = 'valor2') AND (col3 = 'valor3')"
 *      ['col1:between' => [1, 10]] => "col1 BETWEEN 1 AND 10"
 *      y demás sentencias posibles que se deban hacer por SQL, es un traslador flexible siguiendo esa línea
 */
interface QueryInterface {
    // sentencias SQL para el arranque del motor
    public function initQueries(): array;
    // función que calcula IDs insertados
    public function insertedIds(int $last_insert_id, int $insert_row_count): array;
    // genera una setencia sql que combina el padre con la relación, para obtener ManyToMany's
    public function selectNmQuery(Record $parent, Property $relation): string;
    // genera la sentencia SQL de inserción, statement determina el tipo de respuesta
    public function insertQuery(string $table, array $fields, array $values, bool $ignore = false, bool $statement = false): string|array;
    // genera la sentencia SQL de selección, statement determina el tipo de respuesta
    public function selectQuery(string $table, array $joins = [], array $fields = ['*'], array $where = [], ?array $order = null, ?int $limit = null, ?int $offset = null, bool $statement = false): string|array;
    // genera la sentencia SQL de actualización, statement determina el tipo de respuesta
    public function updateQuery(string $table, array $set, array $where = [], bool $allow_without_where = false, bool $statement = false): string|array;
    // genera la sentencia SQL de eliminación, statement determina el tipo de respuesta
    public function deleteQuery(string $table, array $where = [], bool $allow_without_where = false, bool $statement = false): string|array;
    // vincula el modelo a la base de datos, ejecutando sentencias para creación de tablas, por eso recibe el Connector
    public function bindModel(Connector $connector, Backbone $backbone): void;
}
