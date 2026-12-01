<?php

namespace App\Exceptions;

use Illuminate\Http\Response;
use RuntimeException;

/** Pesannya tidak boleh memuat path atau kunci. */
class VaultException extends RuntimeException
{
    public function render(): Response
    {
        return response('File tidak bisa dibuka.', 500);
    }
}
