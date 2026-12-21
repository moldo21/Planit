<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ciudades', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->string('pais', 120);
            $table->char('codigo_iata', 3);
            $table->string('imagen', 255)->nullable();
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->unique('codigo_iata', 'uq_ciudades_codigo_iata');
            $table->index(['nombre', 'pais'], 'idx_ciudades_nombre_pais');
        });

        Schema::create('aerolineas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->char('codigo_iata', 2)->nullable();
            $table->char('codigo_icao', 3)->nullable();
            $table->string('logotipo', 255)->nullable();
            $table->text('descripcion')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->unique('nombre', 'uq_aerolineas_nombre');
            $table->index('codigo_iata', 'idx_aerolineas_iata');
            $table->index('codigo_icao', 'idx_aerolineas_icao');
        });

        Schema::create('aeropuertos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150);
            $table->string('ciudad', 120);
            $table->string('pais', 120);
            $table->char('codigo_iata', 3);
            $table->char('codigo_icao', 4)->nullable();
            $table->unsignedBigInteger('ciudad_id')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('ciudad_id', 'fk_aeropuertos_ciudad')
                ->references('id')->on('ciudades')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->unique('codigo_iata', 'uq_aeropuertos_codigo_iata');
            $table->index('ciudad_id', 'idx_aeropuertos_ciudad_id');
        });

        Schema::create('estados_vuelo', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 50);
            $table->string('descripcion', 255)->nullable();
            $table->string('color_badge', 20)->nullable();
            $table->string('icono', 20)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->unique('nombre', 'uq_estados_vuelo_nombre');
        });

        Schema::create('rutas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('aerolinea_id')->nullable();
            $table->unsignedBigInteger('aeropuerto_origen_id');
            $table->unsignedBigInteger('aeropuerto_destino_id');
            $table->decimal('distancia_km', 10, 2)->nullable();
            $table->unsignedInteger('duracion_estimada')->nullable();
            $table->boolean('estado')->default(true);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('aerolinea_id', 'fk_rutas_aerolinea')
                ->references('id')->on('aerolineas')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('aeropuerto_origen_id', 'fk_rutas_origen')
                ->references('id')->on('aeropuertos')
                ->restrictOnDelete()->cascadeOnUpdate();
            $table->foreign('aeropuerto_destino_id', 'fk_rutas_destino')
                ->references('id')->on('aeropuertos')
                ->restrictOnDelete()->cascadeOnUpdate();
            $table->unique(['aeropuerto_origen_id', 'aeropuerto_destino_id'], 'uq_rutas_origen_destino');
        });

        Schema::create('tipos_aviones', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20);
            $table->string('modelo', 100);
            $table->string('fabricante', 100)->nullable();
            $table->unsignedInteger('capacidad_pasajeros')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('aviones', function (Blueprint $table) {
            $table->id();
            $table->string('matricula', 20);
            $table->unsignedBigInteger('tipo_avion_id')->nullable();
            $table->unsignedBigInteger('aerolinea_id')->nullable();
            $table->year('año_fabricacion')->nullable();
            $table->unsignedInteger('horas_vuelo')->default(0);
            $table->string('estado', 20)->default('activo');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('tipo_avion_id', 'fk_aviones_tipo')
                ->references('id')->on('tipos_aviones')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('aerolinea_id', 'fk_aviones_aerolinea')
                ->references('id')->on('aerolineas')
                ->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('vuelos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->nullable();
            $table->string('origen', 100)->nullable();
            $table->string('destino', 100)->nullable();
            $table->dateTime('fecha_salida');
            $table->dateTime('fecha_llegada')->nullable();
            $table->boolean('es_schengen')->default(true);
            $table->decimal('precio_base', 10, 2)->nullable();
            $table->unsignedBigInteger('origen_ciudad_id')->nullable();
            $table->unsignedBigInteger('destino_ciudad_id')->nullable();
            $table->decimal('precio', 10, 2)->default(0);
            $table->unsignedInteger('asientos_disponibles')->default(0);
            $table->boolean('activo')->default(true);
            $table->string('terminal', 20)->nullable();
            $table->string('tipo_tarifa', 20)->nullable();
            $table->string('numero_vuelo', 20)->nullable();
            $table->unsignedBigInteger('aerolinea_id')->nullable();
            $table->unsignedBigInteger('ruta_id')->nullable();
            $table->unsignedBigInteger('avion_id')->nullable();
            $table->unsignedBigInteger('estado_id')->nullable();
            $table->dateTime('hora_salida_programada')->nullable();
            $table->dateTime('hora_salida_real')->nullable();
            $table->dateTime('hora_llegada_programada')->nullable();
            $table->dateTime('hora_llegada_real')->nullable();
            $table->string('puerta_salida', 20)->nullable();
            $table->string('puerta_llegada', 20)->nullable();
            $table->string('terminal_salida', 20)->nullable();
            $table->string('terminal_llegada', 20)->nullable();
            $table->unsignedInteger('pasajeros_confirmados')->nullable();
            $table->unsignedInteger('tripulacion_cantidad')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('origen_ciudad_id', 'fk_vuelos_origen_ciudad')
                ->references('id')->on('ciudades')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('destino_ciudad_id', 'fk_vuelos_destino_ciudad')
                ->references('id')->on('ciudades')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('aerolinea_id', 'fk_vuelos_aerolinea')
                ->references('id')->on('aerolineas')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('avion_id', 'fk_vuelos_avion')
                ->references('id')->on('aviones')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('ruta_id', 'fk_vuelos_ruta')
                ->references('id')->on('rutas')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('estado_id', 'fk_vuelos_estado')
                ->references('id')->on('estados_vuelo')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->index('fecha_salida', 'idx_vuelos_fecha_salida');
            $table->index('numero_vuelo', 'idx_vuelos_numero_vuelo');
            $table->index(['origen_ciudad_id', 'destino_ciudad_id'], 'idx_vuelos_ciudad_ruta');
            $table->index(['ruta_id', 'estado_id'], 'idx_vuelos_ruta_estado');
        });

        Schema::create('ofertas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vuelo_id');
            $table->string('nombre', 150);
            $table->text('descripcion')->nullable();
            $table->decimal('descuento', 5, 2)->default(0);
            $table->decimal('precio_promocional', 10, 2);
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->unsignedInteger('cupo')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('vuelo_id', 'fk_ofertas_vuelo')
                ->references('id')->on('vuelos')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->index(['activo', 'fecha_inicio', 'fecha_fin'], 'idx_ofertas_activa_fechas');
            $table->index('vuelo_id', 'idx_ofertas_vuelo');
        });

        Schema::create('asientos_vuelo', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vuelo_id');
            $table->string('codigo', 10);
            $table->enum('tipo', ['planit_plus', 'planit_one', 'planit_space', 'estandar']);
            $table->boolean('ocupado')->default(false);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('vuelo_id', 'fk_asientos_vuelo_vuelo')
                ->references('id')->on('vuelos')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique(['vuelo_id', 'codigo'], 'uq_asientos_vuelo_codigo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asientos_vuelo');
        Schema::dropIfExists('ofertas');
        Schema::dropIfExists('vuelos');
        Schema::dropIfExists('aviones');
        Schema::dropIfExists('rutas');
        Schema::dropIfExists('tipos_aviones');
        Schema::dropIfExists('estados_vuelo');
        Schema::dropIfExists('aeropuertos');
        Schema::dropIfExists('aerolineas');
        Schema::dropIfExists('ciudades');
    }
};
