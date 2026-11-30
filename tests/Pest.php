<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Test Feature dan test per modul (app/Modules/<Modul>/Tests) memakai TestCase
| Laravel dan database yang di-refresh. Unit murni tanpa boot aplikasi.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // Aset Vite tidak perlu dibangun untuk menjalankan test.
    ->beforeEach(fn () => $this->withoutVite())
    ->in('Feature', 'Guards', '../app/Modules');
