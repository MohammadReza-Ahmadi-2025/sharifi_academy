<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->foreignId('receipt_file_id')
                ->nullable()
                ->after('price_amount')
                ->constrained('files')
                ->nullOnDelete();

            $table->timestamp('payment_submitted_at')
                ->nullable()
                ->after('receipt_file_id');
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('receipt_file_id');
            $table->dropColumn('payment_submitted_at');
        });
    }
};
