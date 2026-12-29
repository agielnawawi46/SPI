<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('status', 50)->default('draft')->change();
            $table->foreignId('department_id')->nullable()->after('auditee_id')->constrained('departments')->nullOnDelete();
            $table->text('signed_rejection_note')->nullable()->after('approved_at');
        });

        Schema::table('document_attachments', function (Blueprint $table) {
            $table->string('category', 30)->default('supporting')->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('document_attachments', function (Blueprint $table) {
            $table->dropColumn('category');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropColumn(['department_id', 'signed_rejection_note']);
        });
    }
};
