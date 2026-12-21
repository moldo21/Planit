<span @class(['badge rounded-pill', 'text-bg-success' => $avion->estado === 'activo', 'text-bg-warning' => $avion->estado === 'mantenimiento', 'text-bg-secondary' => $avion->estado === 'fuera_de_servicio'])>
    {{ __($estados[$avion->estado] ?? $avion->estado) }}
</span>
