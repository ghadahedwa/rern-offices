<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * حذف المقر صار ناعماً: يبقى الصف ويحمل تقييماته وزياراته وتسكينه،
 * والقرار النهائي (حذف نهائي) للسوبر أدمن وحده.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offices', function (Blueprint $table) {
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->after('deleted_at')->constrained('users')->nullOnDelete();
            $table->string('delete_reason', 500)->nullable()->after('deleted_by');
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('offices', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropColumn(['delete_reason', 'deleted_at']);
        });
    }
};
