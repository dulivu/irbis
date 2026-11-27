<?php
namespace Irbis\Common\Interfaces;
use Irbis\Http\Response;


interface EmitterInterface 
{
    public function assert(Response $response): void;
    public function emit(Response $response): void;
}