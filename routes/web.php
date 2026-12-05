<?php

use App\Http\Controllers\Admin\CompanyAdminController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\JobAdminController;
use App\Http\Controllers\Admin\SearchInsightsController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SavedSearchController;
use App\Http\Controllers\SearchController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/jobs');

Route::get('/search', [SearchController::class, 'index'])->name('search');
Route::get('/jobs', [JobController::class, 'index'])->name('jobs.index');
Route::get('/jobs/{job}', [JobController::class, 'show'])->name('jobs.show');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/saved-searches', [SavedSearchController::class, 'index'])->name('saved-searches.index');
    Route::post('/saved-searches', [SavedSearchController::class, 'store'])->name('saved-searches.store');
    Route::patch('/saved-searches/{savedSearch}', [SavedSearchController::class, 'update'])->name('saved-searches.update');
    Route::delete('/saved-searches/{savedSearch}', [SavedSearchController::class, 'destroy'])->name('saved-searches.destroy');
});

// One-click "turn off alerts" from the email (signed link, no login needed; POST for RFC 8058 clients).
Route::match(['get', 'post'], '/saved-searches/{savedSearch}/unsubscribe', [SavedSearchController::class, 'unsubscribe'])
    ->middleware('signed')->name('saved-searches.unsubscribe')
    ->withoutMiddleware(ValidateCsrfToken::class);

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::redirect('/', '/admin/jobs')->name('home');
    Route::resource('jobs', JobAdminController::class)->except('show')
        ->scoped(['job' => 'id'])->parameters(['jobs' => 'job']);
    Route::resource('companies', CompanyAdminController::class)->except('show');
    Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
    Route::get('imports/create', [ImportController::class, 'create'])->name('imports.create');
    Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
    Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
    Route::post('imports/{import}/retry', [ImportController::class, 'retry'])->name('imports.retry');
    Route::get('insights', SearchInsightsController::class)->name('insights');
});

require __DIR__.'/auth.php';
