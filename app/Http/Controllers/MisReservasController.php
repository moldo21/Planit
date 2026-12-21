<?php

namespace App\Http\Controllers;

use App\Models\Reserva;
use App\Services\CancelacionService;
use App\Services\EquipajeService;
use App\Services\EstadoReservaService;
use App\Services\VinculacionReservaService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class MisReservasController extends Controller
{
    public function __construct(
        private CancelacionService $cancelaciones,
        private EquipajeService $equipajes,
        private EstadoReservaService $estados,
        private VinculacionReservaService $vinculaciones,
    ) {
    }

    // Listado de reservas del usuario autenticado.
    public function index(Request $request): View
    {
        $idUsuario = Auth::id();
        $ahora = Carbon::now();

        $this->estados->sincronizarCompletadas($idUsuario, $ahora);

        $filtros = [
            'localizador' => trim((string) $request->query('localizador', '')),
            'origen' => trim((string) $request->query('origen', '')),
            'destino' => trim((string) $request->query('destino', '')),
            'fecha' => trim((string) $request->query('fecha', '')),
            'reembolso_estado' => trim((string) $request->query('reembolso_estado', '')),
        ];

        $base = Reserva::query()
            ->where('user_id', $idUsuario)
            ->with([
                'vueloIda.estado', 'pasajeros:id,reserva_id,nombre,apellidos,fecha_nacimiento,asiento_codigo',
                'cancelacion:id,reserva_id,tipo,motivo,created_at',
                'reembolso:id,reserva_id,estado,cantidad,created_at',
                'historialEstados:id,reserva_id,estado_anterior,estado_nuevo,motivo,changed_at',
            ])
            ->filtrarViajes($filtros);

        [$voladas, $proximas] = (clone $base)
            ->whereNotIn('estado', ['cancelada_usuario', 'cancelada_aerolinea'])
            ->get()
            ->partition(fn (Reserva $reserva) => $reserva->estado === 'completada' || $reserva->llegadaPrevista()->lt($ahora));
        $proximas = $proximas->sortBy(fn (Reserva $reserva) => $reserva->salidaPrevista())->values();
        $voladas = $voladas->sortByDesc(fn (Reserva $reserva) => $reserva->salidaPrevista())->values();

        $canceladas = (clone $base)
            ->canceladas()
            ->porEstadoReembolso($filtros['reembolso_estado'])
            ->orderByDesc('updated_at')
            ->get();

        $reservas = $proximas->merge($voladas)->merge($canceladas);
        $reservas->load($this->datosServicios());
        $equipajes = $this->equipajes->resumenReservas($reservas);

        return view('mis-reservas', compact('proximas', 'voladas', 'canceladas', 'filtros', 'equipajes'));
    }

    // Buscador de reservas para invitados.
    public function misViajes(Request $request)
    {
        if (Auth::check()) {
            return redirect()->route('mis-reservas.index');
        }

        $filtros = [
            'localizador' => strtoupper(trim((string) $request->query('localizador', ''))),
            'email_contacto' => strtolower(trim((string) $request->query('email_contacto', ''))),
        ];

        $reserva = null;
        $tipo = null;

        // Control de intentos y bloqueo por sesion.
        $claveIntento = $filtros['localizador'] . '|' . $filtros['email_contacto'];
        $intentos = $request->session()->get('mis_viajes_intentos', []);
        if (array_key_exists($claveIntento, $intentos)) {
            $registro = $intentos[$claveIntento];
        } else {
            $registro = ['intentos' => 0, 'bloqueado_hasta' => null];
        }
        $ahora = now();

        // Si esta bloqueado, comprobar si ya paso el tiempo.
        if ($registro['bloqueado_hasta'] && $ahora->lt($registro['bloqueado_hasta'])) {
            $minRest = $ahora->diffInMinutes($registro['bloqueado_hasta']) + 1;
            return back()->withErrors([
                'mis_viajes' => trans_choice('counts.retry', (int) $minRest)
            ])->withInput();
        } elseif ($registro['bloqueado_hasta'] && $ahora->gte($registro['bloqueado_hasta'])) {
            // Si ya paso el bloqueo, reiniciar.
            $registro = ['intentos' => 0, 'bloqueado_hasta' => null];
        }

        if ($filtros['localizador'] !== '' || $filtros['email_contacto'] !== '') {
            $validador = Validator::make($filtros, [
                'localizador' => 'required|string|max:20',
                'email_contacto' => 'required|email|max:150',
            ], [
                'localizador.required' => __('El localizador es obligatorio.'),
                'email_contacto.required' => __('El email de contacto es obligatorio.'),
                'email_contacto.email' => __('El email de contacto no es válido.'),
            ]);

            if ($validador->fails()) {
                return back()->withErrors($validador)->withInput();
            }

            $reserva = Reserva::query()
                ->with([
                    'vueloIda.estado', 'pasajeros:id,reserva_id,nombre,apellidos,fecha_nacimiento,asiento_codigo',
                    'cancelacion:id,reserva_id,tipo,motivo,created_at',
                    'reembolso:id,reserva_id,estado,cantidad,created_at',
                    'historialEstados:id,reserva_id,estado_anterior,estado_nuevo,motivo,changed_at',
                ])
                ->whereRaw('UPPER(localizador) = ?', [$filtros['localizador']])
                ->whereRaw('LOWER(email_contacto) = ?', [$filtros['email_contacto']])
                ->first();

            if (!$reserva) {
                // Sumar intento
                $registro['intentos']++;
                if ($registro['intentos'] >= 3) {
                    $registro['bloqueado_hasta'] = $ahora->copy()->addMinutes(5);
                }
                $intentos[$claveIntento] = $registro;
                $request->session()->put('mis_viajes_intentos', $intentos);
                if ($registro['bloqueado_hasta']) {
                    $msg = __('Has superado el número de intentos. Intenta de nuevo en 5 minutos.');
                } else {
                    $msg = __('No encontramos ninguna reserva con ese localizador y email de contacto.');
                }
                return back()->withErrors([
                    'mis_viajes' => $msg,
                ])->withInput();
            } else {
                // Si acierta, reiniciar intentos.
                if ($registro['intentos'] > 0 || $registro['bloqueado_hasta']) {
                    $registro = ['intentos' => 0, 'bloqueado_hasta' => null];
                    $intentos[$claveIntento] = $registro;
                    $request->session()->put('mis_viajes_intentos', $intentos);
                }
            }

            // Ya no bloqueamos si esta vinculada a una cuenta.

            if (in_array($reserva->estado, ['cancelada_usuario', 'cancelada_aerolinea'], true)) {
                $tipo = 'canceladas';
            } elseif ($reserva->estado === 'completada' || $reserva->llegadaPrevista()->lt($ahora)) {
                $tipo = 'voladas';
            } else {
                $tipo = 'proximas';
            }
        }

        $reserva?->load($this->datosServicios());
        $equipaje = $reserva ? $this->equipajes->resumenReserva($reserva) : null;

        return view('mis-viajes', compact('filtros', 'reserva', 'tipo', 'equipaje'));
    }

    private function datosServicios(): array
    {
        return [
            'pagos' => fn ($query) => $query->where('estado', 'completado'),
            'checkinEventos' => fn ($query) => $query
                ->where('tipo', 'checkin_confirmado')
                ->whereNotNull('reserva_pasajero_id')
                ->orderBy('id')
                ->select(['id', 'reserva_id', 'reserva_pasajero_id', 'meta']),
        ];
    }

    public function solicitarEnlace(Request $request): RedirectResponse
    {
        $localizador = $this->localizadorEnlace($request);

        try {
            $this->vinculaciones->solicitar($localizador, Auth::id());
        } catch (DomainException $e) {
            return $this->errorEnlace($e, 'solicitar');
        }

        return back()
            ->with('enlace_exito', __('Te hemos enviado un token al email de contacto de la reserva. Introducelo para completar el enlace.'))
            ->with('enlace_modal', 'token')
            ->with('enlace_localizador', $localizador);
    }

    public function reenviarEnlace(Request $request): RedirectResponse
    {
        $localizador = $this->localizadorEnlace($request);

        try {
            $this->vinculaciones->reenviar($localizador, Auth::id());
        } catch (DomainException $e) {
            return $this->errorEnlace($e, 'token');
        }

        return back()
            ->with('enlace_exito', __('Te hemos reenviado un nuevo token al email de contacto de la reserva.'))
            ->with('enlace_modal', 'token')
            ->with('enlace_localizador', $localizador);
    }

    public function verificarEnlace(Request $request): RedirectResponse
    {
        $localizador = $this->localizadorEnlace($request, requiereToken: true);

        try {
            $this->vinculaciones->verificar($localizador, Auth::id(), trim($request->input('token_enlace')));
        } catch (DomainException $e) {
            return $this->errorEnlace($e, 'token');
        }

        return redirect()->route('mis-reservas.index')
            ->with('exito', __('Reserva enlazada correctamente a tu cuenta. Ya puedes gestionarla en Mis Reservas.'));
    }

    private function localizadorEnlace(Request $request, bool $requiereToken = false): string
    {
        $reglas = ['localizador_enlace' => 'required|string|max:20'];
        if ($requiereToken) {
            $reglas['token_enlace'] = 'required|string|max:20';
        }

        $datos = $request->validate($reglas);

        return strtoupper(trim($datos['localizador_enlace']));
    }

    private function errorEnlace(DomainException $error, string $modal): RedirectResponse
    {
        return back()
            ->withErrors(['enlace' => $error->getMessage()])
            ->withInput()
            ->with('enlace_modal', $modal);
    }

    // Cancelar reserva para usuario autenticado.
    public function cancelar(Request $request, Reserva $reserva): RedirectResponse
    {
        $this->asegurarReservaPropia($reserva);

        $request->validate([
            'motivo' => 'required|string|min:3|max:255',
        ]);

        try {
            $mensaje = $this->cancelaciones->cancelar($reserva, trim($request->motivo), esInvitado: false);
        } catch (DomainException $e) {
            return back()->withErrors(['cancelacion' => $e->getMessage()]);
        }

        return back()->with('exito', __('Reserva cancelada correctamente. :refund', ['refund' => $mensaje]));
    }

    // Redirigir al flujo de check-in de usuario.
    public function realizarCheckin(Reserva $reserva)
    {
        $this->asegurarReservaPropia($reserva);

        if (!$reserva->checkinDisponibleAhora()) {
            return back()->withErrors([
                'checkin' => __('No es posible realizar el check-in en esta reserva.'),
            ]);
        }

        return redirect()->route('checkin.show', $reserva);
    }

    // Redirigir al flujo de check-in de invitado.
    public function realizarCheckinInvitado(Request $request, Reserva $reserva)
    {
        if (Auth::check()) {
            return redirect()->route('mis-reservas.index');
        }

        $credenciales = $this->extraerCredencialesInvitado($request);
        if (!$this->reservaCoincideConCredenciales($reserva, $credenciales)) {
            return back()->withErrors([
                'mis_viajes' => __('No tienes permiso para gestionar esta reserva con esos datos de contacto.'),
            ])->withInput();
        }

        if (!$reserva->checkinDisponibleAhora()) {
            return back()->withErrors([
                'checkin' => __('No es posible realizar el check-in en esta reserva.'),
            ])->withInput();
        }

        return redirect()->route('checkin.show.invitado', [
            'reserva' => $reserva,
            'localizador' => $credenciales['localizador'],
            'email_contacto' => $credenciales['email_contacto'],
        ]);
    }

    // Cancelar reserva para invitado.
    public function cancelarInvitado(Request $request, Reserva $reserva): RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('mis-reservas.index');
        }

        $request->validate([
            'localizador' => 'required|string|max:20',
            'email_contacto' => 'required|email|max:150',
            'motivo' => 'required|string|min:3|max:255',
        ]);

        $credenciales = $this->extraerCredencialesInvitado($request);
        if (!$this->reservaCoincideConCredenciales($reserva, $credenciales)) {
            return back()->withErrors([
                'mis_viajes' => __('No tienes permiso para gestionar esta reserva con esos datos de contacto.'),
            ])->withInput();
        }

        try {
            $mensaje = $this->cancelaciones->cancelar($reserva, trim($request->motivo), esInvitado: true);
        } catch (DomainException $e) {
            return back()->withErrors(['cancelacion' => $e->getMessage()])->withInput();
        }

        return redirect()->route('mis-viajes.index', [
            'localizador' => $credenciales['localizador'],
            'email_contacto' => $credenciales['email_contacto'],
        ])->with('exito', __('Reserva cancelada correctamente. :refund', ['refund' => $mensaje]));
    }

    private function asegurarReservaPropia(Reserva $reserva): void
    {
        if ((int) $reserva->user_id !== (int) Auth::id()) {
            abort(403);
        }
    }

    private function extraerCredencialesInvitado(Request $request): array
    {
        return [
            'localizador' => strtoupper(trim((string) $request->input('localizador', $request->query('localizador', '')))),
            'email_contacto' => strtolower(trim((string) $request->input('email_contacto', $request->query('email_contacto', '')))),
        ];
    }

    private function reservaCoincideConCredenciales(Reserva $reserva, array $credenciales): bool
    {
        return strtoupper((string) $reserva->localizador) === $credenciales['localizador']
            && strtolower((string) $reserva->email_contacto) === $credenciales['email_contacto'];
    }
}
