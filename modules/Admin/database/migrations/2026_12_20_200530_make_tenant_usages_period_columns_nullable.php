<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tenant_usages', function (Blueprint $table) {
            $table->timestamp('period_start')->nullable()->change();
            $table->timestamp('period_end')->nullable()->change();
        });

        if ($this->hasIndex('tenant_usages_tenant_id_feature_period_start_unique')) {
            Schema::table('tenant_usages', function (Blueprint $table) {
                $table->dropUnique('tenant_usages_tenant_id_feature_period_start_unique');
            });
        }

        if (! $this->hasUniqueOn(['tenant_id', 'feature'])) {
            Schema::table('tenant_usages', function (Blueprint $table) {
                $table->unique(['tenant_id', 'feature']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if ($this->hasUniqueOn(['tenant_id', 'feature'])) {
            Schema::table('tenant_usages', function (Blueprint $table) {
                $table->dropUnique(['tenant_id', 'feature']);
            });
        }

        Schema::table('tenant_usages', function (Blueprint $table) {
            $table->timestamp('period_start')->nullable(false)->change();
            $table->timestamp('period_end')->nullable(false)->change();
            $table->unique(['tenant_id', 'feature', 'period_start']);
        });
    }

    private function hasIndex(string $name): bool
    {
        foreach (Schema::getIndexes('tenant_usages') as $index) {
            if (($index['name'] ?? null) === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasUniqueOn(array $columns): bool
    {
        foreach (Schema::getIndexes('tenant_usages') as $index) {
            if (($index['unique'] ?? false) && ($index['columns'] ?? []) === $columns) {
                return true;
            }
        }

        return false;
    }
};
