<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('educore:status', function (): void {
    $this->info('EDUCORE Laravel application bootstrap is loaded.');
})->purpose('Report EDUCORE backend bootstrap status');
