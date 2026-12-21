<?php

namespace App\Exceptions;

use RuntimeException;

/** Una factura siempre tiene una fecha válida: sin ella no se da de alta. */
class FechaFacturaInvalidaException extends RuntimeException
{
}
