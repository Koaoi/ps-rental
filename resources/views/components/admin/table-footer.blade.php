@props(['rows'])

<div class="table-foot">
    <div class="muted small">
        @if ($rows->total() > 0)
            Menampilkan {{ $rows->firstItem() }}-{{ $rows->lastItem() }} dari {{ $rows->total() }} data
        @else
            Tidak ada data
        @endif
    </div>
    <div class="foot-right">
        <label class="per-page muted small">
            Per halaman
            <select class="select select-sm" wire:model.live="perPage">
                <option value="10">10</option>
                <option value="25">25</option>
                <option value="50">50</option>
            </select>
        </label>
        {{ $rows->links() }}
    </div>
</div>