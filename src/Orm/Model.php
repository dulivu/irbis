<?php
namespace Irbis\Orm;
use Irbis\Orm\Model\Properties\Integer;
use Irbis\Orm\Model\Attributes\DefaultValue;
use Irbis\Orm\Model\Attributes\RetrieveId;


// Modelo base, los nuevos modelos deben extender esta clase
class Model {
    const NOID = -1;

    #[Integer(readonly:true, sequence: 1, oSQL: ':ID')]
    #[DefaultValue(Model::NOID)]
    #[RetrieveId(Model::NOID)]
    public $id;
}