<?php

namespace App\Http\Controllers;

use App\Services\BuzonDemo;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class BuzonDemoController extends Controller
{
    public function index(?string $id = null): Response
    {
        abort_unless(BuzonDemo::disponible(), 404);
        $mensajes = BuzonDemo::mensajes();
        if ($id !== null) {
            abort_unless(isset($mensajes[$id]), 404);
            $mensajes[$id]['leido'] = true;
            session(['buzon_demo' => $mensajes]);
        }

        return response()->view('buzon-demo', compact('mensajes', 'id'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function descargar(string $id): Response
    {
        $mensaje = BuzonDemo::mensajes()[$id] ?? null;
        abort_unless(isset($mensaje['pdf']), 404);
        $nombre = Str::slug(pathinfo($mensaje['archivo'] ?? '', PATHINFO_FILENAME)) ?: 'planit';

        return response(base64_decode($mensaje['pdf']), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
