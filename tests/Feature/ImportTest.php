<?php

use App\Jobs\ProcessImport;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\Mongo\RawImport;
use App\Models\Skill;
use App\Models\User;
use App\Services\JobImporter;
use App\Services\JobParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    freshMongo();
    $this->admin = User::factory()->admin()->create();
});

function runImports(): void
{
    foreach (RawImport::where('status', 'pending')->get() as $raw) {
        (new ProcessImport((string) $raw->id))->handle(app(JobParser::class), app(JobImporter::class));
    }
}

const PASTED_POST = "Laravel Backend Engineer at Brahmaputra Systems\nLocation: Banani, Dhaka\n\nBuild APIs in Laravel. Hybrid role with two office days.";

test('pasting a job creates a pending raw_import, then a real job', function () {
    $this->actingAs($this->admin)
        ->post('/admin/imports', ['raw_text' => PASTED_POST, 'source' => 'linkedin'])
        ->assertRedirect('/admin/imports');

    $raw = RawImport::sole();
    expect($raw->status)->toBe('pending')->and($raw->format)->toBe('text')->and($raw->source)->toBe('linkedin')
        ->and($raw->raw_text)->toBe(PASTED_POST);
    Queue::assertPushed(ProcessImport::class, fn ($job) => $job->rawImportId === (string) $raw->id);

    runImports();

    $raw->refresh();
    $job = JobPost::sole();
    expect($raw->status)->toBe('parsed')
        ->and($raw->job_post_id)->toBe($job->id)
        ->and($raw->parsed['title'])->toBe('Laravel Backend Engineer')
        ->and($job->company->name)->toBe('Brahmaputra Systems')
        ->and($job->work_mode)->toBe('hybrid')
        ->and($job->source)->toBe('linkedin');
});

test('several pasted posts separated by --- become separate items', function () {
    $this->actingAs($this->admin)->post('/admin/imports', ['raw_text' => PASTED_POST."\n---\nSecond Role at Other Co\nSomething long enough to be a description."]);

    expect(RawImport::count())->toBe(2);
    Queue::assertPushed(ProcessImport::class, 2);
});

test('a failed item stores the error and can be retried with a default company', function () {
    $company = Company::factory()->create();
    $this->actingAs($this->admin)->post('/admin/imports', ['raw_text' => "Senior React Developer\n\nBuild dashboards in React for our product."]);
    runImports();

    $raw = RawImport::sole();
    expect($raw->status)->toBe('failed')->and($raw->error)->toContain('No company found')->and(JobPost::count())->toBe(0);

    $this->actingAs($this->admin)
        ->post("/admin/imports/{$raw->id}/retry", ['default_company_id' => $company->id])
        ->assertRedirect();
    expect($raw->fresh()->status)->toBe('pending');

    runImports();

    expect($raw->fresh()->status)->toBe('parsed')->and(JobPost::sole()->company_id)->toBe($company->id);
});

test('only failed imports can be retried', function () {
    $this->actingAs($this->admin)->post('/admin/imports', ['raw_text' => PASTED_POST]);

    $this->actingAs($this->admin)->post('/admin/imports/'.RawImport::sole()->id.'/retry')->assertStatus(422);
});

test('JSON upload imports each object, attaching only known skills', function () {
    Skill::factory()->create(['name' => 'Go']);
    $json = json_encode([
        ['title' => 'Go Platform Engineer', 'company' => 'Padma Softworks', 'skills' => ['go', 'Rust'], 'description' => 'Run our Go services on Kubernetes.'],
        ['title' => 'x', 'company' => 'Bad', 'description' => 'short'],
    ]);

    $this->actingAs($this->admin)->post('/admin/imports', ['file' => UploadedFile::fake()->createWithContent('jobs.json', $json)]);
    runImports();

    $ok = RawImport::where('status', 'parsed')->sole();
    $bad = RawImport::where('status', 'failed')->sole();
    expect($ok->format)->toBe('json')
        ->and($ok->unknown_skills)->toBe(['Rust'])
        ->and(JobPost::sole()->skills->pluck('name')->all())->toBe(['Go'])
        ->and($bad->error)->toContain('title field must be at least 3');
});

test('CSV upload imports rows using the header', function () {
    $csv = "Job Title,Company,Type,Skills,Description\n\"Flutter Developer\",\"Surma Apps\",contract,\"Flutter; Dart\",\"Ship our Flutter app, with Firebase for auth.\"\n";

    $this->actingAs($this->admin)->post('/admin/imports', ['file' => UploadedFile::fake()->createWithContent('jobs.csv', $csv)]);
    runImports();

    $job = JobPost::sole();
    expect(RawImport::sole()->format)->toBe('csv')
        ->and($job->title)->toBe('Flutter Developer')
        ->and($job->job_type)->toBe('contract')
        ->and($job->description)->toBe('Ship our Flutter app, with Firebase for auth.');
});

test('bad files are rejected with a message', function () {
    $this->actingAs($this->admin)->post('/admin/imports', ['file' => UploadedFile::fake()->createWithContent('jobs.json', '{nope')])
        ->assertSessionHasErrors('file');
    $this->actingAs($this->admin)->post('/admin/imports', ['file' => UploadedFile::fake()->createWithContent('jobs.csv', "title,company\n")])
        ->assertSessionHasErrors('file');

    expect(RawImport::count())->toBe(0);
});

test('the same post is not imported twice', function () {
    $this->actingAs($this->admin)->post('/admin/imports', ['raw_text' => PASTED_POST]);
    $this->actingAs($this->admin)->post('/admin/imports', ['raw_text' => '  '.PASTED_POST.'  '])
        ->assertSessionHas('success', '0 item(s) queued for import. 1 duplicate(s) skipped.');

    expect(RawImport::count())->toBe(1);
});

test('import pages list items and filter by status', function () {
    $this->actingAs($this->admin)->post('/admin/imports', ['raw_text' => PASTED_POST."\n---\nNo Company Role\n\nA description that is long enough."]);
    runImports();
    $failed = RawImport::where('status', 'failed')->sole();

    $this->actingAs($this->admin)->get('/admin/imports')->assertOk()->assertSee('Laravel Backend Engineer')->assertSee('No Company Role');
    $this->actingAs($this->admin)->get('/admin/imports?status=failed')->assertOk()->assertSee('No Company Role')->assertDontSee('Laravel Backend Engineer');
    $this->actingAs($this->admin)->get("/admin/imports/{$failed->id}")->assertOk()->assertSee('No company found')->assertSee('Retry');
    $this->actingAs($this->admin)->get('/admin/imports/create')->assertOk();
});

test('non-admins cannot import', function () {
    $this->actingAs(User::factory()->create())->post('/admin/imports', ['raw_text' => PASTED_POST])->assertForbidden();
    $this->actingAs(User::factory()->create())->get('/admin/insights')->assertForbidden();
});
