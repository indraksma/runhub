@extends('layouts.admin')
@section('title', 'Rincian pengiriman race pack')
@section('admin-content')
@php
    $statuses = [
        'queued' => 'Dalam antrean',
        'sending' => 'Sedang dikirim',
        'sent' => 'Berhasil dikirim',
        'failed' => 'Gagal',
    ];
@endphp
<div class="section-head">
    <div><div class="eyebrow">{{ $event->name }}</div><h2>Rincian pengiriman race pack</h2></div>
    <a class="btn btn-light" href="{{ route('admin.events.racepack.index', $event) }}">Kembali ke pengiriman</a>
</div>
<div class="panel stack">
    <div><strong>Subjek</strong><div>{{ $mailing->subject }}</div></div>
    <details>
        <summary>Isi pengumuman</summary>
        <div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $mailing->body }}</div>
    </details>
    <form class="actions" method="get" action="{{ route('admin.events.racepack.show', [$event, $mailing]) }}">
        <div class="field">
            <label for="race-pack-delivery-status">Status email</label>
            <select id="race-pack-delivery-status" name="status">
                <option value="">Semua status</option>
                @foreach($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-light">Tampilkan</button>
    </form>
</div>
<div class="table-wrap" style="margin-top:20px">
    <table aria-label="Penerima email">
        <thead><tr><th>Pendaftar</th><th>Email tujuan</th><th>Status</th><th>Waktu kirim</th></tr></thead>
        <tbody>
            @forelse($recipients as $recipient)
                <tr>
                    <td>{{ $recipient->registration?->participant_name ?? '—' }}<br><small>{{ $recipient->registration?->invoice_number }}</small></td>
                    <td>{{ $recipient->email }}</td>
                    <td>{{ $statuses[$recipient->status] }}</td>
                    <td>{{ $recipient->sent_at?->format('d M Y H:i') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Tidak ada penerima yang sesuai.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="payment-pagination">{{ $recipients->links() }}</div>
@if(session('clear_race_pack_selection'))
    <script>
        try {
            sessionStorage.removeItem(@js('race-pack-selection:'.auth()->id().':'.$event->id));
        } catch (error) {
            // Selection can also be cleared from the recipient list.
        }
    </script>
@endif
@endsection
