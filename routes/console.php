<?php

use Illuminate\Support\Facades\Schedule;

// Remove API tokens that expired more than a day ago.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
