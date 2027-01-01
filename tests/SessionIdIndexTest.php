<?php

namespace ALajusticia\Logins\Tests;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class SessionIdIndexTest extends TestCase
{
    public function test_the_session_id_is_indexed_by_the_migrations(): void
    {
        $this->assertSame(['logins_session_id_index'], $this->sessionIdIndexes());

        $this->migration()->down();
        $this->assertSame([], $this->sessionIdIndexes());

        $this->migration()->up();
        $this->migration()->up();
        $this->assertSame(['logins_session_id_index'], $this->sessionIdIndexes());
    }

    public function test_an_index_added_by_the_application_is_kept(): void
    {
        $this->migration()->down();
        Schema::table('logins', fn (Blueprint $table) => $table->index('session_id', 'custom_index'));

        $this->migration()->up();
        $this->assertSame(['custom_index'], $this->sessionIdIndexes());

        $this->migration()->down();
        $this->assertSame(['custom_index'], $this->sessionIdIndexes());
    }

    protected function migration(): Migration
    {
        return require __DIR__.'/../database/migrations/2027_01_01_000001_add_session_id_index_to_logins_table.php';
    }

    protected function sessionIdIndexes(): array
    {
        return collect(Schema::getIndexes('logins'))
            ->filter(fn (array $index): bool => $index['columns'] === ['session_id'])
            ->pluck('name')
            ->all();
    }
}
