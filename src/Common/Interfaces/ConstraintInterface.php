<?php
namespace Irbis\Common\Interfaces;
use Irbis\Common\Exceptions\HttpException;
use Irbis\Http\Routing\Action;
use Irbis\Http\Request;


interface ConstraintInterface {
    public function validate (Request $request): ?HttpException;
}