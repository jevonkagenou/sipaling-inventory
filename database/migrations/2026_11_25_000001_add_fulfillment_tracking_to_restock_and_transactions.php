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
        Schema::table('restock_requests', function (Blueprint $table) {
            $table->timestamp('fulfilled_at')->nullable()->after('reviewed_at');
            $table->index('fulfilled_at');
        });

        Schema::table('stock_transactions', function (Blueprint $table) {
            $table->foreignUuid('restock_request_id')
                ->nullable()
                ->after('created_by')
                ->constrained('restock_requests')
                ->nullOnDelete();
            $table->unique('restock_request_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_transactions', function (Blueprint $table) {
            $table->dropForeign(['restock_request_id']);
            $table->dropUnique(['restock_request_id']);
            $table->dropColumn('restock_request_id');
        });

        Schema::table('restock_requests', function (Blueprint $table) {
            $table->dropIndex(['fulfilled_at']);
            $table->dropColumn('fulfilled_at');
        });
    }
};
