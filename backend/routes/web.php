<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome');
Route::redirect('/login', env('ADMIN_APP_URL', 'http://127.0.0.1:5173/#login'));
Route::get('/reset-password', function (\Illuminate\Http\Request $request) {
    $target = rtrim((string) env('PUBLIC_WEB_URL', 'http://127.0.0.1:3000'), '/') . '/reset-password';
    return redirect()->away($target . '?' . http_build_query($request->query()));
})->name('password.reset');
