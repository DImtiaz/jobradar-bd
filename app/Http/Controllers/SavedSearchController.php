<?php

namespace App\Http\Controllers;

use App\Models\SavedSearch;
use App\Services\SearchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SavedSearchController extends Controller
{
    public function index(Request $request): View
    {
        return view('saved-searches.index', [
            'savedSearches' => $request->user()->savedSearches()->latest()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:200'],
            'filters' => ['nullable', 'array'],
            'notify' => ['nullable', 'boolean'],
        ]);

        $query = trim((string) ($data['q'] ?? ''));
        $filters = collect(SearchService::normalizeFilters($data['filters'] ?? []))->except('sort')->all();
        ksort($filters);
        $user = $request->user();

        // Saving the same search again just updates it.
        $existing = $user->savedSearches()->where('query', $query)->get()
            ->first(fn (SavedSearch $s) => $s->matchFilters() == $filters);

        if (! $existing && $user->savedSearches()->count() >= SavedSearch::MAX_PER_USER) {
            throw ValidationException::withMessages(['name' => 'You can keep up to '.SavedSearch::MAX_PER_USER.' saved searches. Delete one first.']);
        }

        $saved = $existing ?? new SavedSearch(['user_id' => $user->id, 'query' => $query, 'filters' => $filters]);
        $saved->fill([
            'name' => ($data['name'] ?? null) ?: ($existing?->name ?? Str::limit($query !== '' ? $query : 'All jobs', 100, '')),
            'notify' => $request->boolean('notify'),
        ]);
        // Alerts cover jobs added from now on.
        $saved->last_notified_at ??= now();
        $saved->save();

        return back()->with('success', $existing ? 'Saved search updated.' : 'Search saved.'.($saved->notify ? ' We\'ll email you when new jobs match.' : ''));
    }

    public function update(Request $request, SavedSearch $savedSearch): RedirectResponse
    {
        $this->authorize('update', $savedSearch);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'notify' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('notify', $data) && $data['notify'] && ! $savedSearch->notify) {
            // Turning alerts back on: don't email everything that arrived while they were off.
            $savedSearch->last_notified_at = now();
        }
        $savedSearch->update($data);

        return back()->with('success', 'Saved search updated.');
    }

    public function destroy(Request $request, SavedSearch $savedSearch): RedirectResponse
    {
        $this->authorize('delete', $savedSearch);
        $savedSearch->delete();

        return back()->with('success', 'Saved search deleted.');
    }

    /** Signed link from the alert email: works without logging in. */
    public function unsubscribe(SavedSearch $savedSearch): View
    {
        $savedSearch->update(['notify' => false]);

        return view('saved-searches.unsubscribed', compact('savedSearch'));
    }
}
