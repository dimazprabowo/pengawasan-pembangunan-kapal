<?php

namespace App\Exports;

use App\Models\User;
use App\Traits\HasDynamicLike;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class UsersExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    use Exportable, HasDynamicLike;

    protected ?string $search;

    protected ?string $roleFilter;

    protected ?string $statusFilter;

    protected ?string $approvalStatus;

    public function __construct(?string $search = null, ?string $roleFilter = null, ?string $statusFilter = null, ?string $approvalStatus = null)
    {
        $this->search = $search;
        $this->roleFilter = $roleFilter;
        $this->statusFilter = $statusFilter;
        $this->approvalStatus = $approvalStatus;
    }

    public function query(): Builder
    {
        $query = User::with(['roles', 'owner']);

        if ($this->search) {
            $operator = $this->getLikeOperator();
            $query->where(function ($q) use ($operator) {
                $q->where('name', $operator, "%{$this->search}%")
                    ->orWhere('email', $operator, "%{$this->search}%")
                    ->orWhere('phone', $operator, "%{$this->search}%")
                    ->orWhere('position', $operator, "%{$this->search}%");
            });
        }

        if ($this->roleFilter) {
            $query->role($this->roleFilter);
        }

        if ($this->statusFilter !== null && $this->statusFilter !== '') {
            $query->where('is_active', $this->statusFilter === '1');
        }

        if ($this->approvalStatus !== null && $this->approvalStatus !== '') {
            $query->where('approval_status', $this->approvalStatus);
        }

        return $query->orderBy('name');
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama',
            'Email',
            'Telepon',
            'Posisi/Jabatan',
            'Role',
            'Owner',
            'Status Approval',
            'Status',
            'Tanggal Dibuat',
        ];
    }

    public function map($user): array
    {
        static $no = 0;
        $no++;

        return [
            $no,
            $user->name,
            $user->email,
            $user->phone ?? '-',
            $user->position ?? '-',
            ucfirst($user->getRoleNames()->join(', ') ?: 'No Role'),
            $user->owner->name ?? '-',
            $user->approval_status->label(),
            $user->is_active ? 'Aktif' : 'Nonaktif',
            $user->created_at->format('d/m/Y H:i'),
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '2563EB'],
                ],
            ],
        ];
    }
}
