<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Images live in the database because the host's disk is wiped on every deploy.
        Schema::create('images', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('mime', 50);
            $table->longText('data'); // base64, which every database driver handles the same way
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('images');
    }
};
