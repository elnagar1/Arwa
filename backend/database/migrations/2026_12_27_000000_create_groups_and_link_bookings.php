<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "groups" is a reserved word in MySQL 8.
        Schema::create('study_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->text('details')->nullable();
            $table->text('details_en')->nullable();
            $table->json('schedule'); // [{"day": 0-6 from Sunday, "start": "16:00", "end": "18:00"}]
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->unsignedSmallInteger('capacity');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Students book without an account, so the booking itself holds their details.
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreignId('study_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('student_name')->nullable();
            $table->string('student_phone', 20)->nullable();
            $table->string('parent_phone', 20)->nullable();
            $table->string('grade', 20)->nullable();
            $table->string('school')->nullable();
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        // user_id stays nullable: bookings made through groups have no user.
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('study_group_id');
            $table->dropColumn(['student_name', 'student_phone', 'parent_phone', 'grade', 'school', 'notes']);
        });
        Schema::dropIfExists('study_groups');
    }
};
