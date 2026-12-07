<?php

use App\Livewire\Actions\Logout;
use App\Livewire\Laporan\LaporanIndex;
use App\Livewire\LaporanBulanan\LaporanBulananCreate;
use App\Livewire\LaporanBulanan\LaporanBulananEdit;
use App\Livewire\LaporanBulanan\LaporanBulananIndex;
use App\Livewire\LaporanBulanan\LaporanBulananShow;
use App\Livewire\LaporanFinal\LaporanFinalIndex;
use App\Livewire\LaporanHarian\LaporanHarianCreate;
use App\Livewire\LaporanHarian\LaporanHarianEdit;
use App\Livewire\LaporanHarian\LaporanHarianIndex;
use App\Livewire\LaporanHarian\LaporanHarianShow;
use App\Livewire\LaporanMingguan\LaporanMingguanCreate;
use App\Livewire\LaporanMingguan\LaporanMingguanEdit;
use App\Livewire\LaporanMingguan\LaporanMingguanIndex;
use App\Livewire\LaporanMingguan\LaporanMingguanShow;
use App\Livewire\MasterData\DataKapalForm;
use App\Livewire\MasterData\DataProyekManagement;
use App\Livewire\Pages\Dashboard;
use App\Livewire\Settings\CctvProjectIndex;
use App\Livewire\Settings\CctvSettings;
use App\Models\KurvaSAdendumFile;
use App\Models\LaporanLampiran;
use App\Models\LaporanNcForm;
use App\Models\LaporanNcFoto;
use App\Models\PengujianFile;
use App\Models\RapatFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// Public Routes
Route::redirect('/', '/login');

// Logout Route (must be authenticated)
Route::post('/logout', function (Request $request, Logout $logout) {
    $logout();

    return redirect('/');
})->middleware('auth')->name('logout');

