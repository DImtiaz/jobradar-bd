<?php

use App\Jobs\CheckSavedSearches;
use App\Mail\NewMatchingJobs;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\SavedSearch;
use App\Models\Skill;
use App\Models\User;
use App\Services\SearchService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->user = User::factory()->create();
});

function savedSearch(User $user, array $attrs = []): SavedSearch
{
    return SavedSearch::create(array_merge([
        'user_id' => $user->id, 'name' => 'Remote Laravel', 'query' => 'laravel',
        'filters' => ['work_mode' => 'remote'], 'notify' => true, 'last_notified_at' => now()->subHour(),
    ], $attrs));
}

/** A job created at a given time (minutes ago), indexed in the test index. */
function newJob(string $title, string $mode, int $minutesAgo, array $skills = ['Laravel']): JobPost
{
    $job = JobPost::factory()->for(Company::factory())->create([
        'title' => $title, 'description' => "{$title}. Laravel and PHP work.", 'work_mode' => $mode,
    ]);
    $job->forceFill(['created_at' => now()->subMinutes($minutesAgo)])->saveQuietly();
    $job->skills()->attach(collect($skills)->map(fn ($n) => Skill::firstOrCreate(['name' => $n], ['category' => 'backend'])->id));

    return $job;
}

function runAlerts(): void
{
    (new CheckSavedSearches)->handle(app(SearchService::class));
}

// ---------------------------------------------------------------- saving

test('logged-in users can save the current search with alerts', function () {
    $this->actingAs($this->user)
        ->post('/saved-searches', ['q' => ' laravel ', 'filters' => ['work_mode' => 'remote', 'skills' => ['PHP'], 'sort' => 'salary', 'bogus' => 'x'], 'name' => 'My search', 'notify' => '1'])
        ->assertRedirect()->assertSessionHas('success');

    $saved = SavedSearch::sole();
    expect($saved->only(['user_id', 'name', 'query', 'notify']))->toBe(['user_id' => $this->user->id, 'name' => 'My search', 'query' => 'laravel', 'notify' => true])
        ->and($saved->filters)->toBe(['skills' => ['PHP'], 'work_mode' => 'remote'])  // sort and junk dropped
        ->and($saved->last_notified_at)->not->toBeNull();
});

test('saving the same search twice updates it instead of duplicating', function () {
    $payload = ['q' => 'laravel', 'filters' => ['work_mode' => 'remote'], 'notify' => '1'];
    $this->actingAs($this->user)->post('/saved-searches', $payload);
    $this->actingAs($this->user)->post('/saved-searches', $payload + ['name' => 'Renamed'])->assertSessionHas('success', 'Saved search updated.');

    expect(SavedSearch::count())->toBe(1)->and(SavedSearch::sole()->name)->toBe('Renamed');
});

test('there is a per-user limit', function () {
    foreach (range(1, SavedSearch::MAX_PER_USER) as $i) {
        savedSearch($this->user, ['query' => "q{$i}"]);
    }

    $this->actingAs($this->user)->post('/saved-searches', ['q' => 'one more'])->assertSessionHasErrors('name');
});

test('guests cannot save searches', function () {
    $this->post('/saved-searches', ['q' => 'laravel'])->assertRedirect('/login');
});

test('users manage only their own saved searches', function () {
    $mine = savedSearch($this->user);
    $theirs = savedSearch(User::factory()->create(), ['name' => 'Not yours']);

    $this->actingAs($this->user)->get('/saved-searches')->assertOk()->assertSee('Remote Laravel')->assertDontSee('Not yours');

    $this->actingAs($this->user)->patch("/saved-searches/{$mine->id}", ['notify' => '0'])->assertRedirect();
    expect($mine->fresh()->notify)->toBeFalse();

    $this->actingAs($this->user)->patch("/saved-searches/{$theirs->id}", ['notify' => '0'])->assertForbidden();
    $this->actingAs($this->user)->delete("/saved-searches/{$theirs->id}")->assertForbidden();

    $this->actingAs($this->user)->delete("/saved-searches/{$mine->id}")->assertRedirect();
    expect(SavedSearch::pluck('id')->all())->toBe([$theirs->id]);
});

test('turning alerts back on starts from now', function () {
    $saved = savedSearch($this->user, ['notify' => false, 'last_notified_at' => now()->subWeek()]);

    $this->actingAs($this->user)->patch("/saved-searches/{$saved->id}", ['notify' => '1']);

    expect($saved->fresh()->last_notified_at->diffInSeconds(now()))->toBeLessThan(5);
});

