@extends('layouts.admin')
@section('title', 'Tambah pendaftaran susulan')
@section('admin-content')
<div class="section-head">
    <div><div class="eyebrow">{{ $event->name }}</div><h2>Tambah pendaftaran susulan</h2></div>
    <a class="btn btn-light" href="{{ route('admin.registrations.index', ['event_id' => $event->id]) }}">Kembali ke data pendaftar</a>
</div>

@if($categories->isEmpty())
    <div class="alert">Tambahkan kategori di <a href="{{ route('admin.events.edit', $event) }}">Edit Event</a> sebelum mencatat peserta.</div>
@else
    <form class="panel stack" method="post" action="{{ route('admin.events.offline-registrations.store', $event) }}">
        @csrf
        <input type="hidden" name="submission_token" value="{{ Str::isUuid(old('submission_token')) ? old('submission_token') : $submissionToken }}">
        <div class="fields-2">
            <label class="field">Kategori
                <select name="category_id" id="offline-category" required>
                    <option value="">Pilih kategori</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" data-jersey="{{ $category->includes_jersey ? '1' : '0' }}"
                            @selected(old('category_id') == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field">Ukuran jersey
                <select name="jersey_size" id="offline-jersey">
                    <option value="">Pilih ukuran jika kategori termasuk jersey</option>
                    @foreach(['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL'] as $size)
                        <option value="{{ $size }}" @selected(old('jersey_size') === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <h3>Identitas peserta</h3>
        <div class="fields-2">
            <label class="field">Nama lengkap <input name="participant_name" value="{{ old('participant_name') }}" maxlength="255" required></label>
            <label class="field">Nickname untuk BIB <input name="nickname" value="{{ old('nickname') }}" maxlength="10" required></label>
            <label class="field">Email aktif <input type="email" name="participant_email" value="{{ old('participant_email') }}" maxlength="255" required></label>
            <label class="field">Nomor WhatsApp <input type="tel" name="phone" value="{{ old('phone') }}" maxlength="30" required></label>
            <label class="field">Tanggal lahir <input type="date" name="birth_date" value="{{ old('birth_date') }}" required></label>
            <label class="field">Gender
                <select name="gender" required>
                    <option value="">Pilih</option>
                    <option value="male" @selected(old('gender') === 'male')>Laki-laki</option>
                    <option value="female" @selected(old('gender') === 'female')>Perempuan</option>
                </select>
            </label>
        </div>
        <h3>Kesehatan dan kontak darurat</h3>
        <div class="fields-2">
            <label class="field">Golongan darah
                <select name="blood_type" required>
                    @foreach(['' => 'Pilih', 'A' => 'A', 'B' => 'B', 'AB' => 'AB', 'O' => 'O', '-' => 'Tidak tahu'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('blood_type') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field">Nama kontak darurat <input name="emergency_contact_name" value="{{ old('emergency_contact_name') }}" maxlength="255" required></label>
            <label class="field">Nomor kontak darurat <input type="tel" name="emergency_contact_phone" value="{{ old('emergency_contact_phone') }}" maxlength="30" required></label>
        </div>
        <h3>Pembayaran offline</h3>
        <label class="field">Nominal yang diterima (Rp)
            <input type="number" name="amount" value="{{ old('amount') }}" min="1" max="9999999999" step="1" required>
        </label>
        <div class="field">
            <label class="inline-check">
                <input type="checkbox" name="payment_received" value="1" @checked(old('payment_received')) required>
                Pembayaran peserta sudah diterima lunas
            </label>
        </div>
        <div class="actions"><button class="btn btn-lime">Simpan dan kirim email</button></div>
    </form>
    <script>
        (() => {
            const category = document.getElementById('offline-category');
            const jersey = document.getElementById('offline-jersey');
            const updateJersey = () => {
                const includesJersey = category.selectedOptions[0]?.dataset.jersey === '1';
                jersey.required = includesJersey;
                jersey.disabled = !includesJersey;
            };
            category.addEventListener('change', updateJersey);
            updateJersey();
        })();
    </script>
@endif
@endsection
