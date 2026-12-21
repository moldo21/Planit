<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('usuarios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100);
            $table->string('apellidos', 150);
            $table->string('email', 150)->unique();
            $table->string('password');
            $table->unsignedBigInteger('rol_id');
            $table->boolean('esta_verificado')->default(false);
            $table->boolean('esta_activo')->default(true);
            $table->dateTime('deleted_at')->nullable();
            $table->dateTime('anonymized_at')->nullable();
            $table->integer('intentos_fallidos')->default(0);
            $table->dateTime('bloqueado_hasta')->nullable();
            $table->string('remember_token', 100)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

            $table->foreign('rol_id', 'fk_usuarios_rol')
                ->references('id')->on('roles')
                ->restrictOnDelete()->cascadeOnUpdate();
            $table->index('bloqueado_hasta', 'idx_usuarios_bloqueado_hasta');
        });

        Schema::create('usuarios_perfil', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->date('fecha_nacimiento');
            $table->string('telefono_prefijo', 10)->nullable();
            $table->string('telefono_numero', 15)->nullable();
            $table->string('pais', 100)->nullable();
            $table->string('ciudad', 100)->nullable();
            $table->string('direccion', 150)->nullable();
            $table->string('codigo_postal', 10)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

            $table->foreign('user_id', 'fk_usuarios_perfil_user')
                ->references('id')->on('usuarios')
                ->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::create('verificaciones_email', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->char('hash_codigo', 64);
            $table->dateTime('expira_en');
            $table->boolean('usado')->default(false);
            $table->unsignedInteger('intentos')->default(0);
            $table->dateTime('bloqueado_hasta')->nullable();
            $table->dateTime('ultimo_envio_en')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->foreign('user_id', 'fk_verificaciones_email_user')
                ->references('id')->on('usuarios')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique('user_id', 'uq_verificaciones_email_user');
            $table->index('expira_en', 'idx_verificaciones_email_expira_en');
            $table->index('bloqueado_hasta', 'idx_verificaciones_email_bloqueado_hasta');
            $table->index('ultimo_envio_en', 'idx_verificaciones_email_ultimo_envio_en');
        });

        Schema::create('reseteos_contrasena', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->char('hash_token', 64);
            $table->dateTime('expira_en');
            $table->boolean('usado')->default(false);
            $table->unsignedInteger('intentos')->default(0);
            $table->dateTime('bloqueado_hasta')->nullable();
            $table->dateTime('ultimo_envio_en')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->foreign('user_id', 'fk_reseteos_contrasena_user')
                ->references('id')->on('usuarios')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique('user_id', 'uq_reseteos_contrasena_user');
            $table->index('expira_en', 'idx_reseteos_contrasena_expira_en');
            $table->index('bloqueado_hasta', 'idx_reseteos_contrasena_bloqueado_hasta');
            $table->index('ultimo_envio_en', 'idx_reseteos_contrasena_ultimo_envio_en');
        });

        Schema::create('historial_contrasenas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('hash_contrasena', 255);
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->foreign('user_id', 'fk_historial_contrasenas_user')
                ->references('id')->on('usuarios')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->index('user_id', 'idx_historial_contrasenas_user');
            $table->index(['user_id', 'created_at'], 'idx_historial_contrasenas_user_created');
        });

        Schema::create('bajas_cuenta', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->enum('motivo', ['problemas_web', 'atencion_cliente', 'no_necesito', 'otro']);
            $table->text('comentario')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->foreign('user_id', 'fk_bajas_cuenta_user')
                ->references('id')->on('usuarios')
                ->restrictOnDelete()->cascadeOnUpdate();
            $table->index('user_id', 'idx_bajas_cuenta_user');
        });

        Schema::create('pasajeros_frecuentes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('nombre', 100);
            $table->string('apellidos', 150);
            $table->enum('tipo_documento', ['DNI', 'PASAPORTE'])->nullable();
            $table->string('numero_documento', 20)->nullable();
            $table->string('numero_documento_norm', 20)->nullable();
            $table->date('fecha_nacimiento');
            $table->string('pais', 100)->nullable();
            $table->boolean('favorito')->default(false);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

            $table->foreign('user_id', 'fk_pasajeros_frecuentes_user')
                ->references('id')->on('usuarios')
                ->cascadeOnDelete()->cascadeOnUpdate();
            $table->unique(['user_id', 'tipo_documento', 'numero_documento_norm'], 'uq_pf_user_doc_norm');
            $table->index('user_id', 'idx_pasajeros_frecuentes_user');
            $table->index('numero_documento_norm', 'idx_pasajeros_frecuentes_doc_norm');
        });

        Schema::create('logs_cambios', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('tabla_afectada', 100)->nullable();
            $table->enum('accion', ['INSERT', 'UPDATE', 'DELETE'])->nullable();
            $table->text('descripcion')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

            $table->index('user_id', 'idx_logs_user');
            $table->index('created_at', 'idx_logs_created_at');
            $table->foreign('user_id', 'fk_logs_user')
                ->references('id')->on('usuarios')
                ->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::table('sessions', function (Blueprint $table) {
            $table->foreign('user_id', 'fk_sessions_user')
                ->references('id')->on('usuarios')
                ->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('sessions', function (Blueprint $table) {
            $table->dropForeign('fk_sessions_user');
        });

        Schema::dropIfExists('logs_cambios');
        Schema::dropIfExists('pasajeros_frecuentes');
        Schema::dropIfExists('bajas_cuenta');
        Schema::dropIfExists('historial_contrasenas');
        Schema::dropIfExists('reseteos_contrasena');
        Schema::dropIfExists('verificaciones_email');
        Schema::dropIfExists('usuarios_perfil');
        Schema::dropIfExists('usuarios');
        Schema::dropIfExists('roles');
    }
};
