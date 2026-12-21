@extends('cabecera')

@section('contenido')
<div class="row justify-content-center">
    <div class="col-12 col-xl-11">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <h2 class="fw-bold mb-1">{{ __('Gestión de usuarios') }}</h2>
                <p class="text-muted mb-0">{{ __('Módulo de superadmin para gestionar usuarios y admins.') }}</p>
            </div>
            <a href="{{ route('superadmin.usuarios.create') }}" class="btn btn-primary">
                <i class="bi bi-person-plus me-1"></i>{{ __('Crear usuario') }}
            </a>
        </div>

        <div class="card mb-4 shadow-sm border-0">
            <div class="card-body">
                <form method="GET" action="{{ route('superadmin.usuarios.index') }}" class="row g-3 align-items-end">
                    <div class="col-12 col-md-10">
                        <label for="q" class="form-label">{{ __('Buscar por nombre, apellidos o email') }}</label>
                        <input type="search" id="q" name="q" class="form-control"
                            value="@if(isset($busqueda)){{ $busqueda }}@endif" placeholder="{{ __('Ej: Juan o juan@example.com') }}">
                    </div>
                    <div class="col-12 col-md-2 d-grid gap-2">
                        <button type="submit" class="btn btn-primary">{{ __('Filtrar') }}</button>
                        <a href="{{ route('superadmin.usuarios.index') }}" class="btn btn-outline-secondary">{{ __('Limpiar') }}</a>
                    </div>
                </form>
            </div>
        </div>

        @if (session('exito'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('exito') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if ($usuarios->isEmpty())
            <div class="alert alert-info">{{ __('No hay usuarios para mostrar.') }}</div>
        @else
            <div class="table-responsive" role="region" tabindex="0" aria-label="{{ __('Gestión de usuarios') }}">
                <table class="table table-striped table-hover align-middle">
                    <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">{{ __('Nombre') }}</th>
                        <th scope="col">Email</th>
                        <th scope="col">{{ __('Rol') }}</th>
                        <th scope="col">{{ __('Activo') }}</th>
                        <th scope="col">{{ __('Verificado') }}</th>
                        <th scope="col" class="text-end">{{ __('Acciones') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($usuarios as $usuario)
                        <tr>
                            <td>{{ $usuario->id }}</td>
                            <td>{{ $usuario->nombre }} {{ $usuario->apellidos }}</td>
                            <td>{{ $usuario->email }}</td>
                            <td>@if(!is_null(optional($usuario->rol)->nombre)){{ optional($usuario->rol)->nombre }}@else - @endif</td>
                            <td>
                                @if ($usuario->esta_activo)
                                    <span class="badge text-bg-success">{{ __('Sí') }}</span>
                                @else
                                    <span class="badge text-bg-secondary">No</span>
                                @endif
                            </td>
                            <td>
                                @if ($usuario->esta_verificado)
                                    <span class="badge text-bg-success">{{ __('Sí') }}</span>
                                @else
                                    <span class="badge text-bg-secondary">No</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="{{ route('superadmin.usuarios.edit', $usuario) }}" class="btn btn-sm btn-outline-primary">{{ __('Editar') }}</a>
                                    <form method="POST" action="{{ route('superadmin.usuarios.destroy', $usuario) }}"
                                        onsubmit="return confirm(@js(__('¿Seguro que deseas eliminar este usuario?')));">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('Eliminar') }}</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-content-center mt-3">
                {{ $usuarios->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
</div>
@endsection
