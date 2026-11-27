<?php
namespace Irbis\Orm\Model\Enums;

enum ModelEvent: string
{
    case BEFORE_INSERT = 'before_insert';
    case AFTER_INSERT = 'after_insert';
    case BEFORE_UPDATE = 'before_update';
    case AFTER_UPDATE = 'after_update';
    case BEFORE_DELETE = 'before_delete';
    case AFTER_DELETE = 'after_delete';
}