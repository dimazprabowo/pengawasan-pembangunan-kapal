<?php

namespace Tests\Feature;

use App\Livewire\MasterData\DataKapalManagement;
use App\Models\DataKapal;
use App\Models\ProyekFolder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DataKapalCloneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        Gate::before(fn () => true);
    }

    protected function makeProyek(string $nama, ?int $folderId = null): DataKapal
    {
        return DataKapal::create([
            'nama' => $nama,
            'status' => 'active',
            'proyek_folder_id' => $folderId ?? ProyekFolder::defaultFolderId(),
        ]);
    }

    public function test_clone_via_component_menyalin_data_master(): void
    {
        $folderA = ProyekFolder::create(['name' => 'Folder A']);
        $folderB = ProyekFolder::create(['name' => 'Folder B']);

        $source = DataKapal::create([
            'nama' => 'CB 22 PAX',
            'nama_pekerjaan' => 'Pembangunan CB',
            'nomor_kontrak_galangan' => 'PK-001',
            'spesifikasi' => [['item' => 'LOA', 'keterangan' => '22 m']],
            'status' => 'active',
            'proyek_folder_id' => $folderA->id,
            'tanggal_mulai_pelaksanaan' => '2026-01-01',
            'waktu_pelaksanaan_hari' => 180,
        ]);

        Livewire::test(DataKapalManagement::class)
            ->call('openCloneModal', $source->id)
            ->assertSet('cloneNama', 'CB 22 PAX (Salinan)')
            ->assertSet('cloneFolderId', (string) $folderA->id)
            ->set('cloneNama', 'CB 22 PAX - Kapal 2')
            ->set('cloneFolderId', (string) $folderB->id)
            ->call('saveClone')
            ->assertSet('showCloneModal', false);

        $clone = DataKapal::where('nama', 'CB 22 PAX - Kapal 2')->firstOrFail();
        $this->assertNotSame($source->id, $clone->id);
        $this->assertNotSame($source->kode, $clone->kode); // kode regenerate unik
        $this->assertSame($folderB->id, $clone->proyek_folder_id);
        $this->assertSame('Pembangunan CB', $clone->nama_pekerjaan);
        $this->assertSame('PK-001', $clone->nomor_kontrak_galangan);
        $this->assertSame([['item' => 'LOA', 'keterangan' => '22 m']], $clone->spesifikasi);
        $this->assertSame(180, $clone->waktu_pelaksanaan_hari);
        $this->assertSame($source->tanggal_mulai_pelaksanaan?->toDateString(), $clone->tanggal_mulai_pelaksanaan?->toDateString());
    }

    public function test_clone_validasi_nama_dan_folder(): void
    {
        $source = $this->makeProyek('Sumber');

        Livewire::test(DataKapalManagement::class)
            ->call('openCloneModal', $source->id)
            ->set('cloneNama', '')
            ->set('cloneFolderId', '')
            ->call('saveClone')
            ->assertHasErrors(['cloneNama', 'cloneFolderId'])
            ->assertSet('showCloneModal', true);

        $this->assertSame(1, DataKapal::count());
    }

    public function test_clone_dengan_opsi_kurva_s_menyalin_rencana(): void
    {
        $source = $this->makeProyek('Sumber');
        $workGroup = $source->kurvaSWorkGroups()->create([
            'nama' => 'Fabrikasi',
            'bobot' => 60,
            'sort_order' => 1,
        ]);
        $workGroup->kurvaSRencana()->createMany([
            ['bulan_ke' => 1, 'pct_rencana' => 10.5, 'keterangan' => 'Awal'],
            ['bulan_ke' => 2, 'pct_rencana' => 30.0, 'keterangan' => null],
        ]);
        $workGroup->kurvaSRencanaMingguan()->createMany([
            ['minggu_ke' => 1, 'pct_rencana' => 2.5],
            ['minggu_ke' => 2, 'pct_rencana' => 5.0],
        ]);

        Livewire::test(DataKapalManagement::class)
            ->call('openCloneModal', $source->id)
            ->assertSet('cloningKurvaSCount', 1)
            ->set('cloneKurvaS', true)
            ->call('saveClone');

        $clone = DataKapal::where('nama', 'Sumber (Salinan)')->firstOrFail();
        $cloneWorkGroup = $clone->kurvaSWorkGroups()->sole();

        $this->assertSame('Fabrikasi', $cloneWorkGroup->nama);
        $this->assertSame(60.0, $cloneWorkGroup->bobot);
        $this->assertSame(1, $cloneWorkGroup->sort_order);
        $this->assertSame(
            [[1, 10.5, 'Awal'], [2, 30.0, null]],
            $cloneWorkGroup->kurvaSRencana->map(fn ($r) => [$r->bulan_ke, $r->pct_rencana, $r->keterangan])->all()
        );
        $this->assertSame(
            [[1, 2.5], [2, 5.0]],
            $cloneWorkGroup->kurvaSRencanaMingguan->map(fn ($r) => [$r->minggu_ke, $r->pct_rencana])->all()
        );

        // Sumber tidak berubah
        $this->assertSame(1, $source->kurvaSWorkGroups()->count());
    }

    public function test_clone_tanpa_opsi_kurva_s_tidak_menyalin(): void
    {
        $source = $this->makeProyek('Sumber');
        $source->kurvaSWorkGroups()->create(['nama' => 'WG', 'bobot' => 100, 'sort_order' => 1]);

        Livewire::test(DataKapalManagement::class)
            ->call('openCloneModal', $source->id)
            ->assertSet('cloneKurvaS', false)
            ->call('saveClone');

        $clone = DataKapal::where('nama', 'Sumber (Salinan)')->firstOrFail();
        $this->assertSame(0, $clone->kurvaSWorkGroups()->count());
    }

    public function test_clone_menyalin_file_template_ke_path_independen(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('templates/laporan-harian/template-src.docx', 'isi template');

        $source = $this->makeProyek('Sumber');
        $source->update(['template_path_harian' => 'templates/laporan-harian/template-src.docx']);

        Livewire::test(DataKapalManagement::class)
            ->call('openCloneModal', $source->id)
            ->call('saveClone');

        $clone = DataKapal::where('nama', 'Sumber (Salinan)')->firstOrFail();

        $this->assertNotNull($clone->template_path_harian);
        $this->assertNotSame($source->template_path_harian, $clone->template_path_harian);
        Storage::disk('local')->assertExists($clone->template_path_harian);
        Storage::disk('local')->assertExists($source->template_path_harian); // sumber utuh
        $this->assertStringContainsString('template-'.$clone->id, $clone->template_path_harian);
    }
}
