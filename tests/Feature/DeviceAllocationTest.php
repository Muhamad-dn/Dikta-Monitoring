<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\DatabaseSeeder;
use App\Models\User;
use App\Models\Device;
use App\Models\WorkOrder;
use App\Models\DeviceHistory;

class DeviceAllocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_allocate_device_directly_to_technician()
    {
        $admin = User::where('role', 'admin')->first();
        $technician = User::where('role', 'teknisi')->first();

        // Cari atau buat perangkat yang berstatus tersedia di HB JKT
        $device = Device::whereIn('stock_status', ['tersedia_hb_jkt', 'tersedia_pt', 'tersedia_hb_dikta'])->first();
        if (!$device) {
            $device = Device::create([
                'registration_number' => 'REG-ALLOC-01',
                'serial_number' => 'SN-ALLOC-01',
                'name' => 'ONT Huawei Test Alokasi',
                'brand' => 'Huawei',
                'type' => 'ONT',
                'condition' => 'baru',
                'stock_status' => 'tersedia_hb_jkt',
                'current_location' => 'Gudang HB JKT',
            ]);
        }

        $postData = [
            'technician_id' => $technician->id,
            'nojar' => 'NJR-ALOKASI-01',
            'activity' => 'PSB',
            'notes' => 'Alokasi langsung unit dari stok HB JKT ke teknisi untuk pasang baru.',
        ];

        $response = $this->actingAs($admin)->post(route('admin.devices.allocate', $device), $postData);

        $response->assertSessionHas('success');
        $device->refresh();

        $this->assertEquals('dibawa_teknisi', $device->stock_status);
        $this->assertEquals($technician->id, $device->current_technician_id);
        $this->assertStringContainsString($technician->name, $device->current_location);
        $this->assertEquals('NJR-ALOKASI-01', $device->nojar);

        // Verify WorkOrder is updated or created
        $workOrder = WorkOrder::where('nojar', 'NJR-ALOKASI-01')->first();
        $this->assertNotNull($workOrder);
        $this->assertEquals($technician->id, $workOrder->technician_id);
        $this->assertEquals('sedang_dikerjakan', $workOrder->status);

        // Verify DeviceHistory
        $history = DeviceHistory::where('device_id', $device->id)->latest()->first();
        $this->assertNotNull($history);
        $this->assertStringContainsString('Alokasi Stok', $history->action);
        $this->assertEquals($technician->id, $history->technician_id);
    }

    public function test_allocation_buttons_visible_on_stock_and_dashboard_pages()
    {
        $admin = User::where('role', 'admin')->first();

        // Pastikan ada perangkat di HB
        $device = Device::whereIn('stock_status', ['tersedia_hb_jkt', 'tersedia_pt', 'tersedia_hb_dikta'])->first();
        $this->assertNotNull($device);

        // Cek halaman Stok HB
        $stockResponse = $this->actingAs($admin)->get(route('admin.devices.stock'));
        $stockResponse->assertStatus(200);
        $stockResponse->assertSee('Alokasikan');
        $stockResponse->assertSee('Daftar Unit Tersedia di Gudang HB');

        // Cek halaman Dashboard Utama dengan filter tersedia_hb_jkt
        $dashboardResponse = $this->actingAs($admin)->get(route('admin.dashboard', ['status' => 'tersedia_hb_jkt']));
        $dashboardResponse->assertStatus(200);
        $dashboardResponse->assertSee('Alokasikan');

        // Cek halaman Detail Perangkat
        $detailResponse = $this->actingAs($admin)->get(route('admin.devices.show', $device));
        $detailResponse->assertStatus(200);
        $detailResponse->assertSee('Alokasikan ke Teknisi');
    }

    public function test_stock_page_has_customer_address_columns_and_search_feature()
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin)->get(route('admin.devices.stock'));
        $response->assertStatus(200);

        // Pastikan kolom No. Registrasi, Nama Perangkat, dan Area muncul di tabel
        $response->assertSee('No. Registrasi');
        $response->assertSee('Nama Perangkat');
        $response->assertSee('Area');
        $response->assertDontSee('<th class="px-5 py-3.5">Pelanggan</th>', false);
        $response->assertDontSee('<th class="px-5 py-3.5">Alamat</th>', false);
        $response->assertDontSee('<th class="px-5 py-3.5">Lokasi Penyimpanan</th>', false);
        $response->assertDontSee('<th class="px-5 py-3.5">Serial Number</th>', false);
        $response->assertDontSee('<th class="px-5 py-3.5">Kondisi</th>', false);
        $response->assertDontSee('Rekapitulasi Kategori Perangkat');

        // Pastikan input pencarian No. Registrasi / Nojar / Area ada
        $response->assertSee('Cari No. Registrasi, NOJAR, Nama Perangkat, atau Area');
        $response->assertSee('name="search"', false);
    }

    public function test_stock_page_search_filters_devices_by_registration_number()
    {
        $admin = User::where('role', 'admin')->first();

        // Buat dua perangkat khusus untuk pengetesan pencarian
        $deviceA = Device::create([
            'registration_number' => 'REG-FIND-ABC',
            'serial_number' => 'SN-FIND-ABC',
            'name' => 'Device Khusus ABC',
            'brand' => 'Huawei',
            'type' => 'ONT',
            'condition' => 'baru',
            'stock_status' => 'tersedia_hb_dikta',
            'customer_name' => 'Klien PT Alpha',
            'address' => 'Jl. Sudirman No. 10',
            'current_location' => 'Gudang HB Dikta',
        ]);

        $deviceB = Device::create([
            'registration_number' => 'REG-FIND-XYZ',
            'serial_number' => 'SN-FIND-XYZ',
            'name' => 'Device Khusus XYZ',
            'brand' => 'ZTE',
            'type' => 'Router',
            'condition' => 'baru',
            'stock_status' => 'tersedia_hb_dikta',
            'customer_name' => 'Klien PT Beta',
            'address' => 'Jl. Thamrin No. 20',
            'current_location' => 'Gudang HB Dikta',
        ]);

        // Cari dengan query REG-FIND-ABC
        $searchResponse = $this->actingAs($admin)->get(route('admin.devices.stock', ['search' => 'REG-FIND-ABC']));
        $searchResponse->assertStatus(200);
        $searchResponse->assertSee('REG-FIND-ABC');
        $searchResponse->assertSee('Klien PT Alpha');
        $searchResponse->assertDontSee('REG-FIND-XYZ');

        // Cari dengan query nama pelanggan
        $searchCustomer = $this->actingAs($admin)->get(route('admin.devices.stock', ['search' => 'PT Beta']));
        $searchCustomer->assertStatus(200);
        $searchCustomer->assertSee('REG-FIND-XYZ');
        $searchCustomer->assertSee('Klien PT Beta');
        $searchCustomer->assertDontSee('REG-FIND-ABC');
    }

    public function test_admin_can_allocate_with_customer_and_address_from_stock()
    {
        $admin = User::where('role', 'admin')->first();
        $technician = User::where('role', 'teknisi')->first();

        $device = Device::create([
            'registration_number' => 'REG-CUST-99',
            'serial_number' => 'SN-CUST-99',
            'name' => 'GPOn Baru HB Dikta',
            'brand' => 'Fiberhome',
            'type' => 'ONT',
            'condition' => 'baru',
            'stock_status' => 'tersedia_hb_dikta',
            'current_location' => 'Gudang HB Dikta',
        ]);

        $postData = [
            'technician_id' => $technician->id,
            'nojar' => 'NJR-CUST-99',
            'customer_name' => 'Bank Mandiri Cabang Utama',
            'address' => 'Jl. Gatot Subroto Kav. 36-38, Jakarta',
            'activity' => 'PSB',
            'notes' => 'Alokasi stok HB Dikta lengkap data pelanggan.',
        ];

        $response = $this->actingAs($admin)->post(route('admin.devices.allocate', $device), $postData);
        $response->assertSessionHas('success');

        $device->refresh();
        $this->assertEquals('dibawa_teknisi', $device->stock_status);
        $this->assertEquals('Bank Mandiri Cabang Utama', $device->customer_name);
        $this->assertEquals('Jl. Gatot Subroto Kav. 36-38, Jakarta', $device->address);
        $this->assertEquals('NJR-CUST-99', $device->nojar);

        // Verify WorkOrder
        $workOrder = WorkOrder::where('nojar', 'NJR-CUST-99')->first();
        $this->assertNotNull($workOrder);
        $this->assertEquals('Bank Mandiri Cabang Utama', $workOrder->customer_name);
        $this->assertEquals('Jl. Gatot Subroto Kav. 36-38, Jakarta', $workOrder->location_address);
    }

    public function test_live_sync_version_changes_immediately_after_device_allocation()
    {
        $admin = User::where('role', 'admin')->first();
        $technician = User::where('role', 'teknisi')->first();

        $device = Device::create([
            'registration_number' => 'REG-SYNC-01',
            'serial_number' => 'SN-SYNC-01',
            'name' => 'ONT Live Sync Test',
            'brand' => 'ZTE',
            'type' => 'ONT',
            'condition' => 'baru',
            'stock_status' => 'tersedia_hb_dikta',
            'current_location' => 'Gudang HB Dikta',
        ]);

        // 1. Cek versi sebelum alokasi sebagai teknisi
        $beforeRes = $this->actingAs($technician)->getJson(route('live-sync.version'));
        $beforeRes->assertStatus(200);
        $versionBefore = $beforeRes->json('version');
        $this->assertNotEmpty($versionBefore);

        // 2. Admin melakukan alokasi perangkat ke teknisi
        $this->actingAs($admin)->post(route('admin.devices.allocate', $device), [
            'technician_id' => $technician->id,
            'nojar' => 'NJR-SYNC-01',
            'customer_name' => 'PT Live Sync',
            'address' => 'Jl. Sudirman No. 1',
            'activity' => 'PSB',
        ])->assertSessionHas('success');

        // 3. Cek versi setelah alokasi: harus langsung berubah agar UI teknisi otomatis ter-update
        $afterRes = $this->actingAs($technician)->getJson(route('live-sync.version'));
        $afterRes->assertStatus(200);
        $versionAfter = $afterRes->json('version');
        $this->assertNotEquals($versionBefore, $versionAfter);
    }

    public function test_returning_device_to_stock_hb_clears_customer_name_nojar_and_active_wo()
    {
        $admin = User::where('role', 'admin')->first();
        $technician = User::where('role', 'teknisi')->first();

        $device = Device::create([
            'registration_number' => 'REG-CLR-01',
            'serial_number' => 'SN-CLR-01',
            'name' => 'Fortigate 40F Test',
            'brand' => 'Fortinet',
            'type' => 'Firewall',
            'condition' => 'baru',
            'stock_status' => 'tersedia_hb_jkt',
            'current_location' => 'Gudang HB JKT',
        ]);

        // 1. Admin alokasikan ke teknisi dengan NOJAR & Nama Pelanggan
        $this->actingAs($admin)->post(route('admin.devices.allocate', $device), [
            'technician_id' => $technician->id,
            'nojar' => '20261277189',
            'customer_name' => 'BANK BRI',
            'address' => 'Jl. Jend. Sudirman',
            'activity' => 'PSB',
        ])->assertSessionHas('success');

        $device->refresh();
        $this->assertEquals('20261277189', $device->nojar);
        $this->assertEquals('BANK BRI', $device->customer_name);

        // 2. Teknisi mengembalikan perangkat ke Gudang HB JKT via updateFieldStatus
        $this->actingAs($technician)->post(route('technician.devices.update-status'), [
            'device_id' => $device->id,
            'status' => 'DIBAWA KEMBALI KE HB JKT',
            'nojar' => '20261277189',
            'current_location' => 'BANK BRI',
            'notes' => 'Batal pasang, kembali ke stok HB JKT',
        ])->assertSessionHas('success');

        $device->refresh();
        $this->assertEquals('tersedia_hb_jkt', $device->stock_status);
        $this->assertNull($device->current_technician_id);
        $this->assertNull($device->nojar);
        $this->assertNull($device->customer_name);
        $this->assertNull($device->address);
        $this->assertNull($device->activity);
        $this->assertNull($device->activeWorkOrder);
    }

    public function test_technician_registering_device_for_psb_creates_notification_for_admin_and_coordinator_with_hub_choice()
    {
        $technician = User::where('role', 'teknisi')->first();
        $admin = User::where('role', 'admin')->first();
        $coordinator = User::where('role', 'koordinator')->first();

        // Pastikan halaman create menampilkan pilihan HB JKT dan HB CKR tanpa disembunyikan khusus Spare Dikta
        $createPage = $this->actingAs($technician)->get(route('technician.devices.create'));
        $createPage->assertStatus(200);
        $createPage->assertSee('Gudang HB JKT');
        $createPage->assertSee('Gudang HB CKR');
        $createPage->assertDontSee('x-show="selectedActivity === \'Spare Dikta\'" class="p-5', false);

        // Teknisi mendaftarkan perangkat baru dari Lintasarta untuk aktivitas PSB dengan pilihan Stok HB CKR
        $this->actingAs($technician)->post(route('technician.devices.store'), [
            'registration_number' => 'REG-LINTAS-PSB-01',
            'name' => 'Modem Lintasarta PSB',
            'area' => 'BWA',
            'nojar' => 'NJR-LINTAS-01',
            'customer_name' => 'PT Padel Indonesia',
            'address' => 'Jl. Kemang Selatan',
            'activity' => 'PSB',
            'warehouse_hub' => 'hb_ckr',
            'source_origin' => 'Lintasarta (Gudang Tekno / Drop Point)',
        ])->assertSessionHas('success');

        // Cek AdminNotification tercipta untuk Admin & Koordinator
        $notif = \App\Models\AdminNotification::where('registration_number', 'REG-LINTAS-PSB-01')->first();
        $this->assertNotNull($notif);
        $this->assertEquals('hb_ckr', $notif->hub);
        $this->assertStringContainsString('HB CKR', $notif->message);

        // Pastikan Admin dan Koordinator dapat melihat notifikasi via poll
        $adminPoll = $this->actingAs($admin)->getJson(route('admin.notifications.poll'));
        $adminPoll->assertStatus(200);
        $this->assertStringContainsString('REG-LINTAS-PSB-01', json_encode($adminPoll->json('notifications')));

        $coordPoll = $this->actingAs($coordinator)->getJson(route('admin.notifications.poll'));
        $coordPoll->assertStatus(200);
        $this->assertStringContainsString('REG-LINTAS-PSB-01', json_encode($coordPoll->json('notifications')));
    }
}
