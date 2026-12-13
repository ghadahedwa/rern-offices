<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * أجهزة إشعارات الموبايل — صفٌّ لكل (متصفح · جهاز) فعّل الإشعارات. المستخدم قد يفعّلها على أكثر من جهاز،
 * والجهاز الواحد لمستخدمٍ واحد (`endpoint_hash` فريد): دخول آخر على الجهاز نفسه يأخذ الاشتراك.
 * جدولٌ معزول لا يمسّ جدولاً قائماً.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();   // sha256 — العنوان نفسه أطول من حدّ الفهرس
            $table->string('public_key');
            $table->string('auth_token');
            $table->string('content_encoding', 16)->default('aes128gcm');
            $table->string('user_agent')->nullable();
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
