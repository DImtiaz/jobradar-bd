<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessImport;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\Mongo\RawImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ImportController extends Controller
{
    private const MAX_ITEMS = 500;

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), RawImport::STATUSES, true) ? $request->query('status') : null;

        $imports = RawImport::query()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        $counts = collect(RawImport::raw(fn ($c) => $c->aggregate([
            ['$group' => ['_id' => '$status', 'n' => ['$sum' => 1]]],
        ])))->mapWithKeys(fn ($row) => [$row->_id => $row->n]);

        $jobSlugs = JobPost::whereIn('id', $imports->pluck('job_post_id')->filter())->pluck('slug', 'id');

        return view('admin.imports.index', compact('imports', 'status', 'counts', 'jobSlugs'));
    }

    public function create(): View
    {
        return view('admin.imports.create', ['companies' => Company::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'raw_text' => ['nullable', 'string', 'max:200000', 'required_without:file'],
            'file' => ['nullable', 'file', 'max:5120', 'mimes:json,csv,txt', 'required_without:raw_text'],
            'source' => ['nullable', 'string', 'max:50', 'alpha_dash'],
            'default_company_id' => ['nullable', 'integer', 'exists:companies,id'],
        ]);

        $items = $request->hasFile('file')
            ? $this->itemsFromFile($request->file('file'))
            : $this->itemsFromText($request->string('raw_text'));

        if ($items === []) {
            throw ValidationException::withMessages(['raw_text' => 'Nothing to import.']);
        }
        if (count($items) > self::MAX_ITEMS) {
            throw ValidationException::withMessages(['file' => 'At most '.self::MAX_ITEMS.' items per import.']);
        }

        $queued = 0;
        $duplicates = 0;
        foreach ($items as $item) {
            $hash = RawImport::hashFor($item['raw_text']);
            // Anything already imported or still in the queue counts; failed items may be re-imported.
            if (RawImport::where('raw_hash', $hash)->whereIn('status', ['pending', 'processing', 'parsed'])->exists()) {
                $duplicates++;

                continue;
            }

            $raw = RawImport::create($item + [
                'raw_hash' => $hash,
                'source' => $request->input('source') ?: ($item['format'] === 'text' ? 'manual' : 'import'),
                'default_company_id' => $request->integer('default_company_id') ?: null,
                'status' => 'pending',
                'error' => null,
                'attempts' => 0,
                'imported_by' => $request->user()->id,
            ]);
            ProcessImport::dispatch((string) $raw->id);
            $queued++;
        }

        $message = "{$queued} item(s) queued for import.".($duplicates ? " {$duplicates} duplicate(s) skipped." : '');

        return redirect()->route('admin.imports.index')->with('success', $message);
    }

    public function show(string $import): View
    {
        $import = RawImport::findOrFail($import);
        $job = $import->job_post_id ? JobPost::find($import->job_post_id) : null;
        $companies = Company::orderBy('name')->get(['id', 'name']);

        return view('admin.imports.show', compact('import', 'job', 'companies'));
    }

    public function retry(Request $request, string $import): RedirectResponse
    {
        $import = RawImport::findOrFail($import);
        abort_unless($import->status === 'failed', 422, 'Only failed imports can be retried.');
        $request->validate(['default_company_id' => ['nullable', 'integer', 'exists:companies,id']]);

        $import->update(array_filter([
            'status' => 'pending',
            'default_company_id' => $request->integer('default_company_id') ?: null,
        ]) + ['error' => null]);
        ProcessImport::dispatch((string) $import->id);

        return back()->with('success', 'Import queued again.');
    }

    /** Pasted text: one post, or several separated by a line containing only "---". */
    private function itemsFromText(string $text): array
    {
        return collect(preg_split('/^\s*-{3,}\s*$/m', str_replace("\r\n", "\n", $text)))
            ->map(fn ($t) => trim($t))
            ->filter()
            ->map(fn ($t) => ['format' => 'text', 'raw_text' => $t, 'row' => null])
            ->values()->all();
    }

    private function itemsFromFile(UploadedFile $file): array
    {
        $content = (string) file_get_contents($file->getRealPath());
        $isJson = $file->getClientOriginalExtension() === 'json' || in_array(ltrim($content)[0] ?? '', ['[', '{'], true);

        $rows = $isJson ? $this->rowsFromJson($content) : $this->rowsFromCsv($content);

        return array_map(fn (array $row) => [
            'format' => $isJson ? 'json' : 'csv',
            'raw_text' => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            'row' => $row,
        ], $rows);
    }

    private function rowsFromJson(string $content): array
    {
        $data = json_decode($content, true);
        if (! is_array($data)) {
            throw ValidationException::withMessages(['file' => 'The file is not valid JSON: '.json_last_error_msg()]);
        }
        $data = $data['jobs'] ?? $data['data'] ?? $data;
        $rows = array_is_list($data) ? $data : [$data];

        return array_values(array_filter($rows, 'is_array'));
    }

    private function rowsFromCsv(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // strip UTF-8 BOM

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $header = fgetcsv($handle, escape: '\\');
        if (! $header || $header === [null]) {
            throw ValidationException::withMessages(['file' => 'The CSV needs a header row.']);
        }
        $header = array_map(fn ($h) => trim((string) $h), $header);

        $rows = [];
        while (($cells = fgetcsv($handle, escape: '\\')) !== false) {
            if ($cells === [null]) {
                continue;
            }
            $cells = array_pad(array_slice($cells, 0, count($header)), count($header), null);
            $rows[] = array_combine($header, $cells);
        }
        fclose($handle);

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'The CSV has no data rows.']);
        }

        return $rows;
    }
}
