<template>
  <main class="login-page">
    <section class="login-brand">
      <div class="login-brand-content">
        <div class="login-mark">
          <img :src="siteConfig.logo_url || defaultLogo" :alt="siteName" />
        </div>
        <div class="login-brand-copy">
          <p>账户恢复</p>
          <h1>{{ siteName }}</h1>
          <span>统一 API 交易与运营控制台</span>
        </div>
        <div class="login-status"><icon-safe />账户安全入口</div>
      </div>
    </section>
    <section class="login-panel">
      <div class="login-form-wrap reset-form-wrap">
        <header><span>重置凭证</span><h2>设置新密码</h2></header>
        <a-alert v-if="!hasResetToken" type="warning" class="token-alert">
          重置链接无效，请重新申请密码重置邮件。
        </a-alert>
        <a-form
          :model="form"
          layout="vertical"
          size="large"
          @submit-success="handleReset"
        >
          <a-form-item
            field="email"
            label="注册邮箱"
            :rules="[
              { required: true, message: '请输入邮箱' },
              { type: 'email', message: '请输入有效邮箱' },
            ]"
          >
            <a-input v-model="form.email" autocomplete="email">
              <template #prefix><icon-email /></template>
            </a-input>
          </a-form-item>
          <a-form-item
            field="password"
            label="新密码"
            :rules="[
              { required: true, message: '请输入新密码' },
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
            label="确认新密码"
            :rules="[
              { required: true, message: '请再次输入新密码' },
              { minLength: 12, message: '密码至少需要 12 位' },
            ]"
          >
            <a-input-password
              v-model="form.password_confirmation"
              autocomplete="new-password"
              placeholder="再次输入新密码"
            >
              <template #prefix><icon-lock /></template>
            </a-input-password>
          </a-form-item>
          <a-button
            html-type="submit"
            type="primary"
            long
            size="large"
            :loading="loading"
            :disabled="!hasResetToken"
          >
            更新密码 <icon-arrow-right />
          </a-button>
        </a-form>
        <div class="auth-switch">
          <router-link to="/login"><icon-arrow-left />返回登录</router-link>
        </div>
      </div>
    </section>
  </main>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { useRoute, useRouter } from 'vue-router';
  import defaultLogo from '@/assets/logo.png';
  import { request } from '../api/client';
  import { useSiteRuntime } from '../composables/use-site-runtime';
  import { validateStrongPassword } from '../utils/password-policy';

  const route = useRoute();
  const router = useRouter();
  const { siteConfig, siteName, loadSiteConfig } = useSiteRuntime();
  const token = typeof route.query.token === 'string' ? route.query.token : '';
  const form = reactive({
    email: typeof route.query.email === 'string' ? route.query.email : '',
    password: '',
    password_confirmation: '',
  });
  const loading = ref(false);
  const hasResetToken = computed(() => Boolean(token));
  onMounted(loadSiteConfig);

  const handleReset = async (): Promise<void> => {
    if (!token) return;
    if (form.password !== form.password_confirmation) {
      Message.warning('两次输入的密码不一致');
      return;
    }
    const passwordError = validateStrongPassword(form.password, [form.email]);
    if (passwordError) {
      Message.warning(passwordError);
      return;
    }
    loading.value = true;
    try {
      await request<{ reset: boolean }>({
        url: '/auth/reset-password',
        method: 'post',
        data: { ...form, token },
      });
      Message.success('密码已更新，请重新登录');
      await router.replace({ path: '/login', query: { email: form.email } });
    } catch {
      Message.error('重置链接无效或已过期');
    } finally {
      loading.value = false;
    }
  };
</script>

<style scoped lang="less">
  .reset-form-wrap {
    width: min(420px, 100%);
  }
  .token-alert {
    margin-bottom: 20px;
  }
  .auth-switch {
    display: flex;
    justify-content: center;
    margin-top: 20px;
    font-size: 13px;
  }
  .auth-switch a {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    color: var(--accent);
    text-decoration: none;
  }
</style>