test('signed unsubscribe link turns alerts off without logging in; unsigned is rejected', function () {
    $saved = savedSearch($this->user);

    $this->get(route('saved-searches.unsubscribe', $saved))->assertForbidden();
    $this->get($saved->unsubscribeUrl())->assertOk()->assertSee('Alerts turned off');
    expect($saved->fresh()->notify)->toBeFalse();

    // RFC 8058 one-click: mail clients POST to the same signed URL, without a CSRF token.
    $saved->update(['notify' => true]);
    $this->post($saved->unsubscribeUrl())->assertOk();
    expect($saved->fresh()->notify)->toBeFalse();
});

test('search page offers saving to logged-in users only', function () {
    freshSearchIndex(collect());

    $this->get('/search?q=laravel')->assertSee('to save this search')->assertDontSee('save-search-form');
    $this->actingAs($this->user)->get('/search?q=laravel&work_mode=remote&skills[]=PHP')
        ->assertSee('Save this search')
        ->assertSee('name="filters[work_mode]" value="remote"', false)
        ->assertSee('name="filters[skills][]" value="PHP"', false);
});

// ---------------------------------------------------------------- alerts

test('adding a matching job sends one email listing only matching new jobs', function () {
    Mail::fake();
    $saved = savedSearch($this->user, ['last_notified_at' => now()->subMinutes(30)]);

    $match = newJob('Remote Laravel Engineer', 'remote', 10);
    newJob('Onsite Laravel Engineer', 'onsite', 10);                 // wrong work mode
    newJob('Remote React Engineer', 'remote', 10, ['React']);       // no "laravel" match... description still says Laravel
    newJob('Old Remote Laravel Role', 'remote', 90);                 // before last check
    newJob('Too Fresh Remote Laravel Role', 'remote', 0);            // inside the indexing grace window
    freshSearchIndex();

    runAlerts();

    Mail::assertSent(NewMatchingJobs::class, 1);
    Mail::assertSent(NewMatchingJobs::class, function (NewMatchingJobs $mail) use ($match) {
        $titles = $mail->jobs->pluck('title')->all();

        return $mail->hasTo($this->user->email)
            && in_array($match->title, $titles, true)
            && ! array_intersect($titles, ['Onsite Laravel Engineer', 'Old Remote Laravel Role', 'Too Fresh Remote Laravel Role']);
    });

    // Window advanced to just before the grace period; the "too fresh" job is caught next run.
    expect($saved->fresh()->last_notified_at->diffInSeconds(now()->subSeconds(CheckSavedSearches::INDEX_GRACE_SECONDS)))->toBeLessThan(5);
});

test('no email when nothing new matches, and the window still advances', function () {
    Mail::fake();
    $saved = savedSearch($this->user, ['last_notified_at' => now()->subMinutes(30)]);
    newJob('Onsite Laravel Engineer', 'onsite', 10);
    freshSearchIndex();

    runAlerts();

    Mail::assertNothingSent();
    expect($saved->fresh()->last_notified_at->gt(now()->subMinutes(5)))->toBeTrue();
});

test('the same job is never emailed twice', function () {
    Mail::fake();
    savedSearch($this->user, ['last_notified_at' => now()->subMinutes(30)]);
    newJob('Remote Laravel Engineer', 'remote', 10);
    freshSearchIndex();

    runAlerts();
    runAlerts();

    Mail::assertSent(NewMatchingJobs::class, 1);
});

test('searches with alerts off are skipped', function () {
    Mail::fake();
    savedSearch($this->user, ['notify' => false, 'last_notified_at' => now()->subMinutes(30)]);
    newJob('Remote Laravel Engineer', 'remote', 10);
    freshSearchIndex();

    runAlerts();

    Mail::assertNothingSent();
});

test('the alert email renders jobs, the search link and the unsubscribe link', function () {
    $saved = savedSearch($this->user);
    $job = JobPost::factory()->create(['title' => 'Remote Laravel Engineer', 'salary_min' => 100000, 'salary_max' => 150000]);
    $mail = new NewMatchingJobs($saved, JobPost::with('company')->whereKey($job->id)->get());

    $mail->assertHasSubject('1 new job for “Remote Laravel”');
    $mail->assertSeeInHtml('Remote Laravel Engineer');
    $mail->assertSeeInHtml(route('jobs.show', $job), false);
    $mail->assertSeeInHtml('BDT 100,000 – 150,000 / month');
    $mail->assertSeeInHtml('Turn off alerts for this search');
    expect($mail->headers()->text['List-Unsubscribe'])->toContain('signature=');
});

test('the alert check is scheduled hourly', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'check-saved-searches');

    expect($event)->not->toBeNull()->and($event->expression)->toBe('0 * * * *');
});
