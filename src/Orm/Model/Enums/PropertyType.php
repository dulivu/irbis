<?php
namespace Irbis\Orm\Model\Enums;


enum PropertyType: string {
    case UNKNOWN = 'unknown';
    case INTEGER = 'integer';
    case VARCHAR = 'varchar';
    case DATE = 'date';
    case DATETIME = 'datetime';
    case TIME = 'time';
    case DOUBLE = 'double';
    case DECIMAL = 'decimal';
    case TEXT = 'text';
    case JSON = 'json';
    case BLOB = 'blob';
    case ENUM = 'enum';
    case MONETARY = 'monetary';
    case BOOLEAN = 'boolean';
}