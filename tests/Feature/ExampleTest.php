<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_root_page_redirects_to_the_website(): void
    {
        $this->get('/')->assertRedirect(env('FRONTEND_URL', 'https://sinergi.ftseisiak.com'));
    }
}
