<?php

namespace App\Services;

use App\Models\Reserva;

class DocumentacionService
{
    public function validarFormatoDocumento(string $tipo, string $numNorm): ?string
    {
        if ($tipo === 'DNI') {
            if (!$this->esDniValido($numNorm)) {
                return __('El DNI debe tener 8 dígitos seguidos de 1 letra mayúscula (ejemplo: 00000001A).');
            }
        } elseif ($tipo === 'PASAPORTE') {
            if (!$this->esPasaporteValido($numNorm)) {
                return __('El pasaporte debe tener entre 6 y 15 caracteres alfanuméricos en mayúsculas.');
            }
        }
        return null;
    }

    public function esDniValido(string $dni): bool
    {
        if (strlen($dni) !== 9) {
            return false;
        }

        $numero = substr($dni, 0, 8);
        $letra = substr($dni, 8, 1);

        if (!ctype_digit($numero)) {
            return false;
        }

        return ctype_alpha($letra) && strtoupper($letra) === $letra;
    }

    public function esPasaporteValido(string $pasaporte): bool
    {
        $longitud = strlen($pasaporte);
        if ($longitud < 6 || $longitud > 15) {
            return false;
        }

        return ctype_alnum($pasaporte) && strtoupper($pasaporte) === $pasaporte;
    }

    public function tiposDocumentoPermitidosPorRuta(Reserva $reserva): array
    {
        if ($this->esRutaSchengen($reserva)) {
            return ['DNI', 'PASAPORTE'];
        }

        return ['PASAPORTE'];
    }

    public function mensajeDocumentacionRuta(Reserva $reserva, array $tipos): string
    {
        if ($this->esRutaSchengen($reserva)) {
            return __('Ruta Schengen: se admite DNI o pasaporte en vigor para todos los pasajeros.');
        }

        return __('Ruta fuera de Schengen: para este trayecto se requiere pasaporte en vigor para todos los pasajeros.');
    }

    private function esRutaSchengen(Reserva $reserva): bool
    {
        return $this->esCiudadSchengen((string) $reserva->origen)
            && $this->esCiudadSchengen((string) $reserva->destino);
    }

    private function esCiudadSchengen(string $lugar): bool
    {
        $ciudades = [
            // España
            'MADRID', 'BARCELONA', 'VALENCIA', 'SEVILLA', 'MALAGA', 'BILBAO', 'ALICANTE',
            'PALMA DE MALLORCA', 'PALMA', 'LAS PALMAS', 'GRAN CANARIA', 'TENERIFE',
            'TENERIFE NORTE', 'TENERIFE SUR', 'SANTIAGO DE COMPOSTELA', 'VIGO',
            'A CORUNA', 'LA CORUNA', 'OVIEDO', 'GIJON', 'SANTANDER', 'PAMPLONA',
            'ZARAGOZA', 'IBIZA', 'MENORCA', 'FUERTEVENTURA', 'LANZAROTE', 'LA PALMA',
            'GRANADA', 'MURCIA', 'VALLADOLID', 'SALAMANCA', 'CORDOBA', 'JEREZ',
            'REUS', 'ALMERIA', 'SAN SEBASTIAN',
            // Francia
            'PARIS', 'PARIS - ORLY', 'LYON', 'MARSELLA', 'NIZA', 'TOULOUSE',
            'BURDEOS', 'NANTES', 'ESTRASBURGO', 'BASTIA - CORSEGA',
            // Italia
            'ROMA', 'ROMA - FIUMICINO', 'MILAN', 'MILAN - LINATE', 'NAPOLES',
            'VENECIA', 'FLORENCIA', 'BOLOGNA', 'PISA', 'CATANIA', 'PALERMO', 'GENOVA',
            // Portugal
            'LISBOA', 'OPORTO', 'FARO', 'MADEIRA',
            // Alemania
            'BERLIN', 'BERLIN-BRANDENBURGO', 'MUNICH', 'FRANKFURT', 'HAMBURGO',
            'DUSSELDORF', 'STUTTGART', 'NUREMBERG', 'HANOVER',
            // Otros Schengen
            'AMSTERDAM', 'BRUSELAS', 'VIENA', 'PRAGA', 'VARSOVIA', 'BUDAPEST',
            'ATENAS', 'CRETA', 'SANTORINI', 'BUCAREST', 'BUCAREST - HENRI COANDA',
            'CLUJ-NAPOCA', 'TIMISOARA', 'IASI', 'SOFIA', 'ZURICH', 'BASILEA', 'GINEBRA',
            'COPENHAGUE', 'BILLUND', 'ESTOCOLMO', 'GOTEMBURGO',
            'OSLO', 'BERGEN', 'STAVANGER', 'TROMSO',
            'DUBROVNIK', 'SPLIT', 'MALTA', 'REIKIAVIK',
        ];

        return in_array($this->normalizarTexto($lugar), $ciudades, true);
    }

    public function normalizarTexto(string $texto): string
    {
        $upper = mb_strtoupper(trim($texto), 'UTF-8');

        return strtr($upper, [
            'Á' => 'A',
            'É' => 'E',
            'Í' => 'I',
            'Ó' => 'O',
            'Ú' => 'U',
            'Ü' => 'U',
            'Ñ' => 'N',
        ]);
    }
}
