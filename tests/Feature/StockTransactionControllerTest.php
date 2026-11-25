<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockTransaction;
use App\Models\StockTransactionDetail;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTransactionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected User $staff;

    protected User $manager;

    protected Category $category;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->staff = User::where('email', 'staf@sipaling.com')->first();
        $this->manager = User::where('email', 'manajer@sipaling.com')->first();

        $this->category = Category::create([
            'name' => 'Elektronik & Periferal',
            'slug' => 'elektronik-periferal',
            'description' => 'Kategori perangkat elektronik.',
        ]);

        $this->product = Product::create([
            'sku' => 'MON-SAMSUNG-27',
            'name' => 'Monitor Samsung 27 Curved',
            'category_id' => $this->category->id,
            'unit' => 'unit',
            'unit_price' => 3200000,
            'current_stock' => 15,
            'minimum_stock' => 3,
        ]);
    }

    public function test_guest_cannot_access_transactions_routes(): void
    {
        $this->get('/transactions')->assertRedirect('/login');
        $this->get('/transactions/inbound')->assertRedirect('/login');
        $this->get('/transactions/outbound')->assertRedirect('/login');
    }

    public function test_staff_can_view_transactions_index_and_create_pages(): void
    {
        $this->actingAs($this->staff)->get('/transactions')->assertOk();
        $this->actingAs($this->staff)->get('/transactions/inbound')->assertOk();
        $this->actingAs($this->staff)->get('/transactions/outbound')->assertOk();
    }

    public function test_staff_can_store_inbound_transaction_and_increments_stock(): void
    {
        $payload = [
            'reference_no' => 'TRX-IN-TEST-001',
            'transaction_date' => now()->toDateString(),
            'party_name' => 'PT Samsung Electronics',
            'notes' => 'Penerimaan batch 1',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 10,
                    'unit_price' => 3200000,
                ],
            ],
        ];

        $response = $this->actingAs($this->staff)->post('/transactions/inbound', $payload);

        $response->assertRedirect('/transactions');
        $response->assertSessionHas('success');

        $this->product->refresh();
        $this->assertSame(25, $this->product->current_stock); // 15 + 10

        $this->assertDatabaseHas('stock_transactions', [
            'reference_no' => 'TRX-IN-TEST-001',
            'type' => 'inbound',
        ]);
    }

    public function test_staff_can_store_outbound_transaction_and_decrements_stock(): void
    {
        $payload = [
            'reference_no' => 'TRX-OUT-TEST-001',
            'transaction_date' => now()->toDateString(),
            'party_name' => 'Divisi Desain Multimedia',
            'notes' => 'Pengadaan monitor divisi',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 5,
                    'unit_price' => 3200000,
                ],
            ],
        ];

        $response = $this->actingAs($this->staff)->post('/transactions/outbound', $payload);

        $response->assertRedirect('/transactions');
        $response->assertSessionHas('success');

        $this->product->refresh();
        $this->assertSame(10, $this->product->current_stock); // 15 - 5

        $this->assertDatabaseHas('stock_transactions', [
            'reference_no' => 'TRX-OUT-TEST-001',
            'type' => 'outbound',
        ]);
    }

    public function test_outbound_store_fails_and_rolls_back_when_stock_is_insufficient(): void
    {
        $payload = [
            'reference_no' => 'TRX-OUT-EXCEED-001',
            'transaction_date' => now()->toDateString(),
            'party_name' => 'Divisi Finance',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 50, // Melebihi stok 15!
                ],
            ],
        ];

        $response = $this->actingAs($this->staff)->post('/transactions/outbound', $payload);

        $response->assertSessionHasErrors('items');

        // Stok tidak boleh berkurang
        $this->product->refresh();
        $this->assertSame(15, $this->product->current_stock);

        // Header transaksi tidak boleh tersimpan
        $this->assertDatabaseMissing('stock_transactions', [
            'reference_no' => 'TRX-OUT-EXCEED-001',
        ]);
    }

    public function test_staff_can_filter_transactions_by_type_and_date_range(): void
    {
        $tx1 = StockTransaction::create([
            'reference_no' => 'TRX-FILTER-001',
            'type' => 'inbound',
            'transaction_date' => '2026-10-01 10:00:00',
            'created_by' => $this->staff->id,
        ]);

        $tx2 = StockTransaction::create([
            'reference_no' => 'TRX-FILTER-002',
            'type' => 'outbound',
            'transaction_date' => '2026-10-15 14:00:00',
            'created_by' => $this->staff->id,
        ]);

        $tx3 = StockTransaction::create([
            'reference_no' => 'TRX-FILTER-003',
            'type' => 'inbound',
            'transaction_date' => '2026-10-25 09:00:00',
            'created_by' => $this->staff->id,
        ]);

        // Filter by date range: 2026-10-10 to 2026-10-20 -> should only find tx2
        $response = $this->actingAs($this->staff)->get('/transactions?start_date=2026-10-10&end_date=2026-10-20');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Transactions/Index')
            ->where('filters.start_date', '2026-10-10')
            ->where('filters.end_date', '2026-10-20')
            ->has('transactions.data', 1)
            ->where('transactions.data.0.reference_no', 'TRX-FILTER-002')
        );

        // Filter by type: inbound and date range: 2026-10-01 to 2026-10-30 -> should find tx1 and tx3
        $response2 = $this->actingAs($this->staff)->get('/transactions?type=inbound&start_date=2026-10-01&end_date=2026-10-30');
        $response2->assertOk();
        $response2->assertInertia(fn ($page) => $page
            ->has('transactions.data', 2)
        );
    }

    public function test_authorized_user_can_download_receipt_pdf(): void
    {
        $transaction = StockTransaction::create([
            'reference_no' => 'TRX-IN-PDF-001',
            'type' => 'inbound',
            'transaction_date' => now(),
            'party_name' => 'PT Distributor Utama',
            'notes' => 'Catatan pengujian PDF',
            'created_by' => $this->staff->id,
        ]);

        StockTransactionDetail::create([
            'stock_transaction_id' => $transaction->id,
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_price' => 3200000,
            'notes' => 'Kondisi barang baik',
        ]);

        $response = $this->actingAs($this->staff)->get("/transactions/{$transaction->id}/receipt");

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_authorized_user_can_batch_download_receipt_pdf(): void
    {
        $tx1 = StockTransaction::create([
            'reference_no' => 'TRX-IN-BATCH-001',
            'type' => 'inbound',
            'transaction_date' => now(),
            'party_name' => 'Supplier A',
            'created_by' => $this->staff->id,
        ]);
        StockTransactionDetail::create([
            'stock_transaction_id' => $tx1->id,
            'product_id' => $this->product->id,
            'quantity' => 5,
            'unit_price' => 100000,
        ]);

        $tx2 = StockTransaction::create([
            'reference_no' => 'TRX-OUT-BATCH-002',
            'type' => 'outbound',
            'transaction_date' => now(),
            'party_name' => 'Toko B',
            'created_by' => $this->staff->id,
        ]);
        StockTransactionDetail::create([
            'stock_transaction_id' => $tx2->id,
            'product_id' => $this->product->id,
            'quantity' => 2,
            'unit_price' => 100000,
        ]);

        $response = $this->actingAs($this->staff)->get("/transactions/batch-receipt?ids[]={$tx1->id}&ids[]={$tx2->id}");

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_batch_receipt_pdf_requires_valid_ids(): void
    {
        $response = $this->actingAs($this->staff)->get('/transactions/batch-receipt');
        $response->assertSessionHasErrors('ids');
    }

    public function test_staff_inbound_create_receives_approved_restocks_and_preselected_restock_id(): void
    {
        $manager = User::whereHas('roles', fn ($q) => $q->where('name', 'manajer-operasional'))->first() ?? $this->manager;
        $restock = \App\Models\RestockRequest::create([
            'request_no' => 'REQ-TEST-APP-001',
            'requested_by' => $manager->id,
            'status' => 'approved',
            'total_estimated_cost' => 100000,
        ]);

        \App\Models\RestockRequestDetail::create([
            'restock_request_id' => $restock->id,
            'product_id' => $this->product->id,
            'requested_quantity' => 10,
            'approved_quantity' => 10,
            'estimated_unit_price' => 10000,
            'subtotal' => 100000,
        ]);

        $response = $this->actingAs($this->staff)->get("/transactions/inbound?restock_id={$restock->id}");

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Transactions/InboundCreate')
            ->has('approvedRestocks')
            ->where('preselectedRestockId', $restock->id)
        );
    }

    public function test_inbound_from_approved_restock_marks_fulfilled_removes_from_dropdown_and_blocks_resubmission(): void
    {
        $restock = \App\Models\RestockRequest::create([
            'request_no' => 'REQ-TEST-CLOSED-001',
            'requested_by' => $this->manager->id,
            'status' => 'approved',
            'reviewed_at' => now(),
            'total_estimated_cost' => 32000000,
        ]);

        \App\Models\RestockRequestDetail::create([
            'restock_request_id' => $restock->id,
            'product_id' => $this->product->id,
            'requested_quantity' => 10,
            'approved_quantity' => 10,
            'estimated_unit_price' => 3200000,
            'subtotal' => 32000000,
        ]);

        // 1. Sebelum diproses, berkas tampil pada dropdown Inbound
        $this->actingAs($this->staff)
            ->get('/transactions/inbound')
            ->assertInertia(fn ($page) => $page->has('approvedRestocks', 1));

        // 2. Submit Inbound pertama sukses
        $payload = [
            'reference_no' => 'TRX-IN-LOCK-001',
            'transaction_date' => now()->toDateTimeString(),
            'party_name' => 'PT Samsung Official',
            'restock_request_id' => $restock->id,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 10,
                    'unit_price' => 3200000,
                ],
            ],
        ];

        $this->actingAs($this->staff)
            ->post('/transactions/inbound', $payload)
            ->assertRedirect('/transactions')
            ->assertSessionHas('success');

        $this->assertSame(25, $this->product->fresh()->current_stock);
        $this->assertNotNull($restock->fresh()->fulfilled_at);

        // 3. Setelah diproses, berkas hilang dari dropdown & URL preselect memberi tanda preselectedFulfilled
        $this->actingAs($this->staff)
            ->get('/transactions/inbound')
            ->assertInertia(fn ($page) => $page->has('approvedRestocks', 0));

        $this->actingAs($this->staff)
            ->get("/transactions/inbound?restock_id={$restock->id}")
            ->assertInertia(fn ($page) => $page
                ->has('approvedRestocks', 0)
                ->where('preselectedRestockId', null)
                ->where('preselectedFulfilled', true)
            );

        // 4. Submit ulang berkas yang sama wajib ditolak & stok tidak bertambah
        $payload['reference_no'] = 'TRX-IN-LOCK-002';
        $this->actingAs($this->staff)
            ->post('/transactions/inbound', $payload)
            ->assertSessionHasErrors('restock_request_id');

        $this->assertSame(25, $this->product->fresh()->current_stock);
    }

    public function test_inbound_from_approved_restock_rejects_tampered_quantity_price_or_items(): void
    {
        $otherProduct = Product::create([
            'sku' => 'KBD-LOGI-01',
            'name' => 'Keyboard Mechanical',
            'category_id' => $this->category->id,
            'unit' => 'unit',
            'unit_price' => 500000,
            'current_stock' => 20,
            'minimum_stock' => 5,
        ]);

        $restock = \App\Models\RestockRequest::create([
            'request_no' => 'REQ-TEST-TAMPER-001',
            'requested_by' => $this->manager->id,
            'status' => 'approved',
            'reviewed_at' => now(),
            'total_estimated_cost' => 16000000,
        ]);

        \App\Models\RestockRequestDetail::create([
            'restock_request_id' => $restock->id,
            'product_id' => $this->product->id,
            'requested_quantity' => 5,
            'approved_quantity' => 5,
            'estimated_unit_price' => 3200000,
            'subtotal' => 16000000,
        ]);

        // A. Coba manipulasi kuantitas (5 -> 50)
        $this->actingAs($this->staff)->post('/transactions/inbound', [
            'reference_no' => 'TRX-TAMPER-QTY',
            'transaction_date' => now()->toDateTimeString(),
            'restock_request_id' => $restock->id,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 50,
                    'unit_price' => 3200000,
                ],
            ],
        ])->assertSessionHasErrors('items');

        // B. Coba mark-up harga beli (3.200.000 -> 9.000.000)
        $this->actingAs($this->staff)->post('/transactions/inbound', [
            'reference_no' => 'TRX-TAMPER-PRICE',
            'transaction_date' => now()->toDateTimeString(),
            'restock_request_id' => $restock->id,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 5,
                    'unit_price' => 9000000,
                ],
            ],
        ])->assertSessionHasErrors('items');

        // C. Coba sisipkan SKU tambahan di luar ACC Komisaris
        $this->actingAs($this->staff)->post('/transactions/inbound', [
            'reference_no' => 'TRX-TAMPER-SKU',
            'transaction_date' => now()->toDateTimeString(),
            'restock_request_id' => $restock->id,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 5,
                    'unit_price' => 3200000,
                ],
                [
                    'product_id' => $otherProduct->id,
                    'quantity' => 10,
                    'unit_price' => 500000,
                ],
            ],
        ])->assertSessionHasErrors('items');

        // Pastikan stok dan status fulfilled tidak tersentuh sama sekali
        $this->assertSame(15, $this->product->fresh()->current_stock);
        $this->assertSame(20, $otherProduct->fresh()->current_stock);
        $this->assertNull($restock->fresh()->fulfilled_at);
    }
}
