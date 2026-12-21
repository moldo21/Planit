<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->enum('concepto', ['compra_inicial', 'extras_checkin'])->default('compra_inicial');
            // NULL permite conservar varios pagos históricos o intentos fallidos por reserva.
            $table->unsignedTinyInteger('extras_completados')->nullable()->virtualAs(
                "CASE WHEN concepto = 'extras_checkin' AND estado = 'completado' THEN 1 ELSE NULL END"
            );
            $table->unique(['reserva_id', 'extras_completados'], 'uq_pago_extras_checkin');
        });
    }

    public function down(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->dropUnique('uq_pago_extras_checkin');
            $table->dropColumn('extras_completados');
            $table->dropColumn('concepto');
        });
    }
};
