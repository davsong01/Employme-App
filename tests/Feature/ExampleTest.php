<?php

namespace Tests\Feature;

use App\Http\Middleware\WebAccessMiddleware;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_assessment_requires_participant_authentication(): void
    {
        // Site-wide settings are covered by the staging rehearsal; authentication
        // must reject this request before an attempt or participant is queried.
        $this->withoutMiddleware(WebAccessMiddleware::class);
        $this->get('/assessment-attempts/1')->assertRedirect(route('login'));
    }
}
