<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('system_diagnostics', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->string('component', 64)->index();
            $table->string('status', 32);
            $table->json('metadata')->nullable();
            $table->timestamp('checked_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_diagnostics');
    }
};
