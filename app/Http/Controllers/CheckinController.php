<?php

namespace App\Http\Controllers;

use App\Models\Reserva;
use App\Models\ReservaPasajero;
use App\Services\AsientosService;
use App\Services\CheckinEventoService;
use App\Services\DocumentacionService;
use App\Services\EquipajeService;
use App\Services\MailService;
use App\Services\ProcesarCheckinService;
use App\Services\TarjetaEmbarqueService;
use App\Services\ValidacionCheckinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Throwable;

class CheckinController extends Controller
{
    public function __construct(
        private AsientosService $asientos,
        private CheckinEventoService $eventos,
        private DocumentacionService $documentacion,
        private EquipajeService $equipajes,
        private ProcesarCheckinService $procesamiento,
        private TarjetaEmbarqueService $tarjetas,
        private ValidacionCheckinService $validacion,
    ) {}

    public function show(Reserva $reserva)
    {
        $this->autorizarReservaAuth($reserva);
        $this->verificarCheckinDisponible($reserva);
        return $this->renderCheckin($reserva);
    }

    public function showInvitado(Request $request, Reserva $reserva)
    {
        if (Auth::check()) {
            return redirect()->route('checkin.show', $reserva);
        }

        $this->autorizarReservaInvitado($request, $reserva);
        $this->verificarCheckinDisponible($reserva);
        return $this->renderCheckin($reserva);
    }

    public function bloquearAsiento(Request $request, Reserva $reserva)
    {
        if (Auth::check()) {
            $this->autorizarReservaAuth($reserva);
        } else {
            $this->autorizarReservaInvitado($request, $reserva);
        }

        $this->verificarCheckinDisponible($reserva);
        $request->validate([
            'reserva_pasajero_id' => 'required|integer',
            'asiento_codigo' => 'required|string|max:10',
        ]);

        $pasajeroId = (int) $request->reserva_pasajero_id;
        $asientoCodigo = strtoupper(trim((string) $request->asiento_codigo));

        // Verificar que el pasajero pertenece a esta reserva
        $pasajero = ReservaPasajero::where('id', $pasajeroId)
            ->where('reserva_id', $reserva->id)
            ->firstOrFail();

        if ($this->validacion->esBebeEnReserva($pasajero, $reserva)) {
            return response()->json(['error' => __('Los bebés no pueden seleccionar asiento. Viajan en el regazo de uno de sus padres.')], 422);
        }

        $reservaIdsMismoVuelo = $this->asientos->reservaIdsMismoVuelo($reserva);

        // Verificar que el asiento no está ya confirmado en el mismo vuelo
        $ocupado = ReservaPasajero::whereIn('reserva_id', $reservaIdsMismoVuelo)
            ->where('asiento_codigo', $asientoCodigo)
            ->where('id', '!=', $pasajeroId)
            ->whereNotNull('asiento_codigo')
            ->exists();

        if ($ocupado) {
            return response()->json(['error' => __('El asiento ya está ocupado por otro pasajero de este vuelo.')], 409);
        }

        // Sin bloqueo temporal: la selección es local y la disponibilidad final se valida al confirmar.

        return response()->json([
            'ok' => true,
        ]);
    }

    public function store(Request $request, Reserva $reserva)
    {
        if (Auth::check()) {
            $this->autorizarReservaAuth($reserva);
        } else {
            $this->autorizarReservaInvitado($request, $reserva);
        }

        if ($reserva->checkinRealizado() && $reserva->puedeDescargarTarjetas()) {
            if (Auth::check()) {
                return redirect()->route('checkin.tarjetas', $reserva)
                    ->with('info', __('El check-in de esta reserva ya ha sido completado. Aquí puedes descargar tus tarjetas de embarque.'));
            } else {
                return redirect()->route('checkin.tarjetas.invitado', [
                    'reserva' => $reserva,
                    'localizador' => $reserva->localizador,
                    'email_contacto' => $reserva->email_contacto,
                ])
                    ->with('info', __('El check-in de esta reserva ya ha sido completado. Aquí puedes descargar tus tarjetas de embarque.'));
            }
        }

        $this->verificarCheckinDisponible($reserva);

        $pasajeros = $reserva->pasajeros()->orderBy('id')->get();
        if ($pasajeros->isEmpty()) {
            return back()->withErrors(['checkin' => __('La reserva no tiene pasajeros registrados.')]);
        }

        $fallo = $this->validacion->validar($reserva, $pasajeros, $request->all());
        if ($fallo) {
            $respuesta = back()->withErrors($fallo['errores'])->withInput();
            if (isset($fallo['paso'])) {
                $respuesta->with('checkin_step', $fallo['paso']);
            }

            return $respuesta;
        }

        $confirmado = $this->procesamiento->procesar($reserva, $pasajeros, $request->all());
        $reserva->refresh();
        if (! $reserva->puedeDescargarTarjetas()) {
            return back()->withErrors(['boarding' => __('Las tarjetas de embarque aún no están disponibles para esta reserva.')]);
        }

        if ($confirmado) {
            $pasajerosFrescos = $reserva->pasajeros()->orderBy('id')->get();
            $this->enviarCorreoTarjetas($reserva, $pasajerosFrescos);
        }

        if (Auth::check()) {
            return redirect()
                ->route('mis-reservas.index', ['tab' => 'proximas'])
                ->with('exito', __('Check-in completado. Tus tarjetas de embarque están disponibles en Mis Reservas.'));
        }

        return redirect()
            ->route('mis-viajes.index', [
                'localizador' => $reserva->localizador,
                'email_contacto' => $reserva->email_contacto,
            ])
            ->with('exito', __('Check-in completado. Tus tarjetas de embarque están disponibles.'));
    }

