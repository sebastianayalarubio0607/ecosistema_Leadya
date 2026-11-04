<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Crea relaciones compartidas de páginas y un cliente opcional para cada formulario. */
    public function up(): void
    {
        Schema::create('customer_meta_page', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('meta_page_id')->constrained('meta_pages')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['customer_id', 'meta_page_id'], 'cmp_customer_page_unique');
        });

        Schema::table('meta_forms', function (Blueprint $table): void {
            $table->foreignId('customer_id')
                ->nullable()
                ->after('meta_page_id')
                ->constrained('customers')
                ->nullOnDelete();
        });

        // Copia la asignación actual de cada página para conservarla como vínculo y dueño inicial del formulario.
        DB::table('meta_pages')
            ->whereNotNull('customer_id')
            ->orderBy('id')
            ->chunkById(500, function ($pages): void {
                $now = now();
                $pivotRows = $pages->map(fn ($page): array => [
                    'customer_id' => $page->customer_id,
                    'meta_page_id' => $page->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                DB::table('customer_meta_page')->insertOrIgnore($pivotRows);

                foreach ($pages as $page) {
                    DB::table('meta_forms')
                        ->where('meta_page_id', $page->id)
                        ->whereNull('customer_id')
                        ->update(['customer_id' => $page->customer_id]);
                }
            });
    }

    /** Revierte solo el esquema agregado; conserva la asignación singular histórica de las páginas. */
    public function down(): void
    {
        Schema::table('meta_forms', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('customer_id');
        });

        Schema::dropIfExists('customer_meta_page');
    }
};
