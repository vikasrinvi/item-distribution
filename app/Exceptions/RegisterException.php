<?php

namespace App\Exceptions;

use RuntimeException;

/** A rule of the register was broken. The message is shown to the user as it is. */
class RegisterException extends RuntimeException
{
    public function render($request)
    {
        return back()->withInput()->with('error', $this->getMessage());
    }

    public function report(): bool
    {
        return true;
    }
}