    public function descargarTarjetas(Reserva $reserva)
    {
        if (Auth::check()) {
            $this->autorizarReservaAuth($reserva);
        }

        return $this->descargarTarjetasEmitidas($reserva);
    }

    public function descargarTarjetasInvitado(Request $request, Reserva $reserva)
    {
        if (Auth::check()) {
            return redirect()->route('checkin.tarjetas', $reserva);
        }

        $this->autorizarReservaInvitado($request, $reserva);

        return $this->descargarTarjetasEmitidas($reserva);
    }

    private function descargarTarjetasEmitidas(Reserva $reserva): RedirectResponse|Response
    {
        if (! $reserva->puedeDescargarTarjetas()) {
            return back()->withErrors(['boarding' => __('Las tarjetas de embarque aún no están disponibles para esta reserva.')]);
        }

        $pasajeros = $reserva->pasajeros()->orderBy('id')->get();

        return $this->tarjetas->generar($reserva, $pasajeros)
            ->download($this->tarjetas->nombreArchivo($reserva));
    }

    private function renderCheckin(Reserva $reserva): \Illuminate\View\View
    {
        $pasajeros = $reserva->pasajeros()->orderBy('id')->get();
        $asientosMap = $this->asientos->mapaAsientosDisponibles($reserva);
        $tiposDocumentoPermitidos = $this->documentacion->tiposDocumentoPermitidosPorRuta($reserva);
        $documentacionMensaje = $this->documentacion->mensajeDocumentacionRuta($reserva, $tiposDocumentoPermitidos);
        $planNombre = $reserva->nombrePlanTarifa();
        $equipaje = $this->equipajes->resumenReserva($reserva);
        $preciosAsientos = AsientosService::PRECIOS;
        $precioMaleta = EquipajeService::PRECIO_CHECKIN;
        $pesoMaleta = EquipajeService::PESO_CHECKIN;

        return view('checkin.index', compact(
            'reserva',
            'pasajeros',
            'asientosMap',
            'preciosAsientos',
            'tiposDocumentoPermitidos',
            'documentacionMensaje',
            'planNombre',
            'equipaje',
            'precioMaleta',
            'pesoMaleta',
        ));
    }

    private function autorizarReservaAuth(Reserva $reserva): void
    {
        if ($reserva->user_id !== Auth::id()) {
            abort(403);
        }
    }

    private function autorizarReservaInvitado(Request $request, Reserva $reserva): void
    {
        $localizador = strtoupper(trim((string) $request->input('localizador', '')));
        $email = strtolower(trim((string) $request->input('email_contacto', '')));

        if (
            strtoupper($reserva->localizador) !== $localizador ||
            strtolower($reserva->email_contacto) !== $email
        ) {
            abort(403);
        }
    }

    private function verificarCheckinDisponible(Reserva $reserva): void
    {
        if ($reserva->checkinCerrado()) {
            abort(422, __('No es posible realizar el check-in en esta reserva.'));
        }

        if ($reserva->checkinRealizado()) {
            abort(422, __('El check-in de esta reserva ya ha sido completado.'));
        }

        if (!$reserva->checkinDisponibleAhora()) {
            abort(422, __('El check-in para esta reserva aún no está disponible.'));
        }
    }

    private function enviarCorreoTarjetas(Reserva $reserva, Collection $pasajeros): void
    {
        try {
            $pdfContent = $this->tarjetas->generar($reserva, $pasajeros)->output();

            $html = view('emails.checkin-completado', compact('reserva', 'pasajeros'))->render();

            app(MailService::class)->enviarEmail(
                $reserva->email_contacto,
                __('Check-in completado - Tarjetas de embarque (:code)', ['code' => $reserva->localizador]),
                $html,
                $pdfContent,
                $this->tarjetas->nombreArchivo($reserva),
            );

            $reserva->checkin_correo_estado = 'enviado';
            $reserva->checkin_correo_intentado_en = now();
            $reserva->checkin_correo_error = null;
            $reserva->save();

            $this->eventos->registrar($reserva->id, null, 'correo_checkin_exito', [
                'email' => $reserva->email_contacto,
            ]);
        } catch (Throwable $e) {
            $reserva->checkin_correo_estado = 'fallido';
            $reserva->checkin_correo_intentado_en = now();
            $reserva->checkin_correo_error = substr($e->getMessage(), 0, 255);
            $reserva->save();

            $this->eventos->registrar($reserva->id, null, 'correo_checkin_fallo', [
                'error' => substr($e->getMessage(), 0, 200),
            ]);
        }
    }
}
