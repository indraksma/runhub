<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PreviewRacePackMailingRequest;
use App\Models\Event;
use App\Services\RacePackMailingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RacePackMailingController extends Controller
{
    public function index(Request $request, Event $event, RacePackMailingService $service): View
    {
        Gate::authorize('manage', $event);

        $filters = $request->validate(['search' => 'nullable|string|max:255', 'status' => 'nullable|string|max:50']);
        $search = $filters['search'] ?? '';
        $status = $filters['status'] ?? '';
        $registrations = $service->registrations($event);

        return view('admin.race-pack.index', [
            'event' => $event,
            'search' => $search,
            'status' => $status,
            'statuses' => (clone $registrations)->distinct()->orderBy('status')->pluck('status'),
            'total' => (clone $registrations)->count(),
            'verifiedTotal' => $service->registrations($event, verifiedOnly: true)->count(),
            'registrations' => $registrations
                ->when($status !== '', fn (Builder $query) => $query->where('status', $status))
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $query->where(function (Builder $query) use ($search): void {
                        $query->whereLike('participant_name', "%{$search}%")
                            ->orWhereLike('participant_email', "%{$search}%")
                            ->orWhereLike('invoice_number', "%{$search}%");
                    });
                })->orderBy('id')->paginate(20)->withQueryString(),
            'mailings' => $event->racePackMailings()
                ->withCount([
                    'recipients as pending_count' => fn (Builder $query) => $query->whereIn('status', ['queued', 'sending']),
                    'recipients as sent_count' => fn (Builder $query) => $query->where('status', 'sent'),
                    'recipients as failed_count' => fn (Builder $query) => $query->where('status', 'failed'),
                ])->latest('id')->paginate(10, pageName: 'history')->withQueryString(),
        ]);
    }

    public function preview(PreviewRacePackMailingRequest $request, Event $event, RacePackMailingService $service): View|RedirectResponse
    {
        $data = $request->validated();
        $registrationIds = $data['mode'] === 'manual' ? array_map(intval(...), $data['registration_ids']) : null;
        $verifiedOnly = $data['mode'] === 'verified';

        try {
            $draft = $service->preview($event, $registrationIds, $verifiedOnly);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput($request->only('mode'));
        }

        $token = (string) Str::uuid();
        $request->session()->put("race_pack_preview.{$event->id}", [
            'token' => $token,
            'registration_ids' => $registrationIds,
            'verified_only' => $verifiedOnly,
            'fingerprint' => $draft['fingerprint'],
            'expires_at' => now()->addMinutes(30)->timestamp,
        ]);

        return view('admin.race-pack.preview', compact('event', 'draft', 'token', 'verifiedOnly'));
    }

    public function send(Request $request, Event $event, RacePackMailingService $service): RedirectResponse
    {
        Gate::authorize('manage', $event);
        $data = $request->validate(['token' => 'required|uuid']);
        $sessionKey = "race_pack_preview.{$event->id}";

        try {
            $mailing = $service->confirm($event, $data['token'], $request->session()->get($sessionKey));
        } catch (ValidationException $exception) {
            return to_route('admin.events.racepack.index', $event)->withErrors($exception->errors());
        }

        if ($request->session()->get($sessionKey.'.token') === $data['token']) {
            $request->session()->forget($sessionKey);
        }

        return to_route('admin.events.racepack.show', [$event, $mailing])
            ->with('success', 'Pengiriman email sudah dimasukkan ke antrean.')
            ->with('clear_race_pack_selection', true);
    }

    public function show(Request $request, Event $event, int $mailing): View
    {
        Gate::authorize('manage', $event);
        $mailing = $event->racePackMailings()->findOrFail($mailing);
        $filters = $request->validate(['status' => 'nullable|in:queued,sending,sent,failed']);
        $status = $filters['status'] ?? '';

        $recipients = $mailing->recipients()
            ->with('registration:id,participant_name,invoice_number')
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status))
            ->orderBy('id')->paginate(20)->withQueryString();

        return view('admin.race-pack.show', compact('event', 'mailing', 'recipients', 'status'));
    }
}
