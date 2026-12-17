<template>
  <main class="login-page">
    <section class="login-brand">
      <div class="login-brand-content">
        <div class="login-mark">
          <img :src="siteConfig.logo_url || defaultLogo" :alt="siteName" />
        </div>
        <div class="login-brand-copy">
          <p>统一接口服务平台</p>
          <h1>{{ siteName }}</h1>
          <span>统一 API 交易与运营控制台</span>
        </div>
        <div class="login-status"><icon-safe />统一身份入口</div>
      </div>
    </section>
    <section class="login-panel">
      <div class="login-form-wrap">
        <header>
          <span>安全访问</span>
          <h2>登录控制台</h2>
          <p class="login-intro">使用您的平台账户安全登录</p>
        </header>
        <a-form
          :model="form"
          layout="vertical"
          size="large"
          @submit-success="handleLogin"
        >
          <a-form-item
            field="login"
            label="账号"
            :rules="[{ required: true, message: '请输入账号' }]"
          >
            <a-input
              v-model="form.login"
              autocomplete="username"
              placeholder="用户名 / 邮箱 / 手机号"
              ><template #prefix><icon-user /></template
            ></a-input>
          </a-form-item>
          <a-form-item
            field="password"
            label="密码"
            :rules="[{ required: true, message: '请输入密码' }]"
          >
            <a-input-password
              v-model="form.password"
              autocomplete="current-password"
              placeholder="请输入密码"
              ><template #prefix><icon-lock /></template
            ></a-input-password>
          </a-form-item>
          <div class="form-tools">
            <router-link to="/register">创建账户</router-link>
            <a-link @click="openForgotPassword">忘记密码</a-link>
          </div>
          <a-button
            html-type="submit"
            type="primary"
            long
            size="large"
            :loading="loading"
            >登录 <icon-arrow-right
          /></a-button>
        </a-form>
      </div>
    </section>
    <a-modal
      v-model:visible="forgotVisible"
      title="找回密码"
      :ok-loading="forgotLoading"
      ok-text="发送重置邮件"
      modal-class="forgot-modal"
      @ok="handleForgotPassword"
    >
      <a-form :model="forgotForm" layout="vertical">
        <a-form-item label="注册邮箱" required>
          <a-input
            v-model="forgotForm.email"
            autocomplete="email"
            placeholder="name@example.com"
          >
            <template #prefix><icon-email /></template>
          </a-input>
        </a-form-item>
      </a-form>
      <p class="reset-request-note">
        提交后请检查邮箱；无论账户是否存在，系统都会返回相同结果。
      </p>
    </a-modal>
  </main>
</template>

<script setup lang="ts">
  import { onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { useRoute, useRouter } from 'vue-router';
  import defaultLogo from '@/assets/logo.png';
  import { request } from '../api/client';
  import { useAuthStore } from '../store';
  import { useSiteRuntime } from '../composables/use-site-runtime';
  import { hasPermission } from '../utils/permissions';
  import { apiErrorMessage } from '../utils/admin-forms';

  const auth = useAuthStore();
  const { siteConfig, siteName, loadSiteConfig } = useSiteRuntime();
  const router = useRouter();
  const route = useRoute();
  const suggestedLogin =
    typeof route.query.email === 'string' ? route.query.email : '';
  const form = reactive({
    login: suggestedLogin,
    password: '',
  });
  const loading = ref(false);
  const forgotVisible = ref(false);
  const forgotLoading = ref(false);
  const forgotForm = reactive({ email: '' });
  onMounted(loadSiteConfig);
  const handleLogin = async () => {
    loading.value = true;
    try {
      await auth.login(form.login, form.password);
      const defaultPath = hasPermission(
        auth.user?.permissions || [],
        'admin.console.access'
      )
        ? '/admin/overview'
        : '/dashboard';
      await router.replace(
        typeof route.query.redirect === 'string'
          ? route.query.redirect
          : defaultPath
      );
    } catch (error) {
      Message.error(apiErrorMessage(error, '登录失败，请检查账号和密码'));
    } finally {
      loading.value = false;
    }
  };
  const openForgotPassword = (): void => {
    forgotForm.email = form.login.includes('@') ? form.login : '';
    forgotVisible.value = true;
  };
  const handleForgotPassword = async (): Promise<void> => {
    if (!forgotForm.email.trim()) {
      Message.warning('请输入注册邮箱');
      return;
    }
    forgotLoading.value = true;
    try {
      await request<{ accepted: boolean }>({
        url: '/auth/forgot-password',
        method: 'post',
        data: { email: forgotForm.email.trim() },
      });
      forgotVisible.value = false;
      Message.success('申请已受理，请检查邮箱');
    } catch {
      Message.error('申请提交失败，请稍后重试');
    } finally {
      forgotLoading.value = false;
    }
  };
</script>

<style scoped lang="less">
  .form-tools {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin: -6px 0 20px;
    font-size: 13px;
  }
  .form-tools a {
    color: var(--accent);
    text-decoration: none;
  }
  .reset-request-note {
    margin: 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
  }
  @media (max-width: 620px) {
    :global(.forgot-modal) {
      max-width: calc(100vw - 32px);
    }
  }
</style>
