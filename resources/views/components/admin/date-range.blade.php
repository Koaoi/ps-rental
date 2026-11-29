<div class="date-range">
    <input type="date" class="input" wire:model.live="dateFrom" aria-label="Dari tanggal">
    <span class="muted small">sampai</span>
    <input type="date" class="input" wire:model.live="dateTo" aria-label="Sampai tanggal">
    <div class="segmented" role="group" aria-label="Rentang cepat">
        <button type="button" wire:click="setRange('today')">Hari ini</button>
        <button type="button" wire:click="setRange('week')">7 hari</button>
        <button type="button" wire:click="setRange('month')">Bulan ini</button>
    </div>
</div> 