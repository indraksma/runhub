@php
    $savedPaths = $event->racepack_image_paths ?? [];
    $previousOrder = array_filter((array) old('racepack_image_order'), 'is_string');
    $orderedPaths = array_unique([...array_intersect($previousOrder, $savedPaths), ...$savedPaths]);
@endphp
<label for="racepack-images">Gambar pengumuman race pack</label>
<input id="racepack-images" type="file" name="racepack_images[]" accept="image/jpeg,image/png,image/webp" multiple>
<small class="muted">JPG, PNG, atau WebP, maksimal 4 MB per gambar. Gunakan Naik atau Turun untuk mengatur urutan tampil di modal.</small>
<div class="race-pack-admin-images" id="racepack-image-list">
    @foreach($orderedPaths as $path)
        @php($url = Storage::disk('public')->url($path))
        <div class="stack">
            <input type="hidden" name="racepack_image_order[]" value="{{ $path }}">
            <small class="muted" data-image-position>Urutan {{ $loop->iteration }}</small>
            <a href="{{ $url }}" target="_blank" rel="noopener">
                <img src="{{ $url }}" alt="Lihat gambar race pack {{ $loop->iteration }}" loading="lazy">
            </a>
            <label class="inline-check">
                <input type="checkbox" name="remove_racepack_images[]" value="{{ $path }}"
                    @checked(in_array($path, (array) old('remove_racepack_images'), true))>
                <span data-remove-label>Hapus gambar {{ $loop->iteration }}</span>
            </label>
        </div>
    @endforeach
</div>
<span class="muted" id="racepack-order-status" role="status" hidden></span>
<template id="racepack-order-controls">
    <div class="actions">
        <button type="button" class="btn btn-light btn-sm" data-move="up">Naik</button>
        <button type="button" class="btn btn-light btn-sm" data-move="down">Turun</button>
    </div>
</template>
<template id="racepack-pending-image">
    <div class="stack" data-pending-image>
        <input type="hidden" name="racepack_image_order[]">
        <small class="muted" data-image-position></small>
        <img alt="">
        <small class="muted" style="overflow-wrap:anywhere" data-filename></small>
    </div>
</template>
<script>
    (() => {
        const input = document.getElementById('racepack-images');
        const list = document.getElementById('racepack-image-list');
        const status = document.getElementById('racepack-order-status');
        const controls = document.getElementById('racepack-order-controls');
        const pending = document.getElementById('racepack-pending-image');

        const update = () => {
            [...list.children].forEach((item, index) => {
                const position = index + 1;
                item.querySelector('[data-image-position]').textContent = `Urutan ${position}`;
                const up = item.querySelector('[data-move="up"]');
                const down = item.querySelector('[data-move="down"]');
                up.setAttribute('aria-label', `Naikkan gambar ${position}`);
                down.setAttribute('aria-label', `Turunkan gambar ${position}`);
                up.setAttribute('aria-disabled', index === 0);
                down.setAttribute('aria-disabled', position === list.children.length);
                const remove = item.querySelector('[data-remove-label]');
                if (remove) {
                    remove.textContent = `Hapus gambar ${position}`;
                    item.querySelector('img').alt = `Lihat gambar race pack ${position}`;
                }
            });
        };

        [...list.children].forEach(item => item.append(controls.content.cloneNode(true)));
        input.addEventListener('change', () => {
            list.querySelectorAll('[data-pending-image]').forEach(item => {
                URL.revokeObjectURL(item.querySelector('img').src);
                item.remove();
            });
            [...input.files].forEach((file, index) => {
                const item = pending.content.firstElementChild.cloneNode(true);
                item.querySelector('input').value = `new:${index}`;
                item.querySelector('img').src = URL.createObjectURL(file);
                item.querySelector('[data-filename]').textContent = file.name;
                item.append(controls.content.cloneNode(true));
                list.append(item);
            });
            status.hidden = true;
            update();
        });

        list.addEventListener('click', event => {
            const button = event.target.closest('[data-move]');
            if (!button || button.getAttribute('aria-disabled') === 'true') return;
            const item = button.parentElement.parentElement;
            if (button.dataset.move === 'up') {
                item.previousElementSibling.before(item);
            } else {
                item.nextElementSibling.after(item);
            }
            update();
            button.focus();
            status.hidden = false;
            status.textContent = `Gambar dipindahkan ke urutan ${[...list.children].indexOf(item) + 1}.`;
        });

        update();
    })();
</script>
