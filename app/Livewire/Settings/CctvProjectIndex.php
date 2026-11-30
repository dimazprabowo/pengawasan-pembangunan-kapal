<?php

namespace App\Livewire\Settings;

use App\Livewire\Traits\HasDataKapalFilter;
use App\Livewire\Traits\HasNotification;
use App\Livewire\Traits\HasTableSorting;
use App\Models\CctvConfiguration;
use App\Services\CctvService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Crypt;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app', ['title' => 'Pengaturan - CCTV'])]
class CctvProjectIndex extends Component
{
    use AuthorizesRequests, HasDataKapalFilter, HasNotification, HasTableSorting, WithPagination;

    public string $search = '';

    public ?int $ownerFilter = null;

    public ?int $galanganFilter = null;

    public int $perPage = 10;

    public bool $filterChanged = false;

    public function mount(): void
    {
        $this->authorize('viewAny', CctvConfiguration::class);
        $this->sortField = 'nama';
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'ownerFilter', 'galanganFilter', 'perPage'], true)) {
            $this->resetPage();
            $this->filterChanged = true;
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'ownerFilter', 'galanganFilter', 'perPage']);
        $this->resetPage();
        $this->filterChanged = true;
    }

    public function openProject(string $key)
    {
        $this->authorize('viewAny', CctvConfiguration::class);
        try {
            $id = Crypt::decryptString($key);
        } catch (DecryptException) {
            abort(404);
        }
        $project = $this->getDataKapalQuery()->findOrFail($id);
        $this->authorize('viewProject', [CctvConfiguration::class, $project]);

        return $this->redirect(route('settings.cctv.project', $project), navigate: true);
    }

    public function render(CctvService $service)
    {
        $this->authorize('viewAny', CctvConfiguration::class);
        $accessible = $this->getDataKapalList();
        $projects = $service->projects($this->getDataKapalQuery(), $this->search, $this->ownerFilter, $this->galanganFilter, $this->perPage, $this->sortField, $this->sortDir);
        if ($this->filterChanged) {
            $this->notifyInfo("Ditemukan {$projects->total()} data proyek.");
            $this->filterChanged = false;
        }

        return view('livewire.settings.cctv-project-index', [
            'projects' => $projects,
            'ownerOptions' => $accessible->pluck('owner')->filter()->unique('id')->sortBy('name')->map(fn ($owner) => ['value' => $owner->id, 'label' => $owner->name])->values()->all(),
            'galanganOptions' => $accessible->pluck('galangan')->filter()->unique('id')->sortBy('nama')->map(fn ($galangan) => ['value' => $galangan->id, 'label' => $galangan->nama])->values()->all(),
        ]);
    }
}
