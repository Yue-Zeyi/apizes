<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NativePaymentSchemaTest extends PlatformTestCase
{
    public function test_native_payment_tables_indexes_and_comments_are_present(): void
    {
        $this->assertTrue(Schema::hasTable('payment_attempts'));
        $this->assertTrue(Schema::hasTable('payment_refunds'));
        $this->assertTrue(Schema::hasColumn('payment_attempts', 'product_code'));
        $this->assertTrue(Schema::hasColumn('recharge_orders', 'refunded_at'));

        $indexes = collect(DB::select("SELECT TABLE_NAME, INDEX_NAME FROM information_schema.statistics WHERE table_schema = DATABASE() AND TABLE_NAME IN ('payment_attempts', 'payment_refunds')"))
            ->map(fn (object $row): string => $row->TABLE_NAME.'.'.$row->INDEX_NAME);

        foreach ([
            'payment_attempts.uk_payment_attempts_no',
            'payment_attempts.uk_payment_attempts_business_order',
            'payment_attempts.uk_payment_attempts_provider_trade',
            'payment_attempts.idx_payment_attempts_reconcile',
            'payment_attempts.idx_payment_attempts_product_status',
            'payment_refunds.uk_payment_refunds_no',
            'payment_refunds.uk_payment_refunds_attempt',
            'payment_refunds.uk_payment_refunds_provider_refund',
            'payment_refunds.idx_payment_refunds_reconcile',
        ] as $index) {
            $this->assertTrue($indexes->contains($index), "缺少索引 {$index}");
        }

        $uncommentedColumns = DB::table('information_schema.columns')
            ->whereRaw('table_schema = DATABASE()')
            ->whereIn('table_name', ['payment_attempts', 'payment_refunds'])
            ->where('column_comment', '')
            ->count();
        $this->assertSame(0, $uncommentedColumns);

        $tableComments = DB::table('information_schema.tables')
            ->selectRaw('TABLE_NAME AS table_name, TABLE_COMMENT AS table_comment')
            ->whereRaw('table_schema = DATABASE()')
            ->whereIn('table_name', ['payment_attempts', 'payment_refunds'])
            ->pluck('table_comment', 'table_name');
        $this->assertSame('第三方支付尝试表', $tableComments['payment_attempts'] ?? null);
        $this->assertSame('第三方原路退款记录表', $tableComments['payment_refunds'] ?? null);

        $refundedAtComment = DB::table('information_schema.columns')
            ->whereRaw('table_schema = DATABASE()')
            ->where('table_name', 'recharge_orders')
            ->where('column_name', 'refunded_at')
            ->value('column_comment');
        $this->assertSame('充值原路退款完成时间', $refundedAtComment);

        $productCodeComment = DB::table('information_schema.columns')
            ->whereRaw('table_schema = DATABASE()')
            ->where('table_name', 'payment_attempts')
            ->where('column_name', 'product_code')
            ->value('column_comment');
        $this->assertSame('支付产品编码：alipay.native/alipay.page/alipay.wap/wechat.native/wechat.h5/wechat.jsapi/wechat.app', $productCodeComment);
    }
}
