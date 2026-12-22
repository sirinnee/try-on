<?php

declare(strict_types=1);

namespace Confirmi\Application;

final class InvalidCredentials extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Wrong email or password.');
    }
}
