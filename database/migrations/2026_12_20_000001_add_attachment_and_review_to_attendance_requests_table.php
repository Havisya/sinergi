<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // reviewer_id dan reviewer_notes sudah ada di sebagian database.
        $hasReviewerId = Schema::hasColumn('attendance_requests', 'reviewer_id');
        $hasReviewerNotes = Schema::hasColumn('attendance_requests', 'reviewer_notes');

        Schema::table('attendance_requests', function (Blueprint $table) use ($hasReviewerId, $hasReviewerNotes) {
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            if (!$hasReviewerId) $table->unsignedBigInteger('reviewer_id')->nullable();
            if (!$hasReviewerNotes) $table->text('reviewer_notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_requests', function (Blueprint $table) {
            $table->dropColumn(['attachment_path', 'attachment_name', 'reviewed_at']);
        });
    }
};
