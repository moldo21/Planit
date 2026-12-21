<?php

use App\Services\AsientosService;
use App\Services\DocumentacionService;
use Tests\TestCase;

use App\Models\Reserva;

uses(TestCase::class);

test('normaliza texto con tildes y espacios', function () {
    $servicio = new DocumentacionService();


    $resultado = $servicio->normalizarTexto(' Málaga ');

    expect($resultado)->toBe('MALAGA');
});

test('valida dni correcto e incorrecto', function () {
    $servicio = new DocumentacionService();


    $dniCorrecto = $servicio->esDniValido('00000001A');
    $dniIncorrecto = $servicio->esDniValido('1234A');

    expect($dniCorrecto)->toBeTrue();
    expect($dniIncorrecto)->toBeFalse();
});

test('valida pasaporte alfanumerico en mayusculas', function () {
    $servicio = new DocumentacionService();


    $pasaporteCorrecto = $servicio->esPasaporteValido('AB123456');
    $pasaporteIncorrecto = $servicio->esPasaporteValido('ab1234');

    expect($pasaporteCorrecto)->toBeTrue();
    expect($pasaporteIncorrecto)->toBeFalse();
});

test('validar formato documento devuelve null cuando es correcto', function () {
    $servicio = new DocumentacionService();


    $errorDni = $servicio->validarFormatoDocumento('DNI', '00000001A');
    $errorPasaporte = $servicio->validarFormatoDocumento('PASAPORTE', 'AB123456');

    expect($errorDni)->toBeNull();
    expect($errorPasaporte)->toBeNull();
});

test('validar formato documento devuelve mensaje cuando es incorrecto', function () {
    app()->setLocale('es');
    $servicio = new DocumentacionService();


    $errorDni = $servicio->validarFormatoDocumento('DNI', '1234A');
    $errorPasaporte = $servicio->validarFormatoDocumento('PASAPORTE', 'ab12');

    expect($errorDni)->toContain('DNI');
    expect($errorPasaporte)->toContain('pasaporte');
});

test('tipos de documento permitidos cambian segun ruta', function () {
    $servicio = new DocumentacionService();


    $reservaSchengen = new Reserva([
        'origen' => 'Madrid',
        'destino' => 'Paris',
    ]);

    $reservaNoSchengen = new Reserva([
        'origen' => 'Madrid',
        'destino' => 'Londres',
    ]);

    $tiposSchengen = $servicio->tiposDocumentoPermitidosPorRuta($reservaSchengen);
    $tiposNoSchengen = $servicio->tiposDocumentoPermitidosPorRuta($reservaNoSchengen);

    expect($tiposSchengen)->toBe(['DNI', 'PASAPORTE']);
    expect($tiposNoSchengen)->toBe(['PASAPORTE']);
});

test('asigna automaticamente el primer asiento libre empezando por estandar', function () {
    $servicio = new AsientosService();


    // Sin ocupados: el primero debe ser 9A (primera fila estándar)
    $asiento = $servicio->asignarAsientoAutomatico([]);
    expect($asiento)->toBe('9A');

    // Con algunos estándar ocupados: salta al siguiente libre
    $asiento2 = $servicio->asignarAsientoAutomatico(['9A', '9B', '9C']);
    expect($asiento2)->toBe('9D');
});

test('lanza excepcion cuando no quedan asientos libres', function () {
    $servicio = new AsientosService();


    $asientosOcupados = [];
    foreach (range(1, 30) as $fila) {
        foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $columna) {
            $asientosOcupados[] = $fila . $columna;
        }
    }

    expect(fn () => $servicio->asignarAsientoAutomatico($asientosOcupados))
        ->toThrow(\RuntimeException::class);
});
