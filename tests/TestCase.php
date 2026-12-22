<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    /**
     * Folder cache render invoice khusus test ini.
     *
     * Cache render disimpan di disk, jadi tanpa isolasi file dari satu test
     * bisa terbaca test lain (dan menutupi render yang seharusnya terjadi).
     */
    protected string $invoiceCacheDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->invoiceCacheDir = storage_path('app/testing/invoice-cache-'.uniqid());
        config(['invoice.render_cache_path' => $this->invoiceCacheDir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->invoiceCacheDir);

        parent::tearDown();
    }
}
