<?php

namespace App\Exceptions;

use RuntimeException;

/** Pesannya ditampilkan ke Super Admin: tidak pernah memuat nilai dari .env. */
class EnvFileException extends RuntimeException {}
