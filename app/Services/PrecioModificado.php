<?php

namespace App\Services;

use DomainException;

class PrecioModificado extends DomainException
{
    public function __construct(public int $nuevoTotalCentimos)
    {
        parent::__construct(__('El precio de tu reserva ha cambiado.'));
    }
}
