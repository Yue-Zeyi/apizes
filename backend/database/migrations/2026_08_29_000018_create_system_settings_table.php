<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('system_settings')) {
            return;
        }

        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id()->comment('系统配置主键 ID');
            $table->string('key', 128)->unique('uk_system_settings_key')->comment('配置唯一键，例如 site.name');
            $table->string('group', 64)->index('idx_system_settings_group')->comment('配置分组编码');
            $table->string('label', 128)->comment('配置项中文名称');
            $table->string('type', 20)->default('string')->comment('配置值类型：string/int/decimal/bool/json/password/url/enum');
            $table->longText('value')->nullable()->comment('配置值，敏感配置保存为 Laravel 加密密文');
            $table->json('options')->nullable()->comment('枚举配置可选值 JSON 数组');
            $table->text('description')->nullable()->comment('配置项使用说明');
            $table->boolean('is_sensitive')->default(false)->comment('是否敏感配置，敏感值不回显且加密保存');
            $table->boolean('is_public')->default(false)->comment('是否允许通过公开站点配置接口读取');
            $table->boolean('is_system')->default(true)->comment('是否系统内置配置，系统配置不可删除');
            $table->boolean('editable')->default(true)->comment('是否允许在后台修改，部署安全配置可设为 false');
            $table->string('status', 20)->default('active')->comment('配置状态：active/inactive');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete()->comment('最后修改配置的用户 ID');
            $table->timestamps();
            $table->index(['status', 'group', 'id'], 'idx_system_settings_status_group');
            $table->comment('系统运行配置表，数据库配置优先于环境变量和代码默认值');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
