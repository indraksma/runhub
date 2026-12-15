@extends('layouts.admin')
@section('title', 'Kirim email race pack')
@section('admin-content')
@php
    $statusLabels = [
        'pending_payment' => 'Menunggu pembayaran',
        'awaiting_verification' => 'Menunggu verifikasi',
        'verified' => 'Terverifikasi',
        'rejected' => 'Ditolak',
        'cancelled' => 'Dibatalkan',
    ];
@endphp
<div class="section-head">
    <div><div class="eyebrow">{{ $event->name }}</div><h2>Kirim email race pack</h2></div>
    <a class="btn btn-light" href="{{ route('admin.events.edit', $event) }}">Edit Event</a>
</div>

@if(blank($event->racepack_information))
    <p class="alert">Simpan informasi pengambilan race pack di Edit Event untuk membuat pengumuman email.</p>
@else
    <form class="panel stack" id="race-pack-audience" method="post" action="{{ route('admin.events.racepack.preview', $event) }}"
        data-selection-key="race-pack-selection:{{ auth()->id() }}:{{ $event->id }}">
        @csrf
        <input type="hidden" name="selection" value="[]">
        <div class="field">
            <label for="race-pack-mode">Penerima</label>
            <select id="race-pack-mode" name="mode">
                <option value="all" @selected(old('mode') === 'all')>Semua pendaftar ({{ $total }})</option>
                <option value="verified" @selected(old('mode') === 'verified')>Peserta terverifikasi ({{ $verifiedTotal }})</option>
                <option value="manual" @selected(old('mode') === 'manual')>Pilih manual</option>
            </select>
            <small class="muted">Opsi semua pendaftar dan peserta terverifikasi berlaku untuk seluruh event, termasuk di luar hasil filter tabel.</small>
        </div>
        <div class="actions">
            <button class="btn btn-lime" @disabled($total === 0)>Pratinjau email</button>
            <button class="btn btn-light" type="button" id="race-pack-clear-selection" style="display:none">Kosongkan pilihan</button>
            <span id="race-pack-selected-count" aria-live="polite"></span>
        </div>
    </form>

    <form class="panel stack" style="margin-top:20px" method="get" action="{{ route('admin.events.racepack.index', $event) }}">
        <div class="fields-2">
            <div class="field">
                <label for="race-pack-search">Cari pendaftar</label>
                <input id="race-pack-search" name="search" value="{{ $search }}" maxlength="255" placeholder="Nama, email, atau nomor invoice">
            </div>
            <div class="field">
                <label for="race-pack-status">Status pendaftaran</label>
                <select id="race-pack-status" name="status">
                    <option value="">Semua status</option>
                    @foreach($statuses as $value)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $statusLabels[$value] ?? $value }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="actions"><button class="btn">Terapkan filter</button></div>
    </form>

    <div class="table-wrap" style="margin-top:20px">
        <table aria-label="Pendaftar event">
            <thead><tr><th>Pilih</th><th>Nama</th><th>Email</th><th>Invoice</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($registrations as $registration)
                    <tr>
                        <td><input type="checkbox" value="{{ $registration->id }}" data-race-pack-registration
                            aria-label="Pilih {{ $registration->participant_name }}, {{ $registration->invoice_number }}"></td>
                        <td>{{ $registration->participant_name }}</td>
                        <td>{{ $registration->participant_email }}</td>
                        <td>{{ $registration->invoice_number }}</td>
                        <td>{{ $statusLabels[$registration->status] ?? $registration->status }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">Tidak ada pendaftar yang sesuai.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="payment-pagination">{{ $registrations->links() }}</div>

    <script>
        (() => {
            const form = document.getElementById('race-pack-audience');
            const key = form.dataset.selectionKey;
            const mode = form.elements.mode;
            const clear = document.getElementById('race-pack-clear-selection');
            const count = document.getElementById('race-pack-selected-count');
            const checkboxes = document.querySelectorAll('[data-race-pack-registration]');
            let selected = new Set();

            try {
                const saved = JSON.parse(sessionStorage.getItem(key));
                if (saved) {
                    selected = new Set(saved.ids);
                    mode.value = saved.mode;
                }
            } catch (error) {
                // Keep the current page usable when session storage is unavailable.
            }

            const update = () => {
                checkboxes.forEach(box => { box.checked = selected.has(box.value); });
                form.elements.selection.value = JSON.stringify([...selected]);
                count.textContent = mode.value === 'manual' ? `${selected.size} pendaftar dipilih` : '';
                clear.style.display = mode.value === 'manual' && selected.size > 0 ? '' : 'none';
                try {
                    sessionStorage.setItem(key, JSON.stringify({ ids: [...selected], mode: mode.value }));
                } catch (error) {
                    // The current selection remains available until navigation.
                }
            };

            checkboxes.forEach(box => box.addEventListener('change', () => {
                if (box.checked) {
                    selected.add(box.value);
                    mode.value = 'manual';
                } else {
                    selected.delete(box.value);
                }
                update();
            }));
            clear.addEventListener('click', () => {
                selected.clear();
                update();
            });
            mode.addEventListener('change', update);
            form.addEventListener('submit', update);
            window.addEventListener('pageshow', event => {
                if (event.persisted) window.location.reload();
            });
            update();
        })();
    </script>
@endif

<section class="stack" style="margin-top:28px" aria-labelledby="race-pack-history">
    <h3 id="race-pack-history">Riwayat pengiriman</h3>
    <div class="table-wrap">
        <table aria-label="Riwayat pengiriman">
            <thead><tr><th>Waktu</th><th>Dalam antrean</th><th>Berhasil</th><th>Gagal</th><th></th></tr></thead>
            <tbody>
                @forelse($mailings as $mailing)
                    <tr>
                        <td>{{ $mailing->created_at->format('d M Y H:i') }}</td>
                        <td>{{ $mailing->pending_count }}</td>
                        <td>{{ $mailing->sent_count }}</td>
                        <td>{{ $mailing->failed_count }}</td>
                        <td><a href="{{ route('admin.events.racepack.show', [$event, $mailing]) }}">Lihat pengiriman</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5">Belum ada pengiriman.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $mailings->links() }}
</section>
@endsection
