<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('translation-manager.db_connection'));

        // Installations of the earlier fork may have added the column by hand.
        if ($schema->hasColumn('ltm_translations', 'site_id')) {
            return;
        }

        $schema->table('ltm_translations', function (Blueprint $table) {
            $table->string('site_id')->nullable()->after('id')->index();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection(config('translation-manager.db_connection'));

        if (! $schema->hasColumn('ltm_translations', 'site_id')) {
            return;
        }

        if ($schema->hasIndex('ltm_translations', 'ltm_translations_site_id_index')) {
            $schema->table('ltm_translations', function (Blueprint $table) {
                $table->dropIndex('ltm_translations_site_id_index');
            });
        }

        $schema->table('ltm_translations', function (Blueprint $table) {
            $table->dropColumn('site_id');
        });
    }
};
