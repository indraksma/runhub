<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreOfflineRegistrationRequest;
use App\Models\Event;
use App\Services\RegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OfflineRegistrationController extends Controller
{
    public function create(Event $event): View
    {
        Gate::authorize('manage', $event);
        abort_unless($event->allowsOfflineRegistration(), 404);

        return view('admin.registrations.offline', [
            'event' => $event,
            'categories' => $event->categories()->orderBy('name')->get(),
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function store(StoreOfflineRegistrationRequest $request, Event $event, RegistrationService $service): RedirectResponse
    {
        $registration = $service->registerOffline($event, $request->validated(), $request->user());

        return to_route('admin.registrations.index', ['event_id' => $event->id, 'search' => $registration->invoice_number])
            ->with('success', "Pendaftaran {$registration->participant_name} tercatat. Invoice {$registration->invoice_number}, BIB {$registration->bib_number}. Kedua email telah dimasukkan ke antrean.");
    }
}