// Authenticated Routes
Route::middleware(['auth', 'verified', 'active'])->group(function () {

    // Dashboard
    Route::get('/dashboard', Dashboard::class)->name('dashboard');

    // Profile
    Route::view('profile', 'profile')->name('profile');

    // Master Data Routes
    Route::prefix('master-data')->name('master-data.')->group(function () {
        Route::get('/owner', function () {
            return view('master-data.owner');
        })->middleware('can:owners_view')->name('owner');

        Route::prefix('data-kapal')->group(function () {
            Route::get('/', function () {
                return view('master-data.data-kapal');
            })->middleware('can:data_kapal_view')->name('data-kapal');
            Route::get('/create', DataKapalForm::class)
                ->middleware('can:data_kapal_create')
                ->name('data-kapal.create');
            Route::get('/{dataKapal}/edit', DataKapalForm::class)
                ->middleware('can:data_kapal_update')
                ->name('data-kapal.edit');
            Route::get('/{dataKapal}/proyek', DataProyekManagement::class)
                ->middleware('can:proyek_data_view')
                ->name('data-kapal.proyek');
        });

        Route::get('/galangan', function () {
            return view('master-data.galangan');
        })->middleware('can:galangan_view')->name('galangan');

        Route::get('/kelembaban', function () {
            return view('master-data.kelembaban');
        })->middleware('can:kelembaban_view')->name('kelembaban');

        Route::get('/cuaca', function () {
            return view('master-data.cuaca');
        })->middleware('can:cuaca_view')->name('cuaca');
    });

    // Notifications
    Route::get('/notifications', function () {
        return view('notifications.index');
    })->middleware('can:notifications_view')->name('notifications.index');

    Route::get('/notifications/send', function () {
        return view('notifications.send');
    })->middleware('can:notifications_send')->name('notifications.send');

    // Chat
    Route::get('/chat', function () {
        return view('chat.index');
    })->middleware('can:chat_view')->name('chat.index');

    // Manajemen Laporan Harian
    // Manajemen Laporan — pilih data kapal dulu, lalu laporan per kapal
    Route::get('/laporan', LaporanIndex::class)
        ->middleware('can:laporan_view')
        ->name('laporan.index');

    Route::prefix('laporan/{dataKapal}')->middleware('can:laporan_view')->group(function () {
        Route::prefix('harian')->name('laporan-harian.')->group(function () {
            Route::get('/', LaporanHarianIndex::class)->name('index');
            Route::get('/create', LaporanHarianCreate::class)
                ->middleware('can:laporan_create')
                ->name('create');
            Route::get('/{laporanHarian}', LaporanHarianShow::class)
                ->middleware('can:laporan_show')
                ->name('show');
            Route::get('/{laporanHarian}/edit', LaporanHarianEdit::class)
                ->middleware('can:laporan_update')
                ->name('edit');
        });

        Route::prefix('mingguan')->name('laporan-mingguan.')->group(function () {
            Route::get('/', LaporanMingguanIndex::class)->name('index');
            Route::get('/create', LaporanMingguanCreate::class)
                ->middleware('can:laporan_create')
                ->name('create');
            Route::get('/{laporanMingguan}', LaporanMingguanShow::class)
                ->middleware('can:laporan_show')
                ->name('show');
            Route::get('/{laporanMingguan}/edit', LaporanMingguanEdit::class)
                ->middleware('can:laporan_update')
                ->name('edit');
        });

        Route::prefix('bulanan')->name('laporan-bulanan.')->group(function () {
            Route::get('/', LaporanBulananIndex::class)->name('index');
            Route::get('/create', LaporanBulananCreate::class)
                ->middleware('can:laporan_create')
                ->name('create');
            Route::get('/{laporanBulanan}', LaporanBulananShow::class)
                ->middleware('can:laporan_show')
                ->name('show');
            Route::get('/{laporanBulanan}/edit', LaporanBulananEdit::class)
                ->middleware('can:laporan_update')
                ->name('edit');
        });

        // Laporan Final = satu dokumen per folder proyek — route per kapal
        // namun semua kapal dalam folder menunjuk record yang sama.
        Route::get('/final', LaporanFinalIndex::class)->name('laporan-final.index');
    });

    // File lampiran/NC di-serve via route (bukan base64 di payload Livewire):
    // request HTTP biasa + browser cache. Akses = izin lampiran_preview +
    // scope data kapal owner (User::canAccessDataKapal). ID terenkripsi.
    Route::get('/laporan-lampiran/{lampiran}/file', function (LaporanLampiran $lampiran) {
        $lampiran->loadMissing('laporanHarian.dataKapal');
        $dataKapal = $lampiran->laporanHarian?->dataKapal;

        abort_unless($dataKapal && auth()->user()->canAccessDataKapal($dataKapal), 403);
        abort_unless(
            $lampiran->isFileCompleted() && $lampiran->file_path && Storage::disk()->exists($lampiran->file_path),
            404
        );

        return Storage::disk()->response($lampiran->file_path, $lampiran->file_name, [
            'Cache-Control' => 'private, max-age=86400, immutable',
        ]);
    })->middleware('can:laporan_lampiran_preview')->name('laporan-lampiran.file');

    Route::get('/laporan-nc-foto/{foto}/file', function (LaporanNcFoto $foto) {
        $dataKapal = $foto->loadMissing('nc.dataKapal')->nc?->dataKapal;

        abort_unless($dataKapal && auth()->user()->canAccessDataKapal($dataKapal), 403);
        abort_unless(
            $foto->isFileCompleted() && $foto->file_path && Storage::disk()->exists($foto->file_path),
            404
        );

        return Storage::disk()->response($foto->file_path, $foto->file_name, [
            'Cache-Control' => 'private, max-age=86400, immutable',
        ]);
    })->middleware('can:laporan_lampiran_preview')->name('laporan-nc-foto.file');

    // Scan Form NC bertanda tangan (preview inline PDF/gambar)
    Route::get('/laporan-nc-form/{form}/file', function (LaporanNcForm $form) {
        $form->loadMissing('dataKapal');

        abort_unless($form->dataKapal && auth()->user()->canAccessDataKapal($form->dataKapal), 403);
        abort_unless(
            $form->isFileCompleted() && $form->file_path && Storage::disk()->exists($form->file_path),
            404
        );

        return Storage::disk()->response($form->file_path, $form->file_name, [
            'Cache-Control' => 'private, no-cache',
        ]);
    })->middleware('can:laporan_lampiran_preview')->name('laporan-nc-form.file');

    // File lampiran rapat (pola yang sama: izin + scope data kapal, ID terenkripsi)
    Route::get('/rapat-file/{file}/file', function (RapatFile $file) {
        $dataKapal = $file->loadMissing('rapat.dataKapal')->rapat?->dataKapal;

        abort_unless($dataKapal && auth()->user()->canAccessDataKapal($dataKapal), 403);
        abort_unless(
            $file->isFileCompleted() && $file->file_path && Storage::disk()->exists($file->file_path),
            404
        );

        return Storage::disk()->response($file->file_path, $file->file_name, [
            'Cache-Control' => 'private, max-age=86400, immutable',
        ]);
    })->middleware('can:proyek_data_view')->name('rapat-file.file');

    // File lampiran pengujian (pola yang sama: izin + scope data kapal, ID terenkripsi)
    Route::get('/pengujian-file/{file}/file', function (PengujianFile $file) {
        $dataKapal = $file->loadMissing('pengujian.dataKapal')->pengujian?->dataKapal;

        abort_unless($dataKapal && auth()->user()->canAccessDataKapal($dataKapal), 403);
        abort_unless(
            $file->isFileCompleted() && $file->file_path && Storage::disk()->exists($file->file_path),
            404
        );

        return Storage::disk()->response($file->file_path, $file->file_name, [
            'Cache-Control' => 'private, max-age=86400, immutable',
        ]);
    })->middleware('can:proyek_data_view')->name('pengujian-file.file');

    // File lampiran adendum Kurva-S (pola yang sama: izin + scope data kapal, ID terenkripsi)
    Route::get('/kurva-s-adendum-file/{file}/file', function (KurvaSAdendumFile $file) {
        $dataKapal = $file->loadMissing('adendum.dataKapal')->adendum?->dataKapal;

        abort_unless($dataKapal && auth()->user()->canAccessDataKapal($dataKapal), 403);
        abort_unless(
            $file->isFileCompleted() && $file->file_path && Storage::disk()->exists($file->file_path),
            404
        );

        return Storage::disk()->response($file->file_path, $file->file_name, [
            'Cache-Control' => 'private, max-age=86400, immutable',
        ]);
    })->middleware('can:manage_kurva_s')->name('kurva-s-adendum-file.file');

    // Settings Routes - each route checks its own permission
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/cctv', CctvProjectIndex::class)->middleware('can:cctv_view')->name('cctv');
        Route::get('/cctv/{dataKapal}', CctvSettings::class)->middleware('can:cctv_view')->name('cctv.project');
        Route::get('/system', function () {
            return view('settings.system');
        })->middleware('can:configuration_view')->name('system');

        Route::get('/users', function () {
            return view('settings.users');
        })->middleware('can:users_view')->name('users');

        Route::get('/roles', function () {
            return view('settings.roles');
        })->middleware('can:roles_view')->name('roles');
    });
});

require __DIR__.'/auth.php';
