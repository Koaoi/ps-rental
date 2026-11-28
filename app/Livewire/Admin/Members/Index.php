<?php

namespace App\Livewire\Admin\Members;

use App\Livewire\AdminComponent;
use App\Livewire\Concerns\ManagesMemberForm;
use App\Livewire\Concerns\WithDataTable;
use App\Models\Member;
use App\Support\Phone;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

#[Layout('layouts.admin')]
#[Title('Member')]
class Index extends AdminComponent
{
    use ManagesMemberForm, WithDataTable;

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(as: 'sumber', except: '')]
    public string $sourceFilter = '';

    protected function sortableFields(): array
    {
        return ['name', 'member_code', 'total_points', 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSourceFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'statusFilter', 'sourceFilter');
        $this->resetPage();
    }

    public function render()
    {
        [$field, $direction] = $this->sortState();
        $term = $this->searchTerm();

        $query = Member::query()
            ->when($term !== '', function ($q) use ($term) {
                $fragment = Phone::fragment($term);

                $q->where(function ($w) use ($fragment) {
                    $w->where('name', 'like', $this->likeTerm())
                        ->orWhere('member_code', 'like', $this->likeTerm());

                    if (strlen($fragment) >= 3) {
                        $w->orWhere('whatsapp', 'like', '%'.addcslashes($fragment, '%_\\').'%');
                    }
                });
            })
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when(in_array($this->sourceFilter, ['cashier', 'guest', 'admin'], true),
                fn ($q) => $q->where('source', $this->sourceFilter));

        // $field berasal dari daftar putih sortableFields().
        $query->orderBy($field, $direction)->orderByDesc('id');

        return view('livewire.admin.members.index', [
            'members' => $this->paginateRows($query),
            'sort' => [$field, $direction],
        ]);
    }
}