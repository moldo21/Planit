<?php

namespace App\Services;

use App\Models\Reserva;
use Barryvdh\DomPDF\Facade\Pdf as PdfFacade;
use Barryvdh\DomPDF\PDF;
use Illuminate\Support\Collection;

class TarjetaEmbarqueService
{
    public function __construct(private EquipajeService $equipajes) {}

    public function generar(Reserva $reserva, Collection $pasajeros): PDF
    {
        $equipajePorPasajero = $this->equipajes->resumenReserva($reserva)['pasajeros'];

        return PdfFacade::loadView('boarding-passes', compact('reserva', 'pasajeros', 'equipajePorPasajero'))
            ->setPaper('A4', 'portrait');
    }

    public function nombreArchivo(Reserva $reserva): string
    {
        $prefijo = app()->isLocale('en') ? 'boarding-passes' : 'tarjetas-embarque';

        return "{$prefijo}-{$reserva->localizador}.pdf";
    }
}
