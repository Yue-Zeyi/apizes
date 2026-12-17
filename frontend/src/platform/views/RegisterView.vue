<template>
  <main class="login-page">
    <section class="login-brand">
      <div class="login-brand-content">
        <div class="login-mark">
          <img :src="siteConfig.logo_url || defaultLogo" :alt="siteName" />
        </div>
        <div class="login-brand-copy">
          <p>开发者注册</p>
          <h1>{{ siteName }}</h1>
          <span>统一 API 交易与运营控制台</span>
        </div>
        <div class="login-status"><icon-safe />开发者账户入口</div>
      </div>
    </section>
    <section class="login-panel register-panel">
      <div class="login-form-wrap register-form-wrap">
        <header>
          <span>创建账户</span>
          <h2>注册开发者账户</h2>
          <p class="login-intro">填写账户信息，开始使用统一 API 服务</p>
        </header>
        <a-form
          :model="form"
          layout="vertical"
          size="large"
          @submit-success="handleRegister"
        >
          <div class="contact-heading">
            <div>
              <span class="contact-label">注册验证方式</span>
              <p class="field-hint"
                >请选择一种方式接收验证码，验证后即可创建账户</p
              >
            </div>
            <a-tag color="blue" size="small">安全验证</a-tag>
          </div>
          <a-radio-group
            v-model="contactMode"
            type="button"
            size="large"
            class="contact-mode-switch"
            aria-label="注册验证方式"
            @change="handleContactModeChange"
          >
            <a-radio value="email"><icon-email />邮箱注册</a-radio>
            <a-radio value="phone"><icon-phone />手机号注册</a-radio>
          </a-radio-group>
          <a-form-item
            field="username"
            label="用户名"
            :rules="[{ required: true, message: '请输入用户名' }]"
          >
            <a-input
              v-model="form.username"
              autocomplete="username"
              placeholder="3-64 位字母、数字或下划线"
            >
              <template #prefix><icon-user /></template>
            </a-input>
          </a-form-item>
          <a-form-item
            v-if="contactMode === 'email'"
            field="email"
            label="注册邮箱"
            :rules="emailRules"
          >
            <a-input-group class="verification-input-group">
              <a-input
                v-model="form.email"
                autocomplete="email"
                inputmode="email"
                placeholder="name@example.com"
                :disabled="sendingCode"
              >
                <template #prefix><icon-email /></template>
              </a-input>
              <a-button
                type="secondary"
                class="send-code-button"
                :loading="sendingCode"
                :disabled="countdown > 0"
                aria-label="发送邮箱验证码"
                @click="sendVerificationCode"
              >
                {{ countdown > 0 ? `${countdown} 秒后重发` : '发送验证码' }}
              </a-button>
            </a-input-group>
          </a-form-item>
          <a-form-item
            v-else
            field="phone"
            label="注册手机号"
            :rules="phoneRules"
          >
            <a-input-group class="verification-input-group">
              <a-input
                v-model="form.phone"
                autocomplete="tel"
                inputmode="tel"
                maxlength="11"
                placeholder="请输入 11 位手机号"
                :disabled="sendingCode"
              >
                <template #prefix><icon-phone /></template>
              </a-input>
              <a-button
                type="secondary"
                class="send-code-button"
                :loading="sendingCode"
                :disabled="countdown > 0"
                aria-label="发送短信验证码"
                @click="sendVerificationCode"
              >
                {{ countdown > 0 ? `${countdown} 秒后重发` : '发送验证码' }}
              </a-button>
            </a-input-group>
            <template #extra>
              <span class="form-extra"
                >短信服务需在后台完成配置后才能使用。</span
              >
            </template>
          </a-form-item>
          <a-form-item
            field="verification_code"
            label="验证码"
            :rules="verificationCodeRules"
          >
            <a-input
              v-model="form.verification_code"
              autocomplete="one-time-code"
              inputmode="numeric"
              maxlength="6"
              placeholder="请输入 6 位验证码"
              :disabled="!codeSent"
              aria-describedby="verification-code-help"
            >
              <template #prefix><icon-safe /></template>
            </a-input>
            <template #extra>
              <span
                id="verification-code-help"
                class="form-extra"
                aria-live="polite"
              >
                {{
                  codeSent
                    ? `验证码已发送至 ${maskedContact}`
                    : '请先点击右侧按钮获取验证码'
                }}
              </span>
            </template>
          </a-form-item>
          <p class="password-policy-note">
            <icon-safe />密码需要{{ PASSWORD_POLICY_TEXT }}
          </p>
          <div class="field-grid">
            <a-form-item
              field="password"
              label="密码"
              :rules="[
                { required: true, message: '请输入密码' },
                { minLength: 12, message: '密码至少需要 12 位' },
              ]"
            >
              <a-input-password
                v-model="form.password"
                autocomplete="new-password"
                placeholder="至少 12 位，包含大小写字母、数字和符号"
              >
                <template #prefix><icon-lock /></template>
              </a-input-password>
            </a-form-item>
            <a-form-item
              field="password_confirmation"
              label="确认密码"
              :rules="passwordConfirmationRules"
            >
              <a-input-password
                v-model="form.password_confirmation"
                autocomplete="new-password"
                placeholder="再次输入密码"
              >
                <template #prefix><icon-lock /></template>
              </a-input-password>
            </a-form-item>
          </div>
          <a-form-item field="referral_code" label="推广码（选填）">
            <a-input
              v-model="form.referral_code"
              maxlength="32"
              placeholder="请输入推广码"
            >
              <template #prefix><icon-link /></template>
            </a-input>
          </a-form-item>
          <a-button
            html-type="submit"
            type="primary"
            long
            size="large"
            :loading="loading"
            :disabled="!codeSent"
          >
            创建账户 <icon-arrow-right />
          </a-button>
        </a-form>
        <div class="auth-switch">
          <span>已有账户？</span><router-link to="/login">返回登录</router-link>
        </div>
      </div>
    </section>
  </main>
