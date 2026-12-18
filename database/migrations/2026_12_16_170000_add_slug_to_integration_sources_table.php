<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('integration_sources', 'slug')) {
            Schema::table('integration_sources', function (Blueprint $table) {
                // Slug dipakai sebagai route key endpoint ingest: /api/ingest/{slug}
                $table->string('slug', 120)->nullable()->unique()->after('name');
            });
        }

        // Backfill slug untuk sumber integrasi yang sudah ada.
        $used = [];

        foreach (DB::table('integration_sources')->orderBy('id')->get() as $row) {
            $base = Str::slug((string) $row->name) ?: 'source-'.$row->id;
            $slug = $base;
            $suffix = 2;

            while (in_array($slug, $used, true)) {
                $slug = $base.'-'.$suffix++;
            }

            $used[] = $slug;

            DB::table('integration_sources')
                ->where('id', $row->id)
                ->update(['slug' => $slug]);
        }
    }

    public function down(): void
    {
        Schema::table('integration_sources', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
