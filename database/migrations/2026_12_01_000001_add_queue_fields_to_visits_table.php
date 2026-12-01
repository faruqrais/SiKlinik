<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('queue_number', 20)->nullable()->index()->after('booking_code');
            $table->unsignedInteger('queue_sequence')->nullable()->after('queue_number');
            $table->timestamp('called_at')->nullable()->after('payment_status');
            $table->timestamp('completed_at')->nullable()->after('called_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropIndex(['queue_number']);
            $table->dropColumn(['queue_number', 'queue_sequence', 'called_at', 'completed_at']);
        });
    }
};