</template>

<script setup lang="ts">
  import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
  } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { useRoute, useRouter } from 'vue-router';
  import defaultLogo from '@/assets/logo.png';
  import { request } from '../api/client';
  import { useAuthStore } from '../store';
  import type { UserInfo } from '../types';
  import registrationContactPayload from '../utils/auth-contact';
  import { useSiteRuntime } from '../composables/use-site-runtime';
  import {
    PASSWORD_POLICY_TEXT,
    validateStrongPassword,
  } from '../utils/password-policy';
  import { apiErrorMessage } from '../utils/admin-forms';

  interface RegisterResponse {
    user: UserInfo;
  }

  const auth = useAuthStore();
  const { siteConfig, siteName, loadSiteConfig } = useSiteRuntime();
  const router = useRouter();
  const route = useRoute();
  const loading = ref(false);
  const sendingCode = ref(false);
  const codeSent = ref(false);
  const countdown = ref(0);
  const contactMode = ref<'email' | 'phone'>('email');
  const sentContact = ref('');
  let countdownTimer: ReturnType<typeof setInterval> | null = null;
  const form = reactive({
    username: '',
    email: '',
    phone: '',
    verification_code: '',
    password: '',
    password_confirmation: '',
    referral_code: String(route.query.ref || route.query.referral_code || ''),
  });
  const passwordConfirmationRules = [
    { required: true, message: '请再次输入密码' },
    { minLength: 12, message: '密码至少需要 12 位' },
    {
      validator: (
        value: string | undefined,
        callback: (error?: string) => void
      ) => {
        if (value && value !== form.password) {
          callback('两次输入的密码不一致');
          return;
        }
        callback();
      },
    },
  ];
  const emailRules = [
    { required: true, message: '请输入注册邮箱' },
    { type: 'email' as const, message: '请输入有效邮箱' },
  ];
  const phoneRules = [
    { required: true, message: '请输入注册手机号' },
    { match: /^1[3-9]\d{9}$/, message: '请输入有效的 11 位手机号' },
  ];
  const verificationCodeRules = [
    { required: true, message: '请输入验证码' },
    { match: /^\d{6}$/, message: '请输入 6 位数字验证码' },
  ];
  const contactValue = computed(() =>
    contactMode.value === 'email' ? form.email.trim() : form.phone.trim()
  );
  const maskedContact = computed(() => {
    if (contactMode.value === 'email') {
      const [name, domain] = form.email.trim().split('@');
      if (!name || !domain) return form.email.trim();
      const visibleName =
        name.length <= 2 ? name.slice(0, 1) : name.slice(0, 2);
      return `${visibleName}${'*'.repeat(
        Math.max(1, name.length - visibleName.length)
      )}@${domain}`;
    }
    const phone = form.phone.trim();
    return phone.length === 11
      ? `${phone.slice(0, 3)}****${phone.slice(-4)}`
      : phone;
  });
  onMounted(loadSiteConfig);

  const clearCountdown = (): void => {
    if (countdownTimer) {
      clearInterval(countdownTimer);
      countdownTimer = null;
    }
    countdown.value = 0;
  };

  watch(contactValue, (value) => {
    if (sentContact.value && value !== sentContact.value) {
      codeSent.value = false;
      sentContact.value = '';
      form.verification_code = '';
      clearCountdown();
    }
  });

  const startCountdown = (seconds = 60): void => {
    clearCountdown();
    countdown.value = Math.max(1, Math.min(Math.floor(seconds), 600));
    countdownTimer = setInterval(() => {
      if (countdown.value <= 1) {
        clearCountdown();
        return;
      }
      countdown.value -= 1;
    }, 1000);
  };

  const handleContactModeChange = (): void => {
    form.verification_code = '';
    codeSent.value = false;
    clearCountdown();
  };

  const verificationErrorMessage = (error: unknown): string => {
    const code = (error as { response?: { data?: { code?: unknown } } })
      ?.response?.data?.code;
    if (code === 'SMS_NOT_CONFIGURED' || code === 'AUTH_SMS_NOT_CONFIGURED') {
      return '短信服务尚未配置，暂不能使用手机号注册，请改用邮箱注册';
    }
    if (
      code === 'MAIL_NOT_CONFIGURED' ||
      code === 'EMAIL_NOT_CONFIGURED' ||
      code === 'AUTH_EMAIL_NOT_CONFIGURED'
    ) {
      return '邮件服务尚未配置，请联系管理员或改用手机号注册';
    }
    return apiErrorMessage(
      error,
      contactMode.value === 'phone'
        ? '短信验证码发送失败，请稍后重试'
        : '邮箱验证码发送失败，请稍后重试'
    );
  };

  const sendVerificationCode = async (): Promise<void> => {
    const contact = contactValue.value;
    if (
      (contactMode.value === 'email' &&
        (!contact || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(contact))) ||
      (contactMode.value === 'phone' && !/^1[3-9]\d{9}$/.test(contact))
    ) {
      Message.warning(
        contactMode.value === 'phone'
          ? '请输入有效的 11 位手机号'
          : '请输入有效邮箱后再发送验证码'
      );
      return;
    }
    const requestMode = contactMode.value;
    const requestContact = contact;
    sendingCode.value = true;
    try {
      const data =
        (await request<{
          expires_in?: number;
          cooldown?: number;
          cooldown_seconds?: number;
          retry_after?: number;
        }>({
          url: '/auth/verification-codes',
          method: 'post',
          data: { contact: requestContact, purpose: 'register' },
        })) || {};
      // The user may switch the registration mode while the request is in
      // flight. A stale response must never mark the new contact as verified.
      if (
        requestMode !== contactMode.value ||
        requestContact !== contactValue.value
      ) {
        return;
      }
      codeSent.value = true;
      sentContact.value = requestContact;
      form.verification_code = '';
      startCountdown(
        data.cooldown || data.cooldown_seconds || data.retry_after || 60
      );
      Message.success(
        requestMode === 'phone'
          ? '短信验证码已发送，请注意查收'
          : '邮箱验证码已发送，请注意查收'
      );
    } catch (error) {
      if (
        requestMode !== contactMode.value ||
        requestContact !== contactValue.value
      ) {
        return;
      }
      codeSent.value = false;
      Message.error(verificationErrorMessage(error));
    } finally {
      sendingCode.value = false;
    }
  };

  onBeforeUnmount(clearCountdown);

  const handleRegister = async (): Promise<void> => {
    if (!codeSent.value || sentContact.value !== contactValue.value) {
      Message.warning('请先获取并填写验证码');
      return;
    }
    let contact: { email?: string; phone?: string };
    try {
      contact =
        contactMode.value === 'email'
          ? registrationContactPayload(form.email, '')
          : registrationContactPayload('', form.phone);
    } catch (error) {
      Message.warning(
        error instanceof Error ? error.message : '请填写有效的注册方式'
      );
      return;
    }
    if (!/^\d{6}$/.test(form.verification_code.trim())) {
      Message.warning('请输入 6 位数字验证码');
      return;
    }
    if (form.password !== form.password_confirmation) {
      Message.warning('两次输入的密码不一致');
      return;
    }
    const passwordError = validateStrongPassword(form.password, [
      form.username,
      form.email,
      form.phone,
    ]);
    if (passwordError) {
      Message.warning(passwordError);
      return;
    }
    loading.value = true;
    try {
      const data = await request<RegisterResponse>({
        url: '/auth/register',
        method: 'post',
        data: {
          username: form.username,
          ...contact,
          verification_channel: contactMode.value,
          ...(contactMode.value === 'email'
            ? { email_code: form.verification_code.trim() }
            : { phone_code: form.verification_code.trim() }),
          password: form.password,
          password_confirmation: form.password_confirmation,
          referral_code: form.referral_code.trim() || undefined,
        },
      });
      auth.acceptUser(data.user);
      Message.success(`欢迎加入，${data.user.username}`);
      await router.replace('/dashboard');
    } catch (error) {
      Message.error(apiErrorMessage(error, '注册失败，请检查账户信息'));
    } finally {
      loading.value = false;
    }
  };
