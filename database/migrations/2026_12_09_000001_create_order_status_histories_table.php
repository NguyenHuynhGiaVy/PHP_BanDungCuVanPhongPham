<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('previous_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('changed_at');
            $table->index(['order_id', 'changed_at']);
        });

        $initializedAt = now();

        DB::table('orders')
            ->select(['id', 'order_status'])
            ->orderBy('id')
            ->chunkById(500, function (Collection $orders) use ($initializedAt): void {
                foreach ($orders as $order) {
                    DB::table('order_status_histories')->insert([
                        'order_id' => $order->id,
                        'previous_status' => null,
                        'new_status' => $order->order_status,
                        'changed_by_user_id' => null,
                        'note' => 'Trạng thái hiện tại khi bắt đầu ghi lịch sử.',
                        'changed_at' => $initializedAt,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
    }
};
