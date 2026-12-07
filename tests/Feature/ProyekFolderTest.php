<?php

namespace Tests\Feature;

use App\Livewire\Laporan\LaporanIndex;
use App\Livewire\MasterData\DataKapalForm;
use App\Livewire\MasterData\DataKapalManagement;
use App\Livewire\MasterData\DataProyekManagement;
use App\Models\DataKapal;
use App\Models\ProyekFolder;
use App\Models\User;
use App\Services\ProyekFolderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class ProyekFolderTest extends TestCase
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

    public function test_folder_crud_via_component(): void
    {
        Livewire::test(DataKapalManagement::class)
            ->call('createFolder')
            ->set('folderName', 'Proyek 2026')
            ->call('saveFolder');

        $folder = ProyekFolder::firstWhere('name', 'Proyek 2026');
        $this->assertNotNull($folder);

        // Rename
        Livewire::test(DataKapalManagement::class)
            ->call('editFolder', $folder->id)
            ->set('folderName', 'Arsip 2026')
            ->call('saveFolder');
        $this->assertSame('Arsip 2026', $folder->fresh()->name);

        // Delete folder kosong
        Livewire::test(DataKapalManagement::class)
            ->call('confirmDeleteFolder', $folder->id)
            ->call('deleteFolder');
        $this->assertNull(ProyekFolder::find($folder->id));
    }

    public function test_folder_name_must_be_unique(): void
    {
        ProyekFolder::create(['name' => 'Duplikat']);

        Livewire::test(DataKapalManagement::class)
            ->call('createFolder')
            ->set('folderName', 'Duplikat')
            ->call('saveFolder')
            ->assertHasErrors('folderName');
    }

    public function test_proyek_without_folder_gets_default_umum(): void
    {
        // Invariant di level model: create tanpa folder -> auto-assign "Umum".
        $proyek = DataKapal::create(['nama' => 'Kapal Alfa', 'status' => 'active']);

        $this->assertNotNull($proyek->proyek_folder_id);
        $this->assertSame('Umum', $proyek->proyekFolder->name);
    }

    public function test_root_shows_folder_grid_not_table(): void
    {
        $folder = ProyekFolder::create(['name' => 'Grup A']);
        $this->makeProyek('Kapal Alfa', $folder->id);

        $component = Livewire::test(DataKapalManagement::class);

        // Root tanpa kriteria = grid folder saja, tabel proyek tidak dirender.
        $this->assertNull($component->viewData('dataKapalList'));
        $this->assertSame(['Grup A'], $component->viewData('folders')->pluck('name')->all());
    }

    public function test_open_folder_shows_only_its_proyek(): void
    {
        $folderA = ProyekFolder::create(['name' => 'Grup A']);
        $folderB = ProyekFolder::create(['name' => 'Grup B']);
        $this->makeProyek('Kapal Alfa', $folderB->id);
        $this->makeProyek('Kapal Beta', $folderA->id);

        $component = Livewire::test(DataKapalManagement::class)->call('openFolder', $folderA->id);

        $this->assertSame($folderA->id, $component->get('folderId'));
        $this->assertSame(['Kapal Beta'], $component->viewData('dataKapalList')->pluck('nama')->all());
        $this->assertSame($folderA->id, $component->viewData('currentFolder')->id);

        // Kembali ke root — grid lagi, tabel hilang
        $component->call('backToRoot');
        $this->assertNull($component->get('folderId'));
        $this->assertNull($component->viewData('dataKapalList'));
    }

    public function test_active_folder_persists_via_url_query(): void
    {
        $folder = ProyekFolder::create(['name' => 'Grup A']);
        $this->makeProyek('Kapal Alfa', $folder->id);

        // Simulasi refresh: mount dengan query ?folder=<ciphertext>
        $component = Livewire::withQueryParams(['folder' => $folder->getRouteKey()])
            ->test(DataKapalManagement::class);

        $this->assertSame($folder->id, $component->get('folderId'));
        $this->assertSame(['Kapal Alfa'], $component->viewData('dataKapalList')->pluck('nama')->all());
    }

    public function test_tampered_folder_key_falls_back_to_root(): void
    {
        $this->makeProyek('Kapal Alfa');

        $component = Livewire::withQueryParams(['folder' => 'ciphertext-palsu'])
            ->test(DataKapalManagement::class);

        $this->assertNull($component->get('folderId'));
        $this->assertNull($component->get('folderKey'));
        $this->assertNull($component->viewData('dataKapalList'));
    }

    public function test_search_at_root_crosses_folders(): void
    {
        $folder = ProyekFolder::create(['name' => 'Grup A']);
        $folderB = ProyekFolder::create(['name' => 'Grup B']);
        $this->makeProyek('Kapal Alfa Spesial', $folderB->id);
        $this->makeProyek('Kapal Beta Spesial', $folder->id);

        // Search di root harus menemukan proyek lintas folder (scope global)
        $component = Livewire::test(DataKapalManagement::class)->set('search', 'Spesial');
        $this->assertSame(
            ['Kapal Alfa Spesial', 'Kapal Beta Spesial'],
            $component->viewData('dataKapalList')->pluck('nama')->sort()->values()->all()
        );

        // Folder yang berisi hasil ikut ditandai matched
        $folders = $component->viewData('folders');
        $this->assertSame(1, $folders->firstWhere('name', 'Grup A')->matched_data_kapal_count);
    }

    public function test_move_proyek_between_folders(): void
    {
        $folderA = ProyekFolder::create(['name' => 'Grup A']);
        $folderB = ProyekFolder::create(['name' => 'Grup B']);
        $proyek = $this->makeProyek('Kapal Alfa', $folderA->id);

        Livewire::test(DataKapalManagement::class)
            ->call('openMoveModal', $proyek->id)
            ->set('moveFolderId', (string) $folderB->id)
            ->call('saveMove');

        $this->assertSame($folderB->id, $proyek->fresh()->proyek_folder_id);
    }

    public function test_move_proyek_requires_target_folder(): void
    {
        $folder = ProyekFolder::create(['name' => 'Grup A']);
        $proyek = $this->makeProyek('Kapal Alfa', $folder->id);

        Livewire::test(DataKapalManagement::class)
            ->call('openMoveModal', $proyek->id)
            ->set('moveFolderId', '')
            ->call('saveMove')
            ->assertHasErrors('moveFolderId');

        $this->assertSame($folder->id, $proyek->fresh()->proyek_folder_id);
    }

    public function test_delete_non_empty_folder_is_blocked(): void
    {
        $folder = ProyekFolder::create(['name' => 'Grup A']);
        $this->makeProyek('Kapal Alfa', $folder->id);

        // Klik hapus pada folder berisi -> warning, modal konfirmasi tidak dibuka
        Livewire::test(DataKapalManagement::class)
            ->call('confirmDeleteFolder', $folder->id)
            ->assertSet('showDeleteFolderModal', false)
            ->call('deleteFolder');

        $this->assertNotNull(ProyekFolder::find($folder->id));
    }

    public function test_deleting_folder_via_service_releases_nothing(): void
    {
        // Folder berisi proyek tidak bisa dihapus; setelah dikosongkan baru bisa.
        $folder = ProyekFolder::create(['name' => 'Grup A']);
        $proyek = $this->makeProyek('Kapal Alfa', $folder->id);

        $service = app(ProyekFolderService::class);

        $this->expectException(\RuntimeException::class);
        $service->delete($folder);
    }

    public function test_laporan_index_root_shows_folder_grid_not_table(): void
    {
        $folderA = ProyekFolder::create(['name' => 'Grup A']);
        $folderB = ProyekFolder::create(['name' => 'Grup B']);
        $this->makeProyek('Kapal Alfa', $folderA->id);
        $this->makeProyek('Kapal Beta', $folderB->id); // supaya tidak kena redirect single-ship

        $component = Livewire::test(LaporanIndex::class);
        $this->assertSame(
            ['Grup A', 'Grup B'],
            $component->viewData('folders')->pluck('name')->sort()->values()->all()
        );
        // Di root, tabel proyek tidak dirender — hanya grid folder
        $this->assertNull($component->viewData('dataKapalList'));

        // Masuk folder → hanya proyek folder tsb
        $component->call('openFolder', $folderA->id);
        $this->assertSame(['Kapal Alfa'], $component->viewData('dataKapalList')->pluck('nama')->all());
    }

    public function test_folder_grid_hidden_when_no_accessible_proyek_in_it(): void
    {
        // LaporanIndex hanya menampilkan proyek active — folder berisi proyek
        // inactive saja tidak muncul di grid.
        $folderA = ProyekFolder::create(['name' => 'Grup A']);
        $folderB = ProyekFolder::create(['name' => 'Grup B']);
        DataKapal::create(['nama' => 'Kapal Nonaktif', 'status' => 'inactive', 'proyek_folder_id' => $folderA->id]);
        $this->makeProyek('Kapal Alfa', $folderB->id);
        $this->makeProyek('Kapal Beta', $folderB->id);

        $component = Livewire::test(LaporanIndex::class);
        $this->assertSame(['Grup B'], $component->viewData('folders')->pluck('name')->all());
    }

    public function test_data_umum_back_link_points_to_kapal_folder(): void
    {
        // Tombol kembali (panah atas) di halaman Data Umum WAJIB kembali ke
        // folder tempat kapal berada — bukan root — karena proyek selalu
        // milik satu folder (invariant).
        $folder = ProyekFolder::create(['name' => 'Arsip 2026']);
        $dk = $this->makeProyek('Kapal X', $folder->id);

        $expected = route('master-data.data-kapal', ['folder' => $folder->getRouteKey()]);

        Livewire::test(DataProyekManagement::class, ['dataKapal' => $dk])
            ->assertSee($expected, false);
    }

    public function test_form_edit_back_link_points_to_kapal_folder(): void
    {
        $folder = ProyekFolder::create(['name' => 'Arsip 2026']);
        $dk = $this->makeProyek('Kapal X', $folder->id);

        $expected = route('master-data.data-kapal', ['folder' => $folder->getRouteKey()]);

        Livewire::test(DataKapalForm::class, ['dataKapal' => $dk])
            ->assertSee($expected, false);
    }
}
