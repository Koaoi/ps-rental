@if ($paginator->hasPages())
    <nav class="pager" role="navigation" aria-label="Paginasi">
        <button type="button" class="btn btn-sm" wire:click="previousPage" @disabled($paginator->onFirstPage())>Sebelumnya</button>
        <span class="pager-info">Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>
        <button type="button" class="btn btn-sm" wire:click="nextPage" @disabled(! $paginator->hasMorePages())>Berikutnya</button>
    </nav>
@endif