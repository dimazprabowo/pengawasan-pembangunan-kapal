<?php

namespace App\Livewire\Pages;

use App\Livewire\Traits\HasCctvPlayback;
use App\Livewire\Traits\HasDataKapalFilter;
use App\Livewire\Traits\HasNotification;
use App\Models\CctvConfiguration;
use App\Services\CctvService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class DashboardCctv extends Component
{
    use AuthorizesRequests, HasCctvPlayback, HasDataKapalFilter, HasNotification, WithPagination;

    #[Locked]
    public ?int $dataKapalId = null;

    public function mount(?int $dataKapalId = null): void
    {
        $this->authorize('watch', CctvConfiguration::class);
        $this->dataKapalId = $dataKapalId;
        $this->resetPage('cameraPage');
    }

    private function cctvKapalIds(): array
    {
        return $this->dataKapalId === null ? [] : $this->getDataKapalQuery()->whereKey($this->dataKapalId)->pluck('id')->all();
    }

    public function render(CctvService $service)
    {
        $this->authorize('watch', CctvConfiguration::class);

        return view('livewire.pages.dashboard-cctv', ['cameras' => $service->cameras($this->cctvKapalIds(), perPage: 10, activeOnly: true)]);
    }
}
