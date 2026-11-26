<?php

use Illuminate\Foundation\Inspiration;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiration::quote());
})->purpose('Display an inspiring quote');
