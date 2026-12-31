<?php

namespace App\Services\Chat;

class UnknownName extends \RuntimeException
{
    public function __construct(string $forModel, public string $say)
    {
        parent::__construct($forModel);
    }
}
