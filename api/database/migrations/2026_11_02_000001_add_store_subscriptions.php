<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pro bought through the App Store or Google Play (confirmed with RevenueCat). Kept apart from `plan`, which is what an admin
        // grants, so a store renewal or expiry can never undo a gift and a gift can never hide a store purchase.
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('store_pro_until')->nullable();
            $table->string('store_product', 120)->nullable();
            $table->timestamp('store_synced_at')->nullable();
        });
        // Every notification RevenueCat sent us: what happened, to whom, when. Used to ignore repeats and to look into support questions.
        Schema::create('billing_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('event_id', 120);
            $table->string('type', 40);
            $table->string('app_user_id', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product', 120)->nullable();
            $table->string('outcome', 40)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['provider', 'event_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_events');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['store_pro_until', 'store_product', 'store_synced_at']));
    }
};
