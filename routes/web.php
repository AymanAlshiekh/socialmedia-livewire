<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::livewire('posts', 'pages::posts.index')->name('posts.index');
    Route::livewire('posts/create', 'pages::posts.create')->name('posts.create');
    Route::livewire('posts/{post}/edit', 'pages::posts.edit')->name('posts.edit');
});

require __DIR__.'/settings.php';
