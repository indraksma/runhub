@php
    $oldDescription = old('racepack_information_html');
    $description = array_key_exists('racepack_information_html', session()->getOldInput())
        ? app(\App\Services\RacePackDescription::class)->render(is_string($oldDescription) ? $oldDescription : null, true)
        : $event->racePackInformationHtml();
@endphp
<label id="racepack-information-label" for="racepack-information">Informasi pengambilan race pack</label>
<input id="racepack-information-html" type="hidden" name="racepack_information_html" value="{{ $description }}">
<trix-editor id="racepack-information" input="racepack-information-html" aria-labelledby="racepack-information-label"
    aria-describedby="racepack-information-help" placeholder="Jadwal, lokasi, dan persyaratan pengambilan"></trix-editor>
<small id="racepack-information-help" class="muted">Tempel URL lengkap atau pilih teks lalu gunakan tombol tautan. Deskripsi ini juga digunakan untuk email.</small>
<script>
    (() => {
        const editor = document.getElementById('racepack-information');
        editor.addEventListener('trix-file-accept', event => event.preventDefault());
        editor.addEventListener('trix-initialize', () => {
            editor.toolbarElement.querySelector('[data-trix-button-group="file-tools"]')?.remove();
        });
    })();
</script>
