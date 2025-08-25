<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Order;
use Carbon\Carbon;

class ExpireOfflineOrders extends Command
{
    protected $signature = 'orders:expire-offline';
    protected $description = 'Hủy các đơn hàng offline chưa thanh toán sau 3 ngày';

    public function handle()
    {
        $expiredOrders = Order::where('payment_type', 'offline')
            ->where('status', 'pending')
            ->where('created_at', '<', Carbon::now()->subDays(3))
            ->get();

        foreach ($expiredOrders as $order) {
            $order->status = 'failed';
            $order->save();

            $this->info("Đã hủy đơn hàng ID: {$order->id} vì quá hạn.");
        }

        $this->info('✅ Kiểm tra đơn hàng offline hoàn tất.');
    }
}
