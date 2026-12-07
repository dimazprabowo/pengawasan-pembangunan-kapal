<?php

namespace Tests\Support;

use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Host minimal untuk merender section Dokumen Pendukung dalam konteks
 * Livewire nyata (x-searchable-select memakai @entangle yang butuh
 * $__livewire — tidak bisa dirender standalone via $this->blade()).
 */
class ExternalSectionHost extends Component
{
    use WithFileUploads;

    public array $laporanExternal = [];

    public ?string $deletingExternalId = null;

    public ?int $day = null;

    public function render()
    {
        view()->addLocation(base_path('tests/Support/views'));

        return view('external-section-host');
    }
}
