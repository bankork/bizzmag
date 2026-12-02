<?php

namespace Tests\Feature\Http;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * /up is what the uptime monitor watches (docs/runbooks/monitoring.md): it
 * must report a lost database, without showing the error to the visitor.
 */
class HealthCheckTest extends TestCase
{
    public function test_up_answers_200_when_the_database_answers(): void
    {
        $this->getJson('/up')->assertOk()->assertExactJson(['status' => 'up']);
    }

    public function test_up_answers_500_without_details_when_the_database_is_unreachable(): void
    {
        config(['app.debug' => false, 'database.connections.mysql.host' => '127.0.0.1', 'database.connections.mysql.port' => 1]);
        DB::purge('mysql');

        $this->getJson('/up')->assertStatus(500)->assertExactJson(['status' => 'down']);
        $this->get('/up')->assertStatus(500)->assertSee('experiencing problems')->assertDontSee('SQLSTATE');
    }
}
