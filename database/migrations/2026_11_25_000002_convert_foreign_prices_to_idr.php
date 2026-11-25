<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Kurs konversi standar data awal dataset ritel luar negeri (GBP) ke Rupiah (IDR).
     */
    private const CONVERSION_RATE = 20000;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Konversi aman & idempoten: hanya menyentuh nilai harga skala mata uang asing (> 0 dan < 500)
        DB::transaction(function () {
            $rate = self::CONVERSION_RATE;

            DB::table('products')
                ->where('unit_price', '>', 0)
                ->where('unit_price', '<', 500)
                ->update([
                    'unit_price' => DB::raw("ROUND(unit_price * {$rate}, 0)"),
                ]);

            DB::table('stock_transaction_details')
                ->whereNotNull('unit_price')
                ->where('unit_price', '>', 0)
                ->where('unit_price', '<', 500)
                ->update([
                    'unit_price' => DB::raw("ROUND(unit_price * {$rate}, 0)"),
                ]);

            $affectedDetails = DB::table('restock_request_details')
                ->where('estimated_unit_price', '>', 0)
                ->where('estimated_unit_price', '<', 500)
                ->get(['id', 'restock_request_id']);

            if ($affectedDetails->isNotEmpty()) {
                $affectedDetailIds = $affectedDetails->pluck('id')->all();
                $affectedRequestIds = $affectedDetails->pluck('restock_request_id')->unique()->values();

                // Update harga terlebih dahulu sebelum menghitung ulang subtotal (mencegah evaluasi kiri-ke-kanan MySQL)
                DB::table('restock_request_details')
                    ->whereIn('id', $affectedDetailIds)
                    ->update([
                        'estimated_unit_price' => DB::raw("ROUND(estimated_unit_price * {$rate}, 0)"),
                    ]);

                DB::table('restock_request_details')
                    ->whereIn('id', $affectedDetailIds)
                    ->update([
                        'subtotal' => DB::raw('estimated_unit_price * requested_quantity'),
                    ]);

                foreach ($affectedRequestIds as $requestId) {
                    $newTotal = (float) DB::table('restock_request_details')
                        ->where('restock_request_id', $requestId)
                        ->sum('subtotal');

                    DB::table('restock_requests')
                        ->where('id', $requestId)
                        ->update(['total_estimated_cost' => $newTotal]);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Data migration tidak di-rollback secara aritmetika untuk menghindari distorsi harga transaksi manual.
    }
};
