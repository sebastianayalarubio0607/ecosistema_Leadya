<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('advertising_operations', function (Blueprint $table): void {
            $table->uuid('log_id')->nullable()->index();
        });

        DB::table('advertising_operations')->where('platform', 'meta')->whereIn('action', ['compose', 'duplicate'])
            ->whereNotNull('before')->orderBy('created_at')->orderBy('id')->chunk(200, function ($attempts): void {
                foreach ($attempts as $attempt) {
                    $parent = $this->parentOf($attempt);
                    $visited = [$attempt->id => true];
                    while ($parent !== null && ! isset($visited[$parent])) {
                        $row = DB::table('advertising_operations')->where('platform', $attempt->platform)
                            ->where('customer_id', $attempt->customer_id)->where('account', $attempt->account)->where('page_id', $attempt->page_id)
                            ->whereIn('action', ['compose', 'duplicate'])->where('id', $parent)->first(['id', 'before', 'log_id']);
                        if (! $row) {
                            break;
                        }
                        $visited[$row->id] = true;
                        $parent = $this->parentOf($row);
                        if ($row->log_id || $parent === null) {
                            DB::table('advertising_operations')->where('id', $attempt->id)->update(['log_id' => $row->log_id ?? $row->id]);
                            break;
                        }
                    }
                }
            });
    }

    private function parentOf(object $row): ?string
    {
        try {
            $summary = $row->before ? json_decode(Crypt::decryptString($row->before), true) : [];
        } catch (DecryptException) {
            return null;
        }
        $parent = $summary['reintento_de'] ?? null;

        return is_string($parent) && Str::isUuid($parent) ? $parent : null;
    }

    public function down(): void
    {
        Schema::table('advertising_operations', function (Blueprint $table): void {
            $table->dropIndex(['log_id']);
            $table->dropColumn('log_id');
        });
    }
};
