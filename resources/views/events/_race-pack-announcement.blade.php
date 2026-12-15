@if($event->hasPublicRacePackAnnouncement())
    <button type="button" class="btn btn-light" id="open-race-pack-announcement">Pengambilan Race Pack</button>
    <dialog class="detail-modal race-pack-modal" id="race-pack-announcement"
        aria-labelledby="race-pack-title"
        data-version="{{ $event->id }}-{{ $event->racepack_announcement_revision ?? hash('sha256', (string) $event->racepack_information) }}">
        <div class="detail-modal-head">
            <h3 id="race-pack-title">Pengambilan Race Pack</h3>
            <form method="dialog">
                <button class="modal-close" aria-label="Tutup pengumuman">×</button>
            </form>
        </div>
        <div class="detail-modal-body" role="region" aria-label="Isi pengumuman race pack" tabindex="0">
            @include('events._race-pack-announcement-content')
        </div>
    </dialog>
    <noscript><div class="stack">@include('events._race-pack-announcement-content')</div></noscript>
    <script>
        (() => {
            const dialog = document.getElementById('race-pack-announcement');
            const trigger = document.getElementById('open-race-pack-announcement');
            const key = `race-pack-announcement:${dialog.dataset.version}`;

            trigger.addEventListener('click', () => dialog.showModal());
            dialog.addEventListener('close', () => trigger.focus());
            try {
                if (!sessionStorage.getItem(key)) {
                    dialog.showModal();
                    sessionStorage.setItem(key, 'shown');
                }
            } catch (error) {
                // The announcement remains accessible from the button when storage is unavailable.
            }
        })();
    </script>
@endif
