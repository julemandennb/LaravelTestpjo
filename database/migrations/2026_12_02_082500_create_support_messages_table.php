<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('conversation_uuid');
            $table->foreignId('sender_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('sender_type');
            $table->text('text');
            $table->boolean('seen')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['conversation_uuid', 'created_at']);
            $table->index(['conversation_uuid', 'sender_type', 'seen']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
    }
};
