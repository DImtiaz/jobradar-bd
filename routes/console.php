<?php

use App\Jobs\CheckSavedSearches;
use Illuminate\Support\Facades\Schedule;

// Email users about new jobs that match their saved searches (runs on the queue).
Schedule::job(new CheckSavedSearches)->hourly()->name('check-saved-searches')->withoutOverlapping();