</script>

<style scoped lang="less">
  .register-panel {
    align-items: flex-start;
    overflow-y: auto;
  }
  .register-form-wrap {
    width: min(620px, 100%);
    margin: auto;
  }
  .field-hint {
    margin: 4px 0 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.5;
  }
  .contact-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
    margin-bottom: 12px;
  }
  .contact-label {
    display: block;
    color: var(--ink);
    font-size: 13px;
    font-weight: 600;
  }
  .contact-mode-switch {
    display: flex;
    width: 100%;
    margin-bottom: 20px;
  }
  .contact-mode-switch :deep(.arco-radio-button) {
    display: inline-flex;
    flex: 1;
    align-items: center;
    justify-content: center;
    gap: 7px;
  }
  .verification-input-group {
    display: flex;
    width: 100%;
  }
  .verification-input-group :deep(.arco-input-wrapper) {
    min-width: 0;
    flex: 1;
  }
  .send-code-button {
    flex: 0 0 116px;
    min-height: 44px;
    margin-left: 8px;
    border-color: var(--line);
    color: var(--accent);
    background: var(--brand-blue-soft);
  }
  .send-code-button:not(:disabled):hover {
    color: var(--accent-hover);
    background: #dceaff;
    border-color: #a8c7ff;
  }
  .form-extra {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.5;
  }
  .field-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
  }
  .auth-switch {
    display: flex;
    justify-content: center;
    gap: 7px;
    margin-top: 20px;
    color: var(--muted);
    font-size: 13px;
  }
  .password-policy-note {
    display: flex;
    align-items: center;
    gap: 6px;
    margin: -8px 0 18px;
    color: var(--muted);
    font-size: 12px;
  }
  .register-form-wrap :deep(.arco-form-item-label) {
    white-space: nowrap;
  }
  .auth-switch a {
    color: var(--accent);
    text-decoration: none;
  }
  @media (max-width: 520px) {
    .contact-heading {
      align-items: flex-start;
    }
    .contact-mode-switch {
      margin-bottom: 16px;
    }
    .verification-input-group {
      align-items: stretch;
    }
    .send-code-button {
      flex-basis: 104px;
      margin-left: 6px;
      padding: 0 8px;
      font-size: 12px;
    }
    .field-grid {
      grid-template-columns: 1fr;
      gap: 0;
    }
  }
</style>
