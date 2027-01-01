<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The current login is looked up by session ID on requests authenticated by a session.
     */
    public function up(): void
    {
        if (! Schema::hasTable('logins') || $this->hasIndex()) {
            return;
        }

        Schema::table('logins', function (Blueprint $table) {
            $table->index('session_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('logins') || ! $this->hasIndex('logins_session_id_index')) {
            return;
        }

        Schema::table('logins', function (Blueprint $table) {
            $table->dropIndex(['session_id']);
        });
    }

    /**
     * Determine if an index starts with the column (the application may have added one, under any name).
     */
    protected function hasIndex(?string $name = null): bool
    {
        return collect(Schema::getIndexes('logins'))->contains(
            fn (array $index): bool => $name !== null
                ? $index['name'] === $name
                : ($index['columns'][0] ?? null) === 'session_id'
        );
    }
};
