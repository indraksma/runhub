@extends('layouts.admin')
@section('title', 'Pratinjau email race pack')
@section('admin-content')
<div class="section-head">
    <div><div class="eyebrow">{{ $event->name }}</div><h2>Pratinjau email race pack</h2></div>
</div>
<div class="panel stack">
    <p>Email akan dikirim secara individual kepada <strong>{{ $draft['count'] }} {{ $verifiedOnly ? 'peserta terverifikasi' : 'pendaftar' }}</strong>.</p>
    <div><strong>Subjek</strong><div>{{ $draft['subject'] }}</div></div>
    <div><strong>Isi pengumuman</strong><div class="race-pack-announcement-text">{!! $draft['html'] !!}</div></div>
    <form class="actions" method="post" action="{{ route('admin.events.racepack.send', $event) }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <button class="btn btn-lime">Konfirmasi dan kirim</button>
        <a class="btn btn-light" href="{{ route('admin.events.racepack.index', $event) }}">Kembali ke pilihan penerima</a>
    </form>
</div>
@endsection
