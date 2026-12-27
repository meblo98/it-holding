<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->string('visitor_id', 40)->index();   // cookie anonyme (aucune adresse IP n'est conservée)
            $table->string('session_id', 40)->index();
            $table->string('type', 30);                  // page_view, product_view, add_to_cart, begin_checkout, order_placed, whatsapp_click, chatbot_message…
            $table->string('path', 255)->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('source', 30)->default('direct'); // direct, google, facebook, instagram, whatsapp, tiktok, partenaire…
            $table->string('referrer_host', 120)->nullable();
            $table->string('campaign', 80)->nullable();
            $table->string('device', 10)->default('desktop'); // mobile | tablet | desktop
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['type', 'created_at']);
            $table->index('created_at');
            $table->index(['product_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
    }
};
