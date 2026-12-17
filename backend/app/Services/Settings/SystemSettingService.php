<?php

namespace App\Services\Settings;

use App\Models\SystemSetting;
use App\Support\StoragePrefix;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SystemSettingService
{
    private const CACHE_KEY = 'apizes:system-settings:active';

    /**
     * These are the safe runtime settings exposed to operators. Deployment
     * credentials (APP_KEY, DB_*, Redis passwords and filesystem roots) stay
     * in the environment and cannot be changed from the console.
     */
    public function definitions(): array
    {
        return [
            ['key' => 'site.name', 'group' => '基础设置', 'label' => '系统名称', 'type' => 'string', 'default' => env('APP_NAME', 'Apizes'), 'description' => '显示在浏览器标题、登录页和控制台顶部的系统名称。', 'is_public' => true, 'config_path' => 'app.name'],
            ['key' => 'site.icp_number', 'group' => '基础设置', 'label' => 'ICP备案号', 'type' => 'string', 'default' => '', 'description' => '网站页脚展示的 ICP 备案号，可留空。', 'is_public' => true],
            ['key' => 'site.logo_url', 'group' => '基础设置', 'label' => 'Logo 地址', 'type' => 'url', 'default' => '', 'description' => '控制台品牌 Logo 的公开 URL，可留空使用默认 Logo。', 'is_public' => true],
            ['key' => 'site.support_email', 'group' => '基础设置', 'label' => '客服邮箱', 'type' => 'string', 'default' => '', 'description' => '对外展示的客服邮箱。', 'is_public' => true],
            ['key' => 'site.support_phone', 'group' => '基础设置', 'label' => '客服电话', 'type' => 'string', 'default' => '', 'description' => '对外展示的客服电话。', 'is_public' => true],
            ['key' => 'app.url', 'group' => '基础设置', 'label' => '后端地址', 'type' => 'url', 'default' => env('APP_URL', 'http://127.0.0.1:8000'), 'description' => '应用对外访问地址。生产环境应使用 HTTPS。', 'config_path' => 'app.url'],
            ['key' => 'app.timezone', 'group' => '基础设置', 'label' => '系统时区', 'type' => 'string', 'default' => env('APP_TIMEZONE', 'Asia/Shanghai'), 'description' => '日期时间展示和统计使用的时区。', 'config_path' => 'app.timezone'],

            ['key' => 'payment.enabled', 'group' => '支付设置', 'label' => '启用支付', 'type' => 'bool', 'default' => true, 'description' => '关闭后仅允许人工或余额类内部流程，不创建在线支付订单。', 'config_path' => 'apizes.payments.enabled'],
            ['key' => 'payment.channel', 'group' => '支付设置', 'label' => '默认支付渠道', 'type' => 'enum', 'default' => 'alipay', 'options' => ['alipay', 'wechat', 'manual'], 'description' => '新支付订单使用的默认渠道。', 'config_path' => 'apizes.payments.default_channel'],
            ['key' => 'payment.callback_url', 'group' => '支付设置', 'label' => '支付回调地址', 'type' => 'url', 'default' => '', 'description' => '第三方支付平台回调地址。', 'config_path' => 'apizes.payments.callback_url'],
            ['key' => 'payment.callback_secret', 'group' => '支付设置', 'label' => '支付回调密钥', 'type' => 'password', 'default' => '', 'description' => '用于校验支付回调签名的密钥，保存后不会再次显示。', 'is_sensitive' => true, 'config_path' => 'apizes.payments.callback_secret'],
            ['key' => 'payment.return_url', 'group' => '支付设置', 'label' => '支付完成跳转地址', 'type' => 'url', 'default' => '', 'description' => '用户完成支付后跳转的前端地址。', 'config_path' => 'apizes.payments.return_url'],
            ['key' => 'payment.alipay.enabled', 'group' => '支付设置', 'label' => '启用支付宝', 'type' => 'bool', 'default' => false, 'description' => '允许用户使用支付宝创建在线充值或套餐订单。', 'config_path' => 'apizes.payments.alipay.enabled'],
            ['key' => 'payment.alipay.native.enabled', 'group' => '支付设置', 'label' => '支付宝 Native 当面付', 'type' => 'bool', 'default' => (bool) config('apizes.payments.products.alipay.native.enabled', true), 'description' => '支付宝扫码支付产品。需要先启用支付宝渠道；该产品当前已接入。', 'config_path' => 'apizes.payments.products.alipay.native.enabled'],
            ['key' => 'payment.alipay.page.enabled', 'group' => '支付设置', 'label' => '支付宝电脑网站支付', 'type' => 'bool', 'default' => (bool) config('apizes.payments.products.alipay.page.enabled', true), 'description' => '支付宝电脑网站支付。桌面端通过支付宝收银台表单完成充值或套餐购买；需要配置同步跳转地址。', 'config_path' => 'apizes.payments.products.alipay.page.enabled'],
            ['key' => 'payment.alipay.wap.enabled', 'group' => '支付设置', 'label' => '支付宝手机网站支付', 'type' => 'bool', 'default' => (bool) config('apizes.payments.products.alipay.wap.enabled', false), 'description' => '支付宝手机网站支付。当前版本尚未接入，不能启用。', 'config_path' => 'apizes.payments.products.alipay.wap.enabled', 'editable' => false],
            ['key' => 'payment.alipay.app_id', 'group' => '支付设置', 'label' => '支付宝 AppID', 'type' => 'string', 'default' => '', 'description' => '支付宝开放平台应用的 AppID。', 'config_path' => 'apizes.payments.alipay.app_id'],
            ['key' => 'payment.alipay.seller_id', 'group' => '支付设置', 'label' => '支付宝商户 PID', 'type' => 'string', 'default' => '', 'description' => '支付宝签约账户的商户 PID，用于校验异步通知中的收款方身份。', 'config_path' => 'apizes.payments.alipay.seller_id'],
            ['key' => 'payment.alipay.private_key', 'group' => '支付设置', 'label' => '支付宝应用私钥', 'type' => 'password', 'default' => '', 'description' => '支付宝应用私钥，支持多行 PEM 文本，保存后不会再次显示。', 'is_sensitive' => true, 'config_path' => 'apizes.payments.alipay.private_key'],
            ['key' => 'payment.alipay.public_key', 'group' => '支付设置', 'label' => '支付宝公钥', 'type' => 'password', 'default' => '', 'description' => '支付宝平台公钥，保存后不会再次显示。', 'is_sensitive' => true, 'config_path' => 'apizes.payments.alipay.public_key'],
            ['key' => 'payment.alipay.gateway_url', 'group' => '支付设置', 'label' => '支付宝网关地址', 'type' => 'url', 'default' => 'https://openapi.alipay.com/gateway.do', 'description' => '支付宝正式或沙箱网关地址。', 'config_path' => 'apizes.payments.alipay.gateway_url'],
            ['key' => 'payment.alipay.sign_type', 'group' => '支付设置', 'label' => '支付宝签名算法', 'type' => 'enum', 'default' => 'RSA2', 'options' => ['RSA2'], 'description' => '当前平台使用 RSA2 签名算法。', 'config_path' => 'apizes.payments.alipay.sign_type'],
            ['key' => 'payment.alipay.notify_url', 'group' => '支付设置', 'label' => '支付宝异步通知地址', 'type' => 'url', 'default' => rtrim((string) env('APP_URL', 'http://127.0.0.1:8000'), '/') . '/api/payment/notify/alipay', 'description' => '支付宝原生异步通知地址，必须能从公网访问。', 'config_path' => 'apizes.payments.alipay.notify_url'],
            ['key' => 'payment.wechat.enabled', 'group' => '支付设置', 'label' => '启用微信支付', 'type' => 'bool', 'default' => false, 'description' => '允许用户使用微信支付创建在线充值或套餐订单。', 'config_path' => 'apizes.payments.wechat.enabled'],
            ['key' => 'payment.wechat.native.enabled', 'group' => '支付设置', 'label' => '微信 Native 扫码支付', 'type' => 'bool', 'default' => (bool) config('apizes.payments.products.wechat.native.enabled', true), 'description' => '微信 Native 扫码支付产品。需要先启用微信支付渠道；该产品当前已接入。', 'config_path' => 'apizes.payments.products.wechat.native.enabled'],
            ['key' => 'payment.wechat.h5.enabled', 'group' => '支付设置', 'label' => '微信 H5 支付', 'type' => 'bool', 'default' => (bool) config('apizes.payments.products.wechat.h5.enabled', false), 'description' => '微信 H5 支付。当前版本尚未接入，不能启用。', 'config_path' => 'apizes.payments.products.wechat.h5.enabled', 'editable' => false],
            ['key' => 'payment.wechat.jsapi.enabled', 'group' => '支付设置', 'label' => '微信 JSAPI 支付', 'type' => 'bool', 'default' => (bool) config('apizes.payments.products.wechat.jsapi.enabled', false), 'description' => '微信 JSAPI 支付。当前版本尚未接入，不能启用。', 'config_path' => 'apizes.payments.products.wechat.jsapi.enabled', 'editable' => false],
            ['key' => 'payment.wechat.app.enabled', 'group' => '支付设置', 'label' => '微信 APP 支付', 'type' => 'bool', 'default' => (bool) config('apizes.payments.products.wechat.app.enabled', false), 'description' => '微信 APP 支付。当前版本尚未接入，不能启用。', 'config_path' => 'apizes.payments.products.wechat.app.enabled', 'editable' => false],
            ['key' => 'payment.wechat.app_id', 'group' => '支付设置', 'label' => '微信 AppID', 'type' => 'string', 'default' => '', 'description' => '微信公众平台或开放平台 AppID。', 'config_path' => 'apizes.payments.wechat.app_id'],
            ['key' => 'payment.wechat.merchant_id', 'group' => '支付设置', 'label' => '微信商户号', 'type' => 'string', 'default' => '', 'description' => '微信支付商户平台的商户号。', 'config_path' => 'apizes.payments.wechat.merchant_id'],
            ['key' => 'payment.wechat.serial_no', 'group' => '支付设置', 'label' => '微信证书序列号', 'type' => 'string', 'default' => '', 'description' => '微信支付 API 证书序列号。', 'config_path' => 'apizes.payments.wechat.serial_no'],
            ['key' => 'payment.wechat.api_v3_key', 'group' => '支付设置', 'label' => '微信 API v3 密钥', 'type' => 'password', 'default' => '', 'description' => '微信支付 API v3 密钥，保存后不会再次显示。', 'is_sensitive' => true, 'config_path' => 'apizes.payments.wechat.api_v3_key'],
            ['key' => 'payment.wechat.private_key', 'group' => '支付设置', 'label' => '微信商户私钥', 'type' => 'password', 'default' => '', 'description' => '微信支付商户 API 证书私钥，支持多行 PEM 文本。', 'is_sensitive' => true, 'config_path' => 'apizes.payments.wechat.private_key'],
            ['key' => 'payment.wechat.platform_serial_no', 'group' => '支付设置', 'label' => '微信平台证书序列号', 'type' => 'string', 'default' => '', 'description' => '用于验证微信支付响应与通知签名的平台证书序列号。', 'config_path' => 'apizes.payments.wechat.platform_serial_no'],
            ['key' => 'payment.wechat.platform_certificate', 'group' => '支付设置', 'label' => '微信平台证书', 'type' => 'password', 'default' => '', 'description' => '微信支付平台证书 PEM，保存后不会再次显示。', 'is_sensitive' => true, 'config_path' => 'apizes.payments.wechat.platform_certificate'],
            ['key' => 'payment.wechat.gateway_url', 'group' => '支付设置', 'label' => '微信支付网关地址', 'type' => 'url', 'default' => 'https://api.mch.weixin.qq.com', 'description' => '微信支付 API 网关地址。', 'config_path' => 'apizes.payments.wechat.gateway_url'],
            ['key' => 'payment.wechat.notify_url', 'group' => '支付设置', 'label' => '微信支付通知地址', 'type' => 'url', 'default' => rtrim((string) env('APP_URL', 'http://127.0.0.1:8000'), '/') . '/api/payment/notify/wechat', 'description' => '微信原生支付结果通知地址，必须能从公网访问。', 'config_path' => 'apizes.payments.wechat.notify_url'],
            ['key' => 'payment.wechat.refund_notify_url', 'group' => '支付设置', 'label' => '微信退款通知地址', 'type' => 'url', 'default' => rtrim((string) env('APP_URL', 'http://127.0.0.1:8000'), '/') . '/api/payment/notify/wechat/refund', 'description' => '微信原生退款结果通知地址，必须能从公网访问。', 'config_path' => 'apizes.payments.wechat.refund_notify_url'],

            ['key' => 'gateway.payload_max_bytes', 'group' => '网关设置', 'label' => '请求体最大字节数', 'type' => 'int', 'default' => 65536, 'description' => '平台接收单次请求体的最大字节数。', 'config_path' => 'apizes.payload_limits.bytes', 'min' => 1024, 'max' => 10485760],
            ['key' => 'gateway.payload_max_fields', 'group' => '网关设置', 'label' => '最大字段数', 'type' => 'int', 'default' => 100, 'description' => '请求 JSON 最大字段数量。', 'config_path' => 'apizes.payload_limits.fields', 'min' => 1, 'max' => 10000],
            ['key' => 'gateway.payload_max_array_items', 'group' => '网关设置', 'label' => '数组最大元素数', 'type' => 'int', 'default' => 100, 'description' => '请求中单个数组允许的最大元素数量。', 'config_path' => 'apizes.payload_limits.array_items', 'min' => 1, 'max' => 10000],
            ['key' => 'gateway.payload_max_depth', 'group' => '网关设置', 'label' => 'JSON 最大深度', 'type' => 'int', 'default' => 8, 'description' => '请求 JSON 嵌套深度上限。', 'config_path' => 'apizes.payload_limits.depth', 'min' => 1, 'max' => 32],
            ['key' => 'gateway.upstream_response_max_bytes', 'group' => '网关设置', 'label' => '上游响应保留上限', 'type' => 'int', 'default' => 0, 'description' => '热数据保留的上游响应最大字节数，0 表示完整保留。', 'config_path' => 'apizes.payload_limits.response_bytes', 'min' => 0, 'max' => 52428800],
            ['key' => 'gateway.api_key_last_used_throttle', 'group' => '网关设置', 'label' => '密钥使用时间写入间隔（秒）', 'type' => 'int', 'default' => 60, 'description' => '降低高并发调用时 API 密钥更新时间写入压力。', 'config_path' => 'apizes.api_key_last_used_throttle_seconds', 'min' => 1, 'max' => 86400],
            ['key' => 'gateway.user_rate_limit', 'group' => '网关设置', 'label' => '用户请求速率上限', 'type' => 'int', 'default' => 600, 'description' => '单用户每个限流周期允许的请求数。', 'config_path' => 'apizes.limits.user.max_attempts', 'min' => 1, 'max' => 1000000],
            ['key' => 'gateway.api_key_rate_limit', 'group' => '网关设置', 'label' => '密钥请求速率上限', 'type' => 'int', 'default' => 300, 'description' => '单个调用密钥每个限流周期允许的请求数。', 'config_path' => 'apizes.limits.api_key.max_attempts', 'min' => 1, 'max' => 1000000],

            ['key' => 'referral.enabled', 'group' => '推广设置', 'label' => '启用推广分润', 'type' => 'bool', 'default' => true, 'description' => '关闭后不再生成新的推广佣金。', 'config_path' => 'apizes.referral.enabled'],
            ['key' => 'referral.max_level', 'group' => '推广设置', 'label' => '最大分销层级', 'type' => 'int', 'default' => 1, 'description' => '推广关系允许的最大层级。', 'config_path' => 'apizes.referral.max_level', 'min' => 1, 'max' => 5],
            ['key' => 'referral.commission_rate', 'group' => '推广设置', 'label' => '默认分润比例', 'type' => 'decimal', 'default' => '0.200000', 'description' => '默认按平台利润计算的分润比例，范围 0 到 1。', 'config_path' => 'apizes.referral.commission_rate', 'min' => 0, 'max' => 1],
            ['key' => 'referral.settlement_days', 'group' => '推广设置', 'label' => '结算等待天数', 'type' => 'int', 'default' => 7, 'description' => '消费成功后进入可结算状态前的等待天数。', 'config_path' => 'apizes.referral.settlement_days', 'min' => 0, 'max' => 365],
            ['key' => 'referral.min_payout_amount', 'group' => '推广设置', 'label' => '最低提现金额', 'type' => 'decimal', 'default' => '10.000000', 'description' => '推广者发起提现所需的最低金额。', 'config_path' => 'apizes.referral.min_payout_amount', 'min' => 0, 'max' => 100000000],

            ['key' => 'mail.mailer', 'group' => '邮件设置', 'label' => '邮件驱动', 'type' => 'enum', 'default' => env('MAIL_MAILER', 'log'), 'options' => ['log', 'smtp', 'array', 'sendmail'], 'description' => '系统邮件发送驱动。', 'config_path' => 'mail.default'],
            ['key' => 'mail.host', 'group' => '邮件设置', 'label' => 'SMTP 主机', 'type' => 'string', 'default' => env('MAIL_HOST', '127.0.0.1'), 'description' => 'SMTP 服务器地址。', 'config_path' => 'mail.mailers.smtp.host'],
            ['key' => 'mail.port', 'group' => '邮件设置', 'label' => 'SMTP 端口', 'type' => 'int', 'default' => (int) env('MAIL_PORT', 2525), 'description' => 'SMTP 服务器端口。', 'config_path' => 'mail.mailers.smtp.port', 'min' => 1, 'max' => 65535],
            ['key' => 'mail.username', 'group' => '邮件设置', 'label' => 'SMTP 用户名', 'type' => 'string', 'default' => env('MAIL_USERNAME', ''), 'description' => 'SMTP 登录用户名。', 'config_path' => 'mail.mailers.smtp.username'],
            ['key' => 'mail.password', 'group' => '邮件设置', 'label' => 'SMTP 密码', 'type' => 'password', 'default' => '', 'description' => 'SMTP 登录密码，保存后不会再次显示。', 'is_sensitive' => true, 'config_path' => 'mail.mailers.smtp.password'],
            ['key' => 'mail.from_address', 'group' => '邮件设置', 'label' => '发件邮箱', 'type' => 'string', 'default' => env('MAIL_FROM_ADDRESS', 'hello@example.com'), 'description' => '系统邮件默认发件地址。', 'config_path' => 'mail.from.address'],
            ['key' => 'mail.from_name', 'group' => '邮件设置', 'label' => '发件人名称', 'type' => 'string', 'default' => env('MAIL_FROM_NAME', env('APP_NAME', 'Apizes')), 'description' => '系统邮件显示的发件人名称。', 'config_path' => 'mail.from.name'],
            ['key' => 'sms.enabled', 'group' => '短信设置', 'label' => '启用短信验证码', 'type' => 'bool', 'default' => (bool) env('APIZES_SMS_ENABLED', false), 'description' => '启用后，注册页可使用短信验证码注册；未配置完整时不会发送或保存可用验证码。', 'config_path' => 'apizes.sms.enabled'],
            ['key' => 'sms.provider', 'group' => '短信设置', 'label' => '短信服务商', 'type' => 'enum', 'default' => env('APIZES_SMS_PROVIDER', 'aliyun_sms'), 'options' => ['aliyun_sms', 'tencent_sms', 'custom_http'], 'description' => '选择阿里云短信、腾讯云短信或自定义 HTTP 短信网关。', 'config_path' => 'apizes.sms.provider'],
            ['key' => 'sms.endpoint', 'group' => '短信设置', 'label' => '短信接口地址', 'type' => 'url', 'default' => env('APIZES_SMS_ENDPOINT', ''), 'description' => '可覆盖服务商默认 API 地址；自定义 HTTP 模式必须填写 HTTPS 地址。', 'config_path' => 'apizes.sms.endpoint'],
            ['key' => 'sms.region', 'group' => '短信设置', 'label' => '服务商地域', 'type' => 'string', 'default' => env('APIZES_SMS_REGION', 'cn-hangzhou'), 'description' => '阿里云常用 cn-hangzhou，腾讯云常用 ap-guangzhou。自定义 HTTP 模式可留空。', 'config_path' => 'apizes.sms.region'],
            ['key' => 'sms.access_key', 'group' => '短信设置', 'label' => '访问密钥 / SecretId', 'type' => 'password', 'default' => env('APIZES_SMS_ACCESS_KEY', ''), 'description' => '阿里云填写 AccessKeyId，腾讯云填写 SecretId；保存后不会再次显示。', 'is_sensitive' => true, 'config_path' => 'apizes.sms.access_key'],
            ['key' => 'sms.secret_key', 'group' => '短信设置', 'label' => '私密密钥 / SecretKey', 'type' => 'password', 'default' => env('APIZES_SMS_SECRET_KEY', ''), 'description' => '短信服务商的 AccessKeySecret 或 SecretKey，保存后不会再次显示。', 'is_sensitive' => true, 'config_path' => 'apizes.sms.secret_key'],
            ['key' => 'sms.app_id', 'group' => '短信设置', 'label' => '短信应用 SDKAppID', 'type' => 'string', 'default' => env('APIZES_SMS_APP_ID', ''), 'description' => '腾讯云短信应用 SDKAppID；阿里云短信无需填写。', 'config_path' => 'apizes.sms.app_id'],
            ['key' => 'sms.sign_name', 'group' => '短信设置', 'label' => '短信签名', 'type' => 'string', 'default' => env('APIZES_SMS_SIGN_NAME', ''), 'description' => '在短信服务商控制台审核通过的签名名称。', 'config_path' => 'apizes.sms.sign_name'],
            ['key' => 'sms.template_code', 'group' => '短信设置', 'label' => '短信模板编码', 'type' => 'string', 'default' => env('APIZES_SMS_TEMPLATE_CODE', ''), 'description' => '阿里云填写 TemplateCode，腾讯云填写 TemplateId。', 'config_path' => 'apizes.sms.template_code'],
            ['key' => 'sms.template_param', 'group' => '短信设置', 'label' => '验证码变量名', 'type' => 'string', 'default' => env('APIZES_SMS_TEMPLATE_PARAM', 'code'), 'description' => '自定义 HTTP 模式下的验证码字段名；原生服务商模板通常使用 code。', 'config_path' => 'apizes.sms.template_param'],
            ['key' => 'sms.phone_param', 'group' => '短信设置', 'label' => '手机号参数名', 'type' => 'string', 'default' => env('APIZES_SMS_PHONE_PARAM', 'phone'), 'description' => '自定义 HTTP 模式下的手机号字段名；阿里云和腾讯云原生接口使用固定字段。', 'config_path' => 'apizes.sms.phone_param'],
            ['key' => 'sms.timeout', 'group' => '短信设置', 'label' => '请求超时（秒）', 'type' => 'int', 'default' => (int) env('APIZES_SMS_TIMEOUT', 8), 'description' => '短信接口连接与响应超时时间，范围 1–30 秒。', 'config_path' => 'apizes.sms.timeout', 'min' => 1, 'max' => 30],
            ['key' => 'sms.custom_method', 'group' => '短信设置', 'label' => '自定义请求方法', 'type' => 'enum', 'default' => env('APIZES_SMS_CUSTOM_METHOD', 'POST'), 'options' => ['GET', 'POST', 'PUT', 'PATCH'], 'description' => '自定义 HTTP 短信网关的请求方法。', 'config_path' => 'apizes.sms.custom_method'],
            ['key' => 'sms.custom_headers', 'group' => '短信设置', 'label' => '自定义请求头 JSON', 'type' => 'json', 'default' => [], 'description' => '自定义 HTTP 请求头 JSON 对象，可使用 ${phone}、${code} 等变量；敏感内容加密保存。', 'is_sensitive' => true, 'config_path' => 'apizes.sms.custom_headers'],
            ['key' => 'sms.custom_query', 'group' => '短信设置', 'label' => '自定义查询参数 JSON', 'type' => 'json', 'default' => [], 'description' => '自定义 HTTP URL 查询参数 JSON 对象，可使用 ${phone}、${code} 等变量；敏感内容加密保存。', 'is_sensitive' => true, 'config_path' => 'apizes.sms.custom_query'],
            ['key' => 'sms.custom_body', 'group' => '短信设置', 'label' => '自定义请求体 JSON', 'type' => 'json', 'default' => [], 'description' => '自定义 HTTP 请求体 JSON 对象，可使用 ${phone}、${code}、${template_code} 等变量；敏感内容加密保存。', 'is_sensitive' => true, 'config_path' => 'apizes.sms.custom_body'],
            ['key' => 'storage.default_disk', 'group' => '存储设置', 'label' => '默认存储磁盘', 'type' => 'enum', 'default' => env('FILESYSTEM_DISK', 'local'), 'options' => ['local', 'public', 's3'], 'description' => '归档文件和默认上传使用的存储磁盘。选择对象存储后，下面的 S3 兼容参数会用于归档文件。', 'config_path' => 'filesystems.default'],
            ['key' => 'storage.object_provider', 'group' => '存储设置', 'label' => '对象存储服务商', 'type' => 'enum', 'default' => 'aws_s3', 'options' => ['aws_s3', 'tencent_cos', 'aliyun_oss', 'minio', 'custom_s3'], 'description' => '选择 S3 兼容对象存储服务商。腾讯云 COS 和阿里云 OSS 需同时填写对应 Endpoint。', 'config_path' => 'apizes.storage.object_provider'],
            ['key' => 'storage.s3_endpoint', 'group' => '存储设置', 'label' => '对象存储 Endpoint', 'type' => 'url', 'default' => env('AWS_ENDPOINT', ''), 'description' => '对象存储 API 地址，例如 COS 或 OSS 的地域 Endpoint；AWS S3 可留空。', 'config_path' => 'filesystems.disks.s3.endpoint'],
            ['key' => 'storage.s3_region', 'group' => '存储设置', 'label' => '对象存储地域', 'type' => 'string', 'default' => env('AWS_DEFAULT_REGION', 'us-east-1'), 'description' => '服务商地域标识，例如 ap-guangzhou、oss-cn-hangzhou。', 'config_path' => 'filesystems.disks.s3.region'],
            ['key' => 'storage.s3_bucket', 'group' => '存储设置', 'label' => '对象存储 Bucket', 'type' => 'string', 'default' => env('AWS_BUCKET', ''), 'description' => '存储桶名称；腾讯云 COS 通常为 bucket-appid 格式。', 'config_path' => 'filesystems.disks.s3.bucket'],
            ['key' => 'storage.s3_access_key', 'group' => '存储设置', 'label' => '对象存储访问密钥', 'type' => 'password', 'default' => env('AWS_ACCESS_KEY_ID', ''), 'description' => '服务商访问密钥 ID，保存后不会再次显示。', 'is_sensitive' => true, 'config_path' => 'filesystems.disks.s3.key'],
            ['key' => 'storage.s3_secret_key', 'group' => '存储设置', 'label' => '对象存储私密密钥', 'type' => 'password', 'default' => env('AWS_SECRET_ACCESS_KEY', ''), 'description' => '服务商访问密钥 Secret，保存后不会再次显示。', 'is_sensitive' => true, 'config_path' => 'filesystems.disks.s3.secret'],
            ['key' => 'storage.s3_url', 'group' => '存储设置', 'label' => '对象存储访问 URL', 'type' => 'url', 'default' => env('AWS_URL', ''), 'description' => '用于生成公开访问地址的自定义域名，可留空使用服务商默认地址。', 'config_path' => 'filesystems.disks.s3.url'],
            ['key' => 'storage.s3_path_style', 'group' => '存储设置', 'label' => '使用 Path Style', 'type' => 'bool', 'default' => (bool) env('AWS_USE_PATH_STYLE_ENDPOINT', false), 'description' => 'MinIO 或部分自定义 S3 服务需要启用；COS、OSS 通常关闭。', 'config_path' => 'filesystems.disks.s3.use_path_style_endpoint'],
            ['key' => 'storage.s3_prefix', 'group' => '存储设置', 'label' => '对象存储目录前缀', 'type' => 'string', 'default' => env('APIZES_STORAGE_PREFIX', ''), 'description' => '归档文件统一写入的目录前缀，可留空。', 'config_path' => 'apizes.storage.prefix'],
        ];
    }

    public function seedDefaults(): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }
        foreach ($this->definitions() as $definition) {
            $setting = SystemSetting::query()->firstOrNew(['key' => $definition['key']]);
            $setting->fill([
                'group' => $definition['group'], 'label' => $definition['label'], 'type' => $definition['type'],
                'options' => $definition['options'] ?? null, 'description' => $definition['description'] ?? null,
                'is_sensitive' => $definition['is_sensitive'] ?? false, 'is_public' => $definition['is_public'] ?? false,
                'is_system' => true, 'editable' => $definition['editable'] ?? true,
                'status' => $setting->exists ? $setting->status : 'active',
            ]);
            if (! $setting->exists || $setting->value === null) {
                $setting->value = $this->encodeValue($definition['default'] ?? null, $definition['type'], (bool) ($definition['is_sensitive'] ?? false));
            }
            $setting->save();
        }
        $this->clearCache();
    }

    public function active(): Collection
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return collect();
            }
            return Cache::remember(self::CACHE_KEY, now()->addMinutes(5), fn (): Collection => SystemSetting::query()->where('status', 'active')->orderBy('group')->orderBy('id')->get());
        } catch (\Throwable) {
            try {
                return SystemSetting::query()->where('status', 'active')->orderBy('group')->orderBy('id')->get();
            } catch (\Throwable) {
                return collect();
            }
        }
    }

    public function value(SystemSetting $setting): mixed
    {
        if ($setting->value === null) {
            return null;
        }
        $raw = $setting->is_sensitive ? $this->decrypt($setting->value) : $setting->value;
        return $this->decodeValue($raw, $setting->type);
    }

    public function set(SystemSetting $setting, mixed $value, int $userId, bool $applyRuntime = true): SystemSetting
    {
        if (! $setting->editable) {
            throw ValidationException::withMessages(['value' => ['该配置由部署环境管理，不允许在后台修改']]);
        }
        $normalized = $this->validateValue($setting, $value);
        $setting->forceFill([
            'value' => $this->encodeValue($normalized, $setting->type, $setting->is_sensitive),
            'updated_by' => $userId,
        ])->save();
        $this->clearCache();
        if ($applyRuntime) {
            $this->applyOne($setting);
        }
        return $setting->fresh();
    }

    public function serialize(SystemSetting $setting): array
    {
        $configured = $setting->value !== null && $setting->value !== '';
        return [
            'id' => $setting->id, 'key' => $setting->key, 'group' => $setting->group, 'label' => $setting->label,
            'type' => $setting->type, 'value' => $setting->is_sensitive ? null : $this->value($setting),
            'configured' => $configured, 'options' => $setting->options ?? [], 'description' => $setting->description,
            'is_sensitive' => (bool) $setting->is_sensitive, 'is_public' => (bool) $setting->is_public,
            'is_system' => (bool) $setting->is_system, 'editable' => (bool) $setting->editable,
            'status' => $setting->status, 'updated_at' => $setting->updated_at?->toISOString(),
        ];
    }

    public function publicValues(): array
    {
        return $this->active()->where('is_public', true)->mapWithKeys(fn (SystemSetting $setting): array => [$setting->key => $this->value($setting)])->all();
    }

    public function clearCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
            // A cache outage must not prevent an operator from saving config.
        }
    }

    private function validateValue(SystemSetting $setting, mixed $value): mixed
    {
        if ($setting->is_sensitive && ($value === null || $value === '')) {
            return $this->value($setting);
        }
        $definition = collect($this->definitions())->firstWhere('key', $setting->key) ?? [];
        $type = $setting->type;
        if ($type === 'bool') {
            if (is_bool($value)) return $value;
            if (in_array(strtolower((string) $value), ['1', 'true', 'on', 'yes'], true)) return true;
            if (in_array(strtolower((string) $value), ['0', 'false', 'off', 'no'], true)) return false;
            throw ValidationException::withMessages(['value' => ['请输入有效的开关值']]);
        }
        if ($type === 'int') {
            if (filter_var($value, FILTER_VALIDATE_INT) === false) throw ValidationException::withMessages(['value' => ['请输入整数']]);
            $number = (int) $value;
            if (isset($definition['min']) && $number < $definition['min'] || isset($definition['max']) && $number > $definition['max']) throw ValidationException::withMessages(['value' => ['数值超出允许范围']]);
            return $number;
        }
        if ($type === 'decimal') {
            if (! is_numeric($value)) throw ValidationException::withMessages(['value' => ['请输入有效数字']]);
            $number = (float) $value;
            if (isset($definition['min']) && $number < $definition['min'] || isset($definition['max']) && $number > $definition['max']) throw ValidationException::withMessages(['value' => ['数值超出允许范围']]);
            return number_format($number, 6, '.', '');
        }
        if ($type === 'url' && $value !== '' && filter_var((string) $value, FILTER_VALIDATE_URL) === false) throw ValidationException::withMessages(['value' => ['请输入有效 URL']]);
        if ($type === 'enum' && ! in_array((string) $value, $setting->options ?? [], true)) throw ValidationException::withMessages(['value' => ['请选择有效选项']]);
        if ($type === 'json') {
            if (is_string($value)) json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            elseif (! is_array($value)) throw ValidationException::withMessages(['value' => ['请输入有效 JSON']]);
            return is_string($value) ? json_decode($value, true, 512, JSON_THROW_ON_ERROR) : $value;
        }
        if ($setting->key === 'storage.s3_prefix' && ! StoragePrefix::isSafe((string) $value)) {
            throw ValidationException::withMessages(['value' => ['对象存储目录前缀不能包含相对路径或控制字符']]);
        }
        return is_scalar($value) || $value === null ? (string) $value : throw ValidationException::withMessages(['value' => ['配置值格式不正确']]);
    }

    private function encodeValue(mixed $value, string $type, bool $sensitive): ?string
    {
        if ($value === null || ($sensitive && $value === '')) return null;
        $raw = $type === 'json' ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : (string) $value;
        return $sensitive ? Crypt::encryptString($raw) : $raw;
    }

    private function decodeValue(string $value, string $type): mixed
    {
        return $type === 'bool' ? in_array(strtolower($value), ['1', 'true', 'on', 'yes'], true)
            : ($type === 'int' ? (int) $value : ($type === 'decimal' ? number_format((float) $value, 6, '.', '') : ($type === 'json' ? json_decode($value, true) : $value)));
    }

    private function decrypt(string $value): string
    {
        try { return Crypt::decryptString($value); } catch (\Throwable) { return ''; }
    }

    private function applyOne(SystemSetting $setting): void
    {
        $definition = collect($this->definitions())->firstWhere('key', $setting->key);
        if ($setting->status !== 'active') {
            return;
        }

        $value = $this->value($setting);
        if (! empty($definition['config_path'])) {
            Config::set($definition['config_path'], $value);
        }

        // The archive worker reads its own disk setting so it can be moved to
        // object storage independently from Laravel's default disk.
        if ($setting->key === 'storage.default_disk') {
            Config::set('filesystems.default', $value);
            Config::set('apizes.payload_archive_disk', $value);
        }

        // A resolved disk keeps the old adapter/config in memory. Forget it
        // after an operator changes credentials or endpoint in the console.
        if (str_starts_with($setting->key, 'storage.s3_')) {
            try {
                app('filesystem')->forgetDisk('s3');
            } catch (\Throwable) {
                // The disk may not have been resolved during this request.
            }
        }
    }

    public function applyToConfig(): void
    {
        foreach ($this->active() as $setting) $this->applyOne($setting);
    }
}
