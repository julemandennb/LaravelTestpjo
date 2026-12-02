<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_conversations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('open');
            $table->timestamps();

            $table->index(['status', 'updated_at']);
        });

        Schema::table('support_messages', function (Blueprint $table) {
            $table->foreign('conversation_uuid')
                ->references('uuid')
                ->on('support_conversations')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('support_messages', function (Blueprint $table) {
            $table->dropForeign(['conversation_uuid']);
        });

        Schema::dropIfExists('support_conversations');
    }
};
