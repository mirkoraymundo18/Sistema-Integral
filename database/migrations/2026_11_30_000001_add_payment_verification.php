<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('lot_payments', function (Blueprint $table) {
            $table->dropUnique(['lot_sale_id', 'metodo', 'referencia']);
            $table->string('estado', 16)->default('CONFIRMADO')->index();
            $table->string('banco', 100)->nullable();
            $table->string('cuenta_destino', 100)->nullable();
            $table->string('clave_operacion', 64)->nullable()->unique();
            $table->longText('sustento_contenido')->nullable();
            $table->string('sustento_tipo', 50)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('motivo_rechazo', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lot_payments', function (Blueprint $table) {
            $table->dropForeign(['reviewed_by']);
            $table->dropUnique(['clave_operacion']);
            $table->dropIndex(['estado']);
            $table->dropColumn(['estado', 'banco', 'cuenta_destino', 'clave_operacion', 'sustento_contenido', 'sustento_tipo', 'reviewed_by', 'reviewed_at', 'motivo_rechazo']);
            $table->unique(['lot_sale_id', 'metodo', 'referencia']);
        });
    }
};
