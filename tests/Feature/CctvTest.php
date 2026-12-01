<?php

namespace Tests\Feature;

use App\Livewire\Pages\Dashboard;
use App\Livewire\Pages\DashboardCctv;
use App\Livewire\Settings\CctvProjectIndex;
use App\Livewire\Settings\CctvSettings;
use App\Models\CctvCamera;
use App\Models\CctvConfiguration;
use App\Models\DataKapal;
use App\Models\KurvaSWorkGroup;
use App\Models\Owner;
use App\Models\User;
use App\Services\CctvService;
use App\Services\EzvizService;
use Database\Seeders\CctvSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CctvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        Http::preventStrayRequests();
        Cache::flush();
    }

    private function manager(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['cctv_view', 'cctv_update', 'cctv_watch', 'dashboard_view', 'laporan_view_all_data_kapal']);
        $this->actingAs($user);

        return $user;
    }

    private function connection(?DataKapal $kapal = null): CctvConfiguration
    {
        $kapal ??= DataKapal::create(['nama' => 'Proyek Koneksi', 'status' => 'active']);
        app(CctvService::class)->saveConfiguration($kapal->id, ['app_key' => 'testappkey', 'app_secret' => 'testsecret']);

        return app(CctvService::class)->configuration($kapal->id);
    }

    #[Test]
    public function seeder_memetakan_tiga_kamera_tanpa_duplikasi_dan_tanpa_kredensial_palsu(): void
    {
        $kapal22 = DataKapal::create(['nama' => 'Crew Boat 22 PAX', 'status' => 'active']);
        $kapal50 = DataKapal::create(['nama' => 'Crew Boat 50 PAX', 'status' => 'active']);
        $this->seed(CctvSeeder::class);
        $this->seed(CctvSeeder::class);
        $this->assertDatabaseCount('cctv_cameras', 3);
        $this->assertDatabaseHas('cctv_cameras', ['device_serial' => 'BK0118247', 'data_kapal_id' => $kapal22->id, 'channel_no' => 1]);
        foreach (['BK0118184', 'BK0118208'] as $serial) {
            $this->assertDatabaseHas('cctv_cameras', ['device_serial' => $serial, 'data_kapal_id' => $kapal50->id, 'channel_no' => 1]);
        }
        $this->assertDatabaseCount('cctv_configurations', 2);
        $this->assertNull(CctvConfiguration::first()->app_secret);
        Http::assertNothingSent();
    }

    #[Test]
    public function seeder_tidak_menimpa_koneksi_dan_edit_pengaturan(): void
    {
        $kapal22 = DataKapal::create(['nama' => 'Crew Boat 22 PAX', 'status' => 'active']);
        DataKapal::create(['nama' => 'Crew Boat 50 PAX', 'status' => 'active']);
        $this->seed(CctvSeeder::class);
        app(CctvService::class)->saveConfiguration($kapal22->id, ['app_key' => 'testappkey', 'app_secret' => 'testsecret']);
        $this->assertSame('testsecret', CctvConfiguration::where('data_kapal_id', $kapal22->id)->firstOrFail()->app_secret);
        $this->assertNotSame('testsecret', DB::table('cctv_configurations')->value('app_secret'));
        app(CctvService::class)->saveConfiguration($kapal22->id, ['app_key' => 'updatedkey', 'app_secret' => 'updatedsecret']);
        CctvCamera::where('device_serial', 'BK0118247')->firstOrFail()->update(['name' => 'Nama Kamera Baru', 'is_active' => false]);
        $this->seed(CctvSeeder::class);
        $config = CctvConfiguration::where('data_kapal_id', $kapal22->id)->firstOrFail();
        $this->assertSame('updatedsecret', $config->app_secret);
        $this->assertSame('updatedkey', $config->app_key);
        $this->assertDatabaseHas('cctv_cameras', ['device_serial' => 'BK0118247', 'name' => 'Nama Kamera Baru', 'is_active' => false]);
        $this->assertDatabaseCount('cctv_cameras', 3);
        $this->assertStringNotContainsString('updatedsecret', DB::table('activity_log')->pluck('properties')->implode(' '));
        Http::assertNothingSent();
    }

    #[Test]
    public function seeder_rollback_jika_pemetaan_proyek_tidak_lengkap(): void
    {
        DataKapal::create(['nama' => 'Crew Boat 22 PAX', 'status' => 'active']);
        try {
            $this->seed(CctvSeeder::class);
            $this->fail('Seeder harus menolak proyek yang tidak tersedia.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('cctv_configurations', 0);
            $this->assertDatabaseCount('cctv_cameras', 0);
        }
    }

    #[Test]
    public function panel_cctv_di_bawah_pdf_mengikuti_pilihan_kapal_kurva_s(): void
    {
        $this->manager()->givePermissionTo('laporan_view');
        $this->connection();
        $kapalA = DataKapal::create(['nama' => 'Proyek Alfa', 'status' => 'active']);
        $kapalB = DataKapal::create(['nama' => 'Proyek Beta', 'status' => 'active']);
        foreach ([$kapalA, $kapalB] as $kapal) {
            $this->connection($kapal);
            KurvaSWorkGroup::create(['data_kapal_id' => $kapal->id, 'nama' => 'Hull', 'bobot' => 100, 'sort_order' => 0]);
            app(CctvService::class)->saveCamera(['name' => 'Tayangan '.$kapal->nama, 'data_kapal_id' => $kapal->id, 'device_serial' => 'CAM'.$kapal->id, 'channel_no' => 1, 'is_active' => true], [$kapal->id]);
        }
        $page = Livewire::test(Dashboard::class)
            ->assertSee('Pilih kapal untuk melihat CCTV')->assertDontSee('Tayangan Proyek Alfa')->assertDontSee('Tayangan Proyek Beta');
        $page->call('selectKurvaSkapal', $kapalA->getRouteKey())->assertSee('Tayangan Proyek Alfa')->assertDontSee('Tayangan Proyek Beta');
        $page->call('selectKurvaSkapal', $kapalB->getRouteKey())->assertSee('Tayangan Proyek Beta')->assertDontSee('Tayangan Proyek Alfa');
        $html = $page->html();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $spinner = (new \DOMXPath($dom))->query('//svg[@aria-label="Memuat CCTV proyek"]');
        $this->assertSame(1, $spinner->length);
        $this->assertSame('selectKurvaSkapal', $spinner->item(0)->getAttribute('wire:target'));
        $this->assertTrue($spinner->item(0)->hasAttribute('wire:loading'));
        $this->assertLessThan(strpos($html, 'Live CCTV'), strpos($html, 'Laporan PDF Terilis'));
        $this->assertLessThan(strpos($html, 'Laporan Harian Terbaru'), strpos($html, 'Live CCTV'));
        $page->call('selectKurvaSkapal', null)->assertSee('Pilih kapal untuk melihat CCTV')->assertDontSee('Tayangan Proyek Beta');
        Http::assertNothingSent();
    }

    #[Test]
    public function aksi_tonton_tidak_boleh_mengakses_kamera_kapal_lain_meski_keduanya_dapat_diakses(): void
    {
        $this->manager();
        $this->connection();
        $kapalA = DataKapal::create(['nama' => 'Pilihan Alfa', 'status' => 'active']);
        $kapalB = DataKapal::create(['nama' => 'Pilihan Beta', 'status' => 'active']);
        $camera = app(CctvService::class)->saveCamera(['name' => 'Tayangan Beta', 'data_kapal_id' => $kapalB->id, 'device_serial' => 'BETA123', 'channel_no' => 1, 'is_active' => true], [$kapalB->id]);
        Livewire::test(DashboardCctv::class)->assertDontSee('Tayangan Beta')->call('play', $camera->id)->assertNotFound();
        Livewire::test(DashboardCctv::class, ['dataKapalId' => $kapalA->id])->assertDontSee('Tayangan Beta')->call('play', $camera->id)->assertNotFound();
        Http::assertNothingSent();
    }

    #[Test]
    public function index_proyek_menampilkan_status_tanpa_membocorkan_kredensial_dan_mendukung_filter(): void
    {
        $this->manager();
        $kapal = DataKapal::create(['nama' => 'Proyek Alpha', 'status' => 'active']);
        DataKapal::create(['nama' => 'Proyek Beta', 'status' => 'active']);
        $this->connection($kapal);
        $page = Livewire::test(CctvProjectIndex::class)
            ->assertSee('Proyek Alpha')->assertSee('Proyek Beta')->assertSee('Sudah tersimpan')->assertSee('Belum diisi')
            ->assertDontSee('testappkey')->assertDontSee('testsecret')
            ->assertViewHas('projects', fn ($rows) => $rows->total() === 2);
        $page->set('search', 'Alpha')->assertViewHas('projects', fn ($rows) => $rows->total() === 1)->assertSet('filterChanged', false)
            ->call('resetFilters')->assertViewHas('projects', fn ($rows) => $rows->total() === 2)
            ->call('sortBy', 'app_secret')->assertHasNoErrors()
            ->call('openProject', $kapal->getRouteKey())->assertRedirect(route('settings.cctv.project', $kapal));
        $this->get(route('settings.cctv.project', $kapal))->assertOk()->assertSee('Proyek Alpha')->assertDontSee('testsecret');
        $this->get(route('settings.cctv.project', $kapal->id))->assertNotFound();
        Http::assertNothingSent();
    }

    #[Test]
    public function koneksi_dan_cache_token_terisolasi_per_proyek(): void
    {
        $this->manager();
        $kapalA = DataKapal::create(['nama' => 'Koneksi Alpha', 'status' => 'active']);
        $kapalB = DataKapal::create(['nama' => 'Koneksi Beta', 'status' => 'active']);
        $configA = $this->connection($kapalA);
        $configB = $this->connection($kapalB);
        $keyA = app(EzvizService::class)->cacheKey($configA);
        $keyB = app(EzvizService::class)->cacheKey($configB);
        $this->assertNotSame($keyA, $keyB);
        Cache::put($keyA, 'cached-a');
        Cache::put($keyB, 'cached-b');
        app(CctvService::class)->saveConfiguration($kapalA->id, ['app_key' => 'newkey', 'app_secret' => 'newsecret']);
        $this->assertFalse(Cache::has($keyA));
        $this->assertTrue(Cache::has($keyB));
        $this->assertSame('testsecret', $configB->fresh()->app_secret);
        $this->assertSame('newsecret', $configA->fresh()->app_secret);
        $this->assertNotSame('newsecret', DB::table('cctv_configurations')->where('id', $configA->id)->value('app_secret'));
        $this->assertDatabaseCount('cctv_configurations', 2);
        Http::assertNothingSent();
    }

    #[Test]
    public function satu_koneksi_proyek_mendukung_banyak_kamera_dengan_serial_channel_unik(): void
    {
        $this->manager();
        $kapal = DataKapal::create(['nama' => 'Proyek Multi', 'status' => 'active']);
        $this->connection($kapal);
        $page = Livewire::test(CctvSettings::class, ['dataKapal' => $kapal]);
        foreach ([['Haluan', 'NVR001', 1, true], ['Buritan', 'NVR001', 2, true], ['Dok Kering', 'CAM777', 1, false]] as [$name, $serial, $channel, $active]) {
            $page->set('camera.name', $name)->set('camera.device_serial', $serial)->set('camera.channel_no', $channel)
                ->set('camera.is_active', $active)->call('saveCamera')->assertHasNoErrors();
        }
        $page->set('camera.name', 'Duplikat')->set('camera.device_serial', 'nvr001')->set('camera.channel_no', 2)->call('saveCamera')->assertHasErrors();
        $this->assertDatabaseCount('cctv_cameras', 3);
        $this->assertDatabaseCount('cctv_configurations', 1);
        $page->assertViewHas('stats', ['total' => 3, 'active' => 2])
            ->assertSee('Haluan')->assertSee('Buritan')->assertSee('Dok Kering')->assertSee('EZVIZ Open Platform')
            ->assertDontSee('testsecret')->assertDontSee('testappkey');
        Livewire::test(DashboardCctv::class, ['dataKapalId' => $kapal->id])->assertSee('Haluan')->assertSee('Buritan')->assertDontSee('Dok Kering');
        Http::assertNothingSent();
    }

    #[Test]
    public function pengaturan_proyek_tidak_dapat_mengubah_kamera_proyek_lain(): void
    {
        $this->manager();
        $kapalA = DataKapal::create(['nama' => 'Pengaturan Alpha', 'status' => 'active']);
        $kapalB = DataKapal::create(['nama' => 'Pengaturan Beta', 'status' => 'active']);
        $this->connection($kapalA);
        $camera = app(CctvService::class)->saveCamera(['name' => 'Kamera Beta', 'data_kapal_id' => $kapalB->id, 'device_serial' => 'BETA321', 'channel_no' => 1, 'is_active' => true], [$kapalB->id]);
        Livewire::test(CctvSettings::class, ['dataKapal' => $kapalA])->assertDontSee('Kamera Beta')->call('editCamera', $camera->id)->assertNotFound();
        Livewire::test(CctvSettings::class, ['dataKapal' => $kapalA])->call('confirmDeleteCamera', $camera->id)->assertNotFound();
        Livewire::test(CctvSettings::class, ['dataKapal' => $kapalA])->set('camera.name', 'Kamera Alpha')->set('camera.device_serial', 'ALPHA123')->set('camera.data_kapal_id', $kapalB->id)->call('saveCamera')->assertHasNoErrors();
        $this->assertDatabaseHas('cctv_cameras', ['device_serial' => 'ALPHA123', 'data_kapal_id' => $kapalA->id]);
        Http::assertNothingSent();
    }

    #[Test]
    public function permission_dan_route_menolak_pengguna_tanpa_izin(): void
    {
        $user = User::factory()->create();
        $kapal = DataKapal::create(['nama' => 'Proyek Terlarang', 'status' => 'active']);
        $this->actingAs($user)->get(route('settings.cctv'))->assertForbidden();
        Livewire::actingAs($user)->test(CctvSettings::class, ['dataKapal' => $kapal])->assertForbidden();
        Livewire::actingAs($user)->test(DashboardCctv::class)->assertForbidden();
    }

    #[Test]
    public function menu_pengaturan_dan_panel_dashboard_tersedia_sesuai_permission(): void
    {
        $this->manager();
        $this->get(route('settings.cctv'))->assertOk()->assertSee('Pengaturan CCTV');
        $this->get(route('dashboard'))->assertOk()->assertSeeLivewire(DashboardCctv::class);
        Http::assertNothingSent();
    }

    #[Test]
    public function kredensial_terenkripsi_tidak_bocor_di_snapshot_dan_audit(): void
    {
        $this->manager();
        $kapal = DataKapal::create(['nama' => 'Proyek Enkripsi', 'status' => 'active']);
        Livewire::test(CctvSettings::class, ['dataKapal' => $kapal])->set('camera.name', 'Kamera Uji')->set('camera.device_serial', 'SNAP1')->set('camera.channel_no', 1)
            ->set('app_key', 'testappkey')->set('app_secret', 'testsecret')
            ->call('saveCamera')->assertHasNoErrors()->assertSet('app_secret', '')->assertSet('hasCredentials', true);
        $raw = DB::table('cctv_configurations')->first();
        $this->assertNotSame('testsecret', $raw->app_secret);
        $this->assertSame('testsecret', CctvConfiguration::first()->app_secret);
        Livewire::test(CctvSettings::class, ['dataKapal' => $kapal])->assertDontSee('testsecret')->assertDontSee('testappkey');
        $this->assertStringNotContainsString('testsecret', DB::table('activity_log')->pluck('properties')->implode(' '));
        app(CctvService::class)->saveConfiguration(CctvConfiguration::firstOrFail()->data_kapal_id, ['app_key' => '', 'app_secret' => '']);
        $this->assertSame('testsecret', CctvConfiguration::first()->app_secret);
    }

    #[Test]
    public function uji_koneksi_memakai_kredensial_form_tanpa_menyimpan(): void
    {
        $this->manager();
        $kapal = DataKapal::create(['nama' => 'Kapal Probe', 'status' => 'active']);
        Http::fake([
            'https://open.ezvizlife.com/api/lapp/token/get' => Http::response(['code' => '200', 'data' => ['accessToken' => 'probe-token', 'expireTime' => (time() + 3600) * 1000, 'areaDomain' => 'https://isgpopen.ezvizlife.com']]),
        ]);
        Livewire::test(CctvSettings::class, ['dataKapal' => $kapal])
            ->set('app_key', 'formappkey')->set('app_secret', 'formsecret')
            ->call('testConnection')->assertHasNoErrors()->assertDispatched('notify');
        Http::assertSent(fn ($request) => $request['appKey'] === 'formappkey' && $request['appSecret'] === 'formsecret');
        $this->assertDatabaseCount('cctv_configurations', 0);
        Livewire::test(CctvSettings::class, ['dataKapal' => $kapal])
            ->set('app_key', 'formappkey')->call('testConnection')->assertHasErrors(['app_secret']);
        Http::assertSentCount(1);
    }

    #[Test]
    public function kamera_dapat_disimpan_diedit_dan_dihapus_dengan_konfirmasi(): void
    {
        $this->manager();
        $kapal = DataKapal::create(['nama' => 'Kapal CCTV', 'status' => 'active']);
        $this->connection($kapal);
        $page = Livewire::test(CctvSettings::class, ['dataKapal' => $kapal])->set('camera.name', 'Area Lambung')
            ->set('camera.device_serial', 'ABC123')->call('saveCamera')->assertHasNoErrors();
        $camera = CctvCamera::firstOrFail();
        $page->call('editCamera', $camera->id)->set('camera.name', 'Area Mesin')->call('saveCamera')->assertHasNoErrors();
        $this->assertSame('Area Mesin', $camera->fresh()->name);
        $page->call('confirmDeleteCamera', $camera->id)->assertSet('showDeleteModal', true)->call('deleteCamera')->assertHasNoErrors();
        $this->assertDatabaseMissing('cctv_cameras', ['id' => $camera->id]);
    }

    #[Test]
    public function live_memakai_region_resmi_dan_token_tidak_diteruskan_ke_browser(): void
    {
        $this->manager();
        $kapal = DataKapal::create(['nama' => 'Kapal CCTV', 'status' => 'active']);
        $config = $this->connection($kapal);
        $camera = app(CctvService::class)->saveCamera(['name' => 'Kamera', 'data_kapal_id' => $kapal->id, 'device_serial' => 'ABC123', 'channel_no' => 1, 'is_active' => true], [$kapal->id]);
        Http::fake([
            'https://open.ezvizlife.com/api/lapp/token/get' => Http::response(['code' => '200', 'data' => ['accessToken' => 'account-token-secret', 'expireTime' => (time() + 3600) * 1000, 'areaDomain' => 'https://isgpopen.ezvizlife.com']]),
            'https://isgpopen.ezvizlife.com/api/lapp/live/address/get' => Http::response(['code' => '200', 'data' => ['url' => 'https://video.ezvizlife.com/live/temporary.m3u8']]),
        ]);
        $url = app(EzvizService::class)->liveUrl($camera);
        $this->assertSame('https://video.ezvizlife.com/live/temporary.m3u8', $url);
        $this->assertStringNotContainsString('account-token-secret', Cache::get(app(EzvizService::class)->cacheKey($config)));
        $page = Livewire::test(DashboardCctv::class, ['dataKapalId' => $kapal->id])->assertSee('Kamera')->assertDontSee('testsecret')->assertDontSee('ABC123');
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$page->html());
        $buttons = (new \DOMXPath($dom))->query('//article[@x-data="cctvPlayer"]//button');
        $this->assertSame(1, $buttons->length);
        $this->assertSame('togglePlayback('.$camera->id.')', $buttons->item(0)->getAttribute('x-on:click'));
        $this->assertSame('loading', $buttons->item(0)->getAttribute('x-bind:disabled'));
        $this->assertContains('w-full', explode(' ', $buttons->item(0)->getAttribute('class')));
        $this->assertStringContainsString('bg-red-600', $buttons->item(0)->getAttribute('x-bind:class'));
        $this->assertStringContainsString('bg-blue-600', $buttons->item(0)->getAttribute('x-bind:class'));
        $this->assertSame(1, (new \DOMXPath($dom))->query('//button//svg[@x-show="loading"]')->length);
        $this->assertSame(1, (new \DOMXPath($dom))->query('//article//span[@x-show="playing"]//span[contains(@class, "animate-pulse")]')->length);
    }

    #[Test]
    public function izin_lihat_pengaturan_tidak_memberikan_izin_mengubah_atau_menguji(): void
    {
        $user = User::factory()->create();
        $kapal = DataKapal::create(['nama' => 'Proyek Baca', 'status' => 'active']);
        $user->givePermissionTo(['cctv_view', 'laporan_view_all_data_kapal']);
        Livewire::actingAs($user)->test(CctvSettings::class, ['dataKapal' => $kapal])->call('saveCamera')->assertForbidden();
        Livewire::actingAs($user)->test(CctvSettings::class, ['dataKapal' => $kapal])->call('testConnection')->assertForbidden();
        $this->assertDatabaseCount('cctv_configurations', 0);
        Http::assertNothingSent();
    }

    #[Test]
    public function kamera_owner_lain_tidak_terlihat_dan_tidak_bisa_dimainkan_atau_diedit(): void
    {
        $this->manager();
        $this->connection();
        $owner = Owner::create(['code' => 'CCTVOWNER', 'name' => 'Owner Kamera']);
        $kapal = DataKapal::create(['nama' => 'Kapal Privat', 'status' => 'active', 'owner_id' => $owner->id]);
        $camera = app(CctvService::class)->saveCamera(['name' => 'Kamera Privat', 'data_kapal_id' => $kapal->id, 'device_serial' => 'PRIVATE123', 'channel_no' => 1, 'is_active' => true], [$kapal->id]);
        $user = User::factory()->create();
        $user->givePermissionTo(['dashboard_view', 'cctv_watch', 'cctv_view', 'cctv_update']);
        Livewire::actingAs($user)->test(DashboardCctv::class, ['dataKapalId' => $kapal->id])->assertDontSee('Kamera Privat')->call('play', $camera->id)->assertNotFound();
        Livewire::actingAs($user)->test(CctvSettings::class, ['dataKapal' => $kapal])->assertForbidden();
        Http::assertNothingSent();
    }

    #[Test]
    public function token_kedaluwarsa_diperbarui_sekali_dan_tayangan_dapat_dimainkan(): void
    {
        $this->manager();
        $kapal = DataKapal::create(['nama' => 'Kapal CCTV', 'status' => 'active']);
        $this->connection($kapal);
        $camera = app(CctvService::class)->saveCamera(['name' => 'Kamera', 'data_kapal_id' => $kapal->id, 'device_serial' => 'ABC123', 'channel_no' => 1, 'is_active' => true], [$kapal->id]);
        Http::fake([
            'https://open.ezvizlife.com/api/lapp/token/get' => Http::sequence()
                ->push(['code' => '200', 'data' => ['accessToken' => 'old-token', 'expireTime' => (time() + 3600) * 1000, 'areaDomain' => 'https://isgpopen.ezvizlife.com']])
                ->push(['code' => '200', 'data' => ['accessToken' => 'new-token', 'expireTime' => (time() + 3600) * 1000, 'areaDomain' => 'https://isgpopen.ezvizlife.com']]),
            'https://isgpopen.ezvizlife.com/api/lapp/live/address/get' => Http::sequence()->push(['code' => '10002'])->push(['code' => '200', 'data' => ['url' => 'https://video.ezvizlife.com/live/temporary.m3u8']]),
        ]);
        Livewire::test(DashboardCctv::class, ['dataKapalId' => $kapal->id])->call('play', $camera->id)->assertReturned('https://video.ezvizlife.com/live/temporary.m3u8');
        Http::assertSentCount(4);
    }

    #[Test]
    public function kamera_nonaktif_tidak_memanggil_api_stream(): void
    {
        $this->manager();
        $kapal = DataKapal::create(['nama' => 'Kapal CCTV', 'status' => 'active']);
        $this->connection($kapal);
        $camera = app(CctvService::class)->saveCamera(['name' => 'Kamera Mati', 'data_kapal_id' => $kapal->id, 'device_serial' => 'ABC123', 'channel_no' => 1, 'is_active' => false], [$kapal->id]);
        Livewire::test(DashboardCctv::class, ['dataKapalId' => $kapal->id])->assertDontSee('Kamera Mati')->call('play', $camera->id)->assertForbidden();
        Http::assertNothingSent();
    }

    #[Test]
    public function tombol_live_di_pengaturan_memutar_kamera_dan_menjaga_scope_proyek(): void
    {
        $this->manager();
        $kapalA = DataKapal::create(['nama' => 'Live Alpha', 'status' => 'active']);
        $kapalB = DataKapal::create(['nama' => 'Live Beta', 'status' => 'active']);
        $this->connection($kapalA);
        $camera = app(CctvService::class)->saveCamera(['name' => 'Kamera Live', 'data_kapal_id' => $kapalA->id, 'device_serial' => 'LIVE123', 'channel_no' => 1, 'is_active' => true], [$kapalA->id]);
        $other = app(CctvService::class)->saveCamera(['name' => 'Kamera Beta', 'data_kapal_id' => $kapalB->id, 'device_serial' => 'LIVE321', 'channel_no' => 1, 'is_active' => true], [$kapalB->id]);
        Http::fake([
            'https://open.ezvizlife.com/api/lapp/token/get' => Http::response(['code' => '200', 'data' => ['accessToken' => 'account-token-secret', 'expireTime' => (time() + 3600) * 1000, 'areaDomain' => 'https://isgpopen.ezvizlife.com']]),
            'https://isgpopen.ezvizlife.com/api/lapp/live/address/get' => Http::response(['code' => '200', 'data' => ['url' => 'https://video.ezvizlife.com/live/temporary.m3u8']]),
        ]);
        $page = Livewire::test(CctvSettings::class, ['dataKapal' => $kapalA])->assertSee('Kamera Live')
            ->call('play', $camera->id)->assertReturned('https://video.ezvizlife.com/live/temporary.m3u8');
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$page->html());
        $buttons = (new \DOMXPath($dom))->query('//article[@x-data="cctvPlayer"]//button');
        $this->assertSame(3, $buttons->length);
        $this->assertSame('togglePlayback('.$camera->id.')', $buttons->item(0)->getAttribute('x-on:click'));
        $this->assertStringContainsString('loading || false', $buttons->item(0)->getAttribute('x-bind:disabled'));
        Livewire::test(CctvSettings::class, ['dataKapal' => $kapalA])->call('play', $other->id)->assertNotFound();
    }

    #[Test]
    public function tombol_live_di_pengaturan_menolak_kamera_nonaktif_dan_user_tanpa_izin_watch(): void
    {
        $this->manager();
        $kapal = DataKapal::create(['nama' => 'Live Guard', 'status' => 'active']);
        $this->connection($kapal);
        $inactive = app(CctvService::class)->saveCamera(['name' => 'Kamera Mati', 'data_kapal_id' => $kapal->id, 'device_serial' => 'OFF123', 'channel_no' => 1, 'is_active' => false], [$kapal->id]);
        $page = Livewire::test(CctvSettings::class, ['dataKapal' => $kapal]);
        $this->assertStringContainsString('loading || true', $page->html());
        $page->call('play', $inactive->id)->assertForbidden();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['cctv_view', 'cctv_update', 'laporan_view_all_data_kapal']);
        $viewerPage = Livewire::actingAs($viewer)->test(CctvSettings::class, ['dataKapal' => $kapal]);
        $this->assertStringNotContainsString('togglePlayback', $viewerPage->html());
        $viewerPage->call('play', $inactive->id)->assertForbidden();
        Http::assertNothingSent();
    }

    #[Test]
    public function region_tidak_dikenali_diblokir_sebelum_token_diteruskan(): void
    {
        $this->manager();
        $config = $this->connection();
        Http::fake(['https://open.ezvizlife.com/*' => Http::response(['code' => '200', 'data' => ['accessToken' => 'test-token', 'expireTime' => (time() + 3600) * 1000, 'areaDomain' => 'https://attacker.invalid']])]);
        $this->expectException(\DomainException::class);
        app(EzvizService::class)->token($config);
    }

    #[Test]
    public function kamera_hikvision_memakai_gateway_mediamtx_dan_url_terenkripsi(): void
    {
        $this->manager();
        config(['services.mediamtx.api_url' => 'http://mediamtx.test:9997', 'services.mediamtx.hls_url' => 'http://gateway.test:8888']);
        $kapal = DataKapal::create(['nama' => 'Kapal Multi Vendor', 'status' => 'active']);
        Http::fake([
            'http://mediamtx.test:9997/v3/config/paths/add/*' => Http::response([], 400),
            'http://mediamtx.test:9997/v3/config/paths/patch/*' => Http::response(['name' => 'cam-1']),
        ]);
        $page = Livewire::test(CctvSettings::class, ['dataKapal' => $kapal])
            ->set('camera.name', 'CCTV Buritan')->set('camera.vendor', 'hikvision')
            ->set('camera.stream_url', 'rtsp://admin:rahasia@192.168.1.64:554/Streaming/Channels/101')
            ->call('saveCamera')->assertHasNoErrors();
        $camera = CctvCamera::firstOrFail();
        $this->assertSame('hikvision', $camera->vendor->value);
        $this->assertNull($camera->channel_no);
        $this->assertNull($camera->device_serial);
        $this->assertSame('rtsp://admin:rahasia@192.168.1.64:554/Streaming/Channels/101', $camera->stream_url);
        $this->assertNotSame('rtsp://admin:rahasia@192.168.1.64:554/Streaming/Channels/101', DB::table('cctv_cameras')->value('stream_url'));
        $this->assertStringNotContainsString('rahasia', $page->html());
        Livewire::test(DashboardCctv::class, ['dataKapalId' => $kapal->id])->call('play', $camera->id)
            ->assertReturned('http://gateway.test:8888/cam-'.$camera->id.'/index.m3u8');
        Http::assertSentCount(2);
    }

    #[Test]
    public function kamera_hikvision_tampil_di_dashboard_meski_tanpa_koneksi_ezviz(): void
    {
        $this->manager();
        $kapal = DataKapal::create(['nama' => 'Kapal Tanpa Koneksi', 'status' => 'active']);
        app(CctvService::class)->saveCamera(['name' => 'Kamera NVR', 'data_kapal_id' => $kapal->id, 'vendor' => 'hikvision', 'stream_url' => 'rtsp://u:p@10.0.0.5:554/ch1', 'is_active' => true], [$kapal->id]);
        CctvCamera::create(['name' => 'Kamera Cloud', 'data_kapal_id' => $kapal->id, 'vendor' => 'ezviz', 'device_serial' => 'EZV1', 'channel_no' => 1, 'is_active' => true]);
        $camera = CctvCamera::where('vendor', 'hikvision')->firstOrFail();
        Livewire::test(DashboardCctv::class, ['dataKapalId' => $kapal->id])->assertSee('Kamera NVR')->assertDontSee('Kamera Cloud');
        Livewire::test(DashboardCctv::class, ['dataKapalId' => $kapal->id])->call('play', $camera->id)->assertReturned(null);
        Http::assertNothingSent();
    }

    #[Test]
    public function validasi_kamera_mengikuti_vendor_dan_menolak_url_duplikat(): void
    {
        $this->manager();
        $kapal = DataKapal::create(['nama' => 'Kapal Validasi', 'status' => 'active']);
        $page = Livewire::test(CctvSettings::class, ['dataKapal' => $kapal]);
        $page->set('camera.name', 'Tanpa Serial')->set('camera.vendor', 'ezviz')->set('camera.device_serial', '')->call('saveCamera')->assertHasErrors('camera.device_serial');
        $page->set('camera.vendor', 'hikvision')->set('camera.stream_url', 'http://bukan-rtsp')->call('saveCamera')->assertHasErrors('camera.stream_url');
        $page->set('camera.stream_url', 'rtsp://u:p@10.0.0.6:554/ch1')->call('saveCamera')->assertHasNoErrors();
        $camera = CctvCamera::firstOrFail();
        $page->set('camera.name', 'Duplikat URL')->set('camera.vendor', 'hikvision')->set('camera.stream_url', 'rtsp://u:p@10.0.0.6:554/ch1')->call('saveCamera')->assertHasErrors();
        $this->assertDatabaseCount('cctv_cameras', 1);
        $page->call('editCamera', $camera->id)->assertSet('hasStreamUrl', true)->set('camera.name', 'Nama Baru')->call('saveCamera')->assertHasNoErrors();
        $this->assertSame('rtsp://u:p@10.0.0.6:554/ch1', $camera->fresh()->stream_url);
        $this->assertSame('Nama Baru', $camera->fresh()->name);
    }
}
