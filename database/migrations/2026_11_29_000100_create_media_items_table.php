<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ortam kütüphanesi: public/medya altındaki her dosyanın bir kaydı (WordPress "Ortam" gibi). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_items', function (Blueprint $table) {
            $table->id();
            $table->string('path', 191)->unique(); // medya diskine göre yol, ör. urunler/vazo.jpg
            $table->string('name')->nullable();    // görünen ad (yüklenen dosyanın özgün adı)
            $table->string('alt')->nullable();
            $table->string('folder', 50)->nullable()->index();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_items');
    }
};
