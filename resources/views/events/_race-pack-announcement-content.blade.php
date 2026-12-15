@if(filled($event->racepack_information))
    <div class="race-pack-announcement-text">{!! $event->racePackInformationHtml() !!}</div>
@endif
@foreach($event->racepack_image_paths ?? [] as $path)
    @php($url = Storage::disk('public')->url($path))
    <a class="race-pack-announcement-image" href="{{ $url }}" target="_blank" rel="noopener">
        <img src="{{ $url }}" alt="Lihat gambar pengumuman race pack {{ $loop->iteration }} dalam ukuran penuh" loading="lazy">
    </a>
@endforeach
