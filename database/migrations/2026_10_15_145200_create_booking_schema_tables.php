<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->dateTime('enlazada_en')->nullable();
            $table->string('localizador', 20)->unique();
            $table->unsignedBigInteger('vuelo_id')->nullable();
            $table->unsignedBigInteger('vuelo_vuelta_id')->nullable();
            $table->string('origen', 100);
            $table->string('destino', 100);
            $table->dateTime('fecha_salida');
            $table->dateTime('fecha_llegada');
            $table->enum('estado', ['confirmada', 'datos_pendientes', 'completada', 'cancelada_usuario', 'cancelada_aerolinea'])
                ->default('datos_pendientes');
            $table->string('plan_tarifa', 20)->default('planit_easy');
            $table->decimal('precio_total', 10, 2)->nullable();
            $table->string('email_contacto', 150);
            $table->dateTime('checkin_disponible_desde')->nullable();
            $table->dateTime('checkin_realizado_en')->nullable();
            $table->enum('checkin_estado', ['pendiente', 'confirmada'])->default('pendiente');
            $table->boolean('tarjetas_emitidas')->default(false);
            $table->dateTime('checkin_correo_intentado_en')->nullable();
            $table->enum('checkin_correo_estado', ['pendiente', 'enviado', 'fallido'])->default('pendiente');
            $table->string('checkin_correo_error', 255)->nullable();
            $table->string('equipaje_resumen', 255)->nullable();
            $table->string('asientos_resumen', 255)->nullable();
            $table->string('meteorologia_resumen', 255)->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

            $table->foreign('user_id', 'fk_reservas_user')
                ->references('id')->on('usuarios')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('vuelo_id', 'fk_reservas_vuelo_ida')
                ->references('id')->on('vuelos')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('vuelo_vuelta_id', 'fk_reservas_vuelo_vuelta')
                ->references('id')->on('vuelos')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->index('user_id', 'idx_reservas_user');
            $table->index('vuelo_id', 'idx_reservas_vuelo_ida');
            $table->index('vuelo_vuelta_id', 'idx_reservas_vuelo_vuelta');
            $table->index('estado', 'idx_reservas_estado');
            $table->index('fecha_salida', 'idx_reservas_fecha_salida');
            $table->index('plan_tarifa', 'idx_reservas_plan_tarifa');
            $table->index('checkin_disponible_desde', 'idx_reservas_checkin_desde');
            $table->index('checkin_realizado_en', 'idx_reservas_checkin_realizado');
            $table->index('checkin_estado', 'idx_reservas_checkin_estado');
            $table->index('tarjetas_emitidas', 'idx_reservas_tarjetas_emitidas');
            $table->index('checkin_correo_estado', 'idx_reservas_checkin_correo_estado');
            $table->index('enlazada_en', 'idx_reservas_enlazada_en');
            $table->index('deleted_at', 'idx_reservas_deleted_at');
        });

        Schema::create('verificaciones_enlace_reserva', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reserva_id');
            $table->unsignedBigInteger('user_id');
            $table->string('email_contacto', 150);
            $table->char('hash_token', 64);
            $table->dateTime('expira_en');
            $table->boolean('usado')->default(false);
            $table->unsignedInteger('intentos')->default(0);
            $table->dateTime('bloqueado_hasta')->nullable();
            $table->dateTime('ultimo_envio_en')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrentOnUpdate();

            $table->foreign('reserva_id', 'fk_verif_enlace_reserva_reserva')
                ->references('id')->on('reservas')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreign('user_id', 'fk_verif_enlace_reserva_user')
                ->references('id')->on('usuarios')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique('reserva_id', 'uq_verif_enlace_reserva_reserva');
            $table->index(['user_id', 'usado'], 'idx_verif_enlace_reserva_user_usado');
            $table->index('expira_en', 'idx_verif_enlace_reserva_expira_en');
            $table->index('bloqueado_hasta', 'idx_verif_enlace_reserva_bloqueado_hasta');
            $table->index('ultimo_envio_en', 'idx_verif_enlace_reserva_ultimo_envio_en');
        });

        Schema::create('reserva_pasajeros', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reserva_id');
            $table->string('nombre', 100);
            $table->string('apellidos', 150);
            $table->enum('tipo_documento', ['DNI', 'PASAPORTE'])->nullable();
            $table->string('numero_documento', 20)->nullable();
            $table->string('numero_documento_norm', 20)->nullable();
            $table->date('fecha_nacimiento')->nullable();
            $table->dateTime('checkin_confirmado_en')->nullable();
            $table->string('asiento_codigo', 10)->nullable();
            $table->dateTime('asiento_asignado_en')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

            $table->foreign('reserva_id', 'fk_reserva_pasajeros_reserva')
                ->references('id')->on('reservas')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique(['reserva_id', 'tipo_documento', 'numero_documento_norm'], 'uq_reserva_pasajeros_doc_norm');
            $table->unique(['reserva_id', 'asiento_codigo'], 'uq_reserva_pasajeros_reserva_asiento');
            $table->index('numero_documento_norm', 'idx_reserva_pasajeros_doc_norm');
            $table->index('checkin_confirmado_en', 'idx_reserva_pasajeros_checkin_confirmado');
            $table->index(['reserva_id', 'asiento_codigo'], 'idx_reserva_pasajeros_asiento');
        });

        Schema::create('checkin_eventos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reserva_id');
            $table->unsignedBigInteger('reserva_pasajero_id')->nullable();
            $table->enum('tipo', [
                'checkin_iniciado',
                'checkin_confirmado',
                'estado_actualizado',
                'tarjetas_emitidas',
                'correo_checkin_exito',
                'correo_checkin_fallo',
            ]);
            $table->enum('actor_tipo', ['usuario', 'invitado', 'sistema'])->default('sistema');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_email', 150)->nullable();
            $table->string('descripcion', 255)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->foreign('reserva_id', 'fk_checkin_evento_reserva')
                ->references('id')->on('reservas')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreign('reserva_pasajero_id', 'fk_checkin_evento_pasajero')
                ->references('id')->on('reserva_pasajeros')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('actor_user_id', 'fk_checkin_evento_actor_user')
                ->references('id')->on('usuarios')
                ->nullOnDelete()->cascadeOnUpdate();
            $table->index(['reserva_id', 'created_at'], 'idx_checkin_eventos_reserva_fecha');
            $table->index('tipo', 'idx_checkin_eventos_tipo');
        });

        Schema::create('cancelaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reserva_id');
            $table->enum('tipo', ['usuario', 'aerolinea']);
            $table->text('motivo')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('reserva_id', 'fk_cancelaciones_reserva')
                ->references('id')->on('reservas')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique('reserva_id', 'uq_cancelaciones_reserva');
        });

        Schema::create('reembolsos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reserva_id');
            $table->enum('estado', ['pendiente', 'completado', 'no_aplicable'])->default('no_aplicable');
            $table->decimal('cantidad', 10, 2)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('reserva_id', 'fk_reembolsos_reserva')
                ->references('id')->on('reservas')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique('reserva_id', 'uq_reembolsos_reserva');
        });

        Schema::create('reserva_estado_historial', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reserva_id');
            $table->string('estado_anterior', 40)->nullable();
            $table->string('estado_nuevo', 40);
            $table->string('motivo', 255)->nullable();
            $table->timestamp('changed_at')->nullable()->useCurrent();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('reserva_id', 'fk_reserva_historial_reserva')
                ->references('id')->on('reservas')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->index('reserva_id', 'idx_reserva_historial_reserva');
            $table->index('changed_at', 'idx_reserva_historial_fecha');
        });

        Schema::create('pasajeros', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reserva_id');
            $table->string('nombre', 100);
            $table->string('apellidos', 150);
            $table->date('fecha_nacimiento')->nullable();
            $table->enum('tipo', ['adulto', 'menor', 'infante', 'nino', 'bebe']);
            $table->string('documento_identidad', 50)->nullable();
            $table->string('nacionalidad', 100)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('reserva_id', 'fk_pasajeros_reserva')
                ->references('id')->on('reservas')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->index('reserva_id', 'idx_pasajeros_reserva');
        });

        Schema::create('pasajero_asiento', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pasajero_id');
            $table->unsignedBigInteger('asiento_vuelo_id');
            $table->unsignedBigInteger('vuelo_id');
            $table->enum('estado', ['pendiente', 'confirmado'])->default('pendiente');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('pasajero_id', 'fk_pasajero_asiento_pasajero')
                ->references('id')->on('pasajeros')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreign('asiento_vuelo_id', 'fk_pasajero_asiento_asiento')
                ->references('id')->on('asientos_vuelo')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreign('vuelo_id', 'fk_pasajero_asiento_vuelo')
                ->references('id')->on('vuelos')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique(['pasajero_id', 'vuelo_id'], 'uq_pasajero_asiento_pasajero_vuelo');
            $table->unique('asiento_vuelo_id', 'uq_pasajero_asiento_asiento');
        });

        Schema::create('equipajes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pasajero_id');
            $table->unsignedBigInteger('vuelo_id');
            $table->enum('tipo', ['mano', 'facturado']);
            $table->enum('peso', ['20', '25', '30'])->nullable();
            $table->integer('cantidad')->default(1);
            $table->decimal('precio', 10, 2);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('pasajero_id', 'fk_equipajes_pasajero')
                ->references('id')->on('pasajeros')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreign('vuelo_id', 'fk_equipajes_vuelo')
                ->references('id')->on('vuelos')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique(['pasajero_id', 'vuelo_id', 'tipo', 'peso'], 'uq_equipajes_pasajero_vuelo_tipo_peso');
        });

        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reserva_id');
            $table->enum('metodo', ['tarjeta', 'paypal']);
            $table->decimal('cantidad', 10, 2);
            $table->enum('estado', ['pendiente', 'completado', 'fallido'])->default('pendiente');
            $table->dateTime('fecha_pago')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->foreign('reserva_id', 'fk_pagos_reserva')
                ->references('id')->on('reservas')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->index(['reserva_id', 'estado'], 'idx_pagos_reserva_estado');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');
        Schema::dropIfExists('equipajes');
        Schema::dropIfExists('pasajero_asiento');
        Schema::dropIfExists('pasajeros');
        Schema::dropIfExists('reserva_estado_historial');
        Schema::dropIfExists('reembolsos');
        Schema::dropIfExists('cancelaciones');
        Schema::dropIfExists('checkin_eventos');
        Schema::dropIfExists('reserva_pasajeros');
        Schema::dropIfExists('verificaciones_enlace_reserva');
        Schema::dropIfExists('reservas');
    }
};
