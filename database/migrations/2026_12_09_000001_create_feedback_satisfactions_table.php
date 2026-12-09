<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «رضاك عن الخدمة» — كارت النجوم العشر بلا هوية ولا مقر ولا IP.
 * جدولٌ مستقل: لا يمسّ جدولاً قائماً، والتراجع `migrate:rollback --step=1`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_satisfactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('score');                 // 1–10
            $table->string('device_token', 32)->nullable();       // مفتاح منع التكرار الوحيد
            $table->timestamps();

            $table->index(['device_token', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_satisfactions');
    }
};
