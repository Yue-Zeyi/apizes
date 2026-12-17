<template>
  <section class="account-page">
    <header class="page-header">
      <div>
        <span class="page-kicker">账户中心</span>
        <h2>账户中心</h2>
        <p>集中管理个人资料、安全设置和账户日志。</p>
      </div>
      <a-button :loading="loading" @click="load"><icon-refresh />刷新</a-button>
    </header>

    <nav class="account-tabs" role="tablist" aria-label="账户中心导航">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        role="tab"
        :aria-selected="activeTab === tab.key"
        :class="{ active: activeTab === tab.key }"
        @click="selectTab(tab.key)"
      >
        <component :is="tab.icon" />{{ tab.label }}
      </button>
    </nav>

    <a-spin :loading="loading">
      <div
        v-if="activeTab === 'profile'"
        class="account-grid account-grid--profile"
      >
        <main class="account-main">
          <section class="content-band profile-panel">
            <div class="section-heading">
              <div><span class="section-index">01</span><h3>个人资料</h3></div>
              <a-tag :color="accountStatusColor(profile.status)">{{
                accountStatusLabel(profile.status)
              }}</a-tag>
            </div>
            <div class="identity-summary identity-summary--large">
              <a-avatar
                :size="76"
                :image-url="profile.avatar || undefined"
                :style="{ backgroundColor: '#0F62FE' }"
              >
                {{ profile.username.slice(0, 1).toUpperCase() }}
              </a-avatar>
              <div
                ><strong>{{ profile.username || '未设置用户名' }}</strong
                ><span>推广码：{{ profile.referral_code || '-' }}</span
                ><span
                  >注册时间：{{ formatDate(profile.created_at) }}</span
                ></div
              >
            </div>
            <div class="profile-facts">
              <div
                ><span>账户状态</span
                ><strong>{{ accountStatusLabel(profile.status) }}</strong></div
              >
              <div
                ><span>绑定邮箱</span
                ><strong>{{ profile.email || '未绑定' }}</strong></div
              >
              <div
                ><span>绑定手机号</span
                ><strong>{{ profile.phone || '未绑定' }}</strong></div
              >
              <div
                ><span>角色</span
                ><strong>{{
                  auth.user?.roles?.join('、') || '普通用户'
                }}</strong></div
              >
            </div>
            <div class="profile-hint"
              ><icon-info-circle /> 联系方式和密码请在“安全设置”中修改。</div
            >
          </section>
          <section class="content-band profile-next-panel">
            <div class="section-heading"
              ><div
                ><span class="section-index">02</span><h3>账户快捷入口</h3></div
              ></div
            >
            <div class="shortcut-grid">
              <button type="button" @click="selectTab('security')"
                ><span class="shortcut-icon"><icon-safe /></span
                ><span class="shortcut-copy"
                  ><strong>安全设置</strong
                  ><small>修改密码、绑定联系方式和提交实名资料</small></span
                ><icon-right class="shortcut-arrow"
              /></button>
              <button type="button" @click="selectTab('logs')"
                ><span class="shortcut-icon"><icon-file /></span
                ><span class="shortcut-copy"
                  ><strong>日志记录</strong
                  ><small>查看最近登录和账户操作历史</small></span
                ><icon-right class="shortcut-arrow"
              /></button>
            </div>
          </section>
        </main>
        <aside class="account-side">
          <section class="content-band account-overview-panel">
            <div class="section-heading"
              ><div
                ><span class="section-index">03</span><h3>账户概览</h3></div
              ></div
            >
            <dl class="overview-list">
              <div
                ><dt>登录用户名</dt><dd>{{ profile.username || '-' }}</dd></div
              >
              <div
                ><dt>实名认证</dt
                ><dd
                  ><a-tag :color="identityColor">{{ identityLabel }}</a-tag></dd
                ></div
              >
              <div
                ><dt>登录设备</dt><dd>{{ sessions.length }} 台</dd></div
              >
              <div
                ><dt>日志记录</dt><dd>{{ activities.length }} 条</dd></div
              >
            </dl>
          </section>
        </aside>
      </div>

      <div
        v-else-if="activeTab === 'security'"
        class="account-grid account-grid--security"
      >
        <main class="account-main">
          <section class="content-band security-panel">
            <div class="section-heading"
              ><div
                ><span class="section-index">01</span><h3>安全设置</h3></div
              ></div
            >
            <p class="section-copy"
              >定期修改密码并绑定可靠的联系方式，可以降低账户被盗风险。</p
            >
            <a-form :model="profileForm" layout="vertical" class="profile-form">
              <a-form-item field="email" label="绑定邮箱"
                ><a-input
                  v-model="profileForm.email"
                  placeholder="用于接收账户通知"
              /></a-form-item>
              <a-form-item field="phone" label="绑定手机号"
                ><a-input
                  v-model="profileForm.phone"
                  placeholder="中国大陆手机号"
              /></a-form-item>
            </a-form>
            <div class="form-actions"
              ><a-button
                type="primary"
                :loading="savingProfile"
                @click="saveProfile"
                ><icon-save />保存绑定信息</a-button
              ></div
            >
            <a-divider />
            <h4 class="subsection-title">修改登录密码</h4>
            <a-form
              :model="passwordForm"
              layout="vertical"
              class="password-form"
            >
              <a-form-item field="current_password" label="当前密码" required
                ><a-input-password v-model="passwordForm.current_password"
              /></a-form-item>
              <a-form-item field="password" label="新密码" required
                ><a-input-password
                  v-model="passwordForm.password"
                  placeholder="至少 12 位，包含大写字母、小写字母、数字和符号"
              /></a-form-item>
              <a-form-item
                field="password_confirmation"
                label="确认新密码"
                required
                ><a-input-password v-model="passwordForm.password_confirmation"
              /></a-form-item>
            </a-form>
            <a-button
              type="primary"
              :loading="savingPassword"
              @click="changePassword"
              ><icon-lock />修改密码</a-button
            >
          </section>
          <section class="content-band identity-panel">
            <div class="section-heading"
              ><div><span class="section-index">02</span><h3>实名认证</h3></div
              ><a-tag :color="identityColor">{{ identityLabel }}</a-tag></div
            >
            <a-alert
              v-if="identity?.status === 'rejected'"
              type="warning"
              class="identity-alert"
              >驳回原因：{{
                identity.reject_reason || '资料未通过审核，请重新提交。'
              }}</a-alert
            >
            <div
              v-if="identity && identity.status !== 'rejected'"
              class="identity-result"
            >
              <div
                ><span>证件号码</span
                ><strong>{{ identity.id_number_masked }}</strong></div
              ><div
                ><span>认证手机号</span
                ><strong>{{ identity.mobile_masked || '-' }}</strong></div
              ><div
                ><span>提交时间</span
                ><strong>{{ formatDate(identity.submitted_at) }}</strong></div
              >
            </div>
            <div
              v-if="!identity || identity.status === 'rejected'"
              class="identity-form-wrap"
            >
              <a-alert type="info"
                >请提交真实有效的身份信息。系统使用加密密文保存姓名和证件号，仅返回脱敏结果。</a-alert
              >
              <a-form
                :model="identityForm"
                layout="vertical"
                class="identity-form"
              >
                <a-form-item field="real_name" label="真实姓名" required
                  ><a-input
                    v-model="identityForm.real_name"
                    placeholder="请输入证件上的姓名"
                    maxlength="64"
                /></a-form-item>
                <a-form-item field="id_number" label="证件号码" required
                  ><a-input
                    v-model="identityForm.id_number"
                    placeholder="15 或 18 位居民身份证号码"
                    maxlength="18"
                /></a-form-item>
                <a-form-item field="mobile" label="手机号" required
                  ><a-input
                    v-model="identityForm.mobile"
                    placeholder="与实名认证信息一致的手机号"
                    maxlength="11"
                /></a-form-item>
              </a-form>
              <div class="form-actions"
                ><a-button
                  type="primary"
                  :loading="savingIdentity"
                  @click="submitIdentity"
                  ><icon-safe />提交认证</a-button
                ></div
              >
            </div>
            <div v-else class="identity-note"
              >资料已提交，审核完成后状态会在这里更新。</div
            >
          </section>
        </main>
        <aside class="account-side">
          <section class="content-band sessions-panel">
            <div class="section-heading"
              ><div><span class="section-index">03</span><h3>登录会话</h3></div
              ><a-space
                ><a-tag>{{ sessions.length }}</a-tag
                ><a-popconfirm
                  v-if="otherSessionsCount > 0"
                  content="确认退出当前设备以外的全部登录会话？"
                  :ok-button-props="{ status: 'danger' }"
                  @ok="revokeOtherSessions"
                  ><a-button size="mini" :loading="revokingOthers"
                    >退出其他设备</a-button
                  ></a-popconfirm
                ></a-space
              ></div
            >
            <a-list v-if="sessions.length" size="small"
              ><a-list-item v-for="session in sessions" :key="session.id"
                ><div class="session-row"
                  ><div
                    ><strong
                      >{{
                        session.device_name ||
                        (session.name === 'console' ? '控制台' : session.name)
                      }}
                      <a-tag
                        v-if="session.is_current"
                        color="green"
                        size="small"
                        >当前设备</a-tag
                      ></strong
                    ><span
                      >{{ session.type_name }} · 来源 IP
                      {{ session.ip_address || '未记录' }}</span
                    ><span
                      >最近活动
                      {{
                        formatDate(
                          session.last_activity_at ||
                            session.last_used_at ||
                            session.created_at
                        )
                      }}</span
                    ><span
                      >到期时间 {{ formatDate(session.expires_at) }}</span
                    ></div
                  ><a-popconfirm
                    v-if="!session.is_current"
                    content="确认撤销这个登录会话？"
                    :ok-button-props="{ status: 'danger' }"
                    @ok="revokeSession(session)"
                    ><a-button
                      type="text"
                      status="danger"
                      size="mini"
                      :loading="revokingSessionId === session.id"
                      >撤销</a-button
                    ></a-popconfirm
                  ></div
                ></a-list-item
              ></a-list
            >
            <a-empty v-else description="暂无会话记录" />
          </section>
        </aside>
      </div>

      <section v-else class="content-band activity-panel">
        <div class="section-heading"
          ><div><span class="section-index">01</span><h3>日志记录</h3></div
          ><span class="muted">最近 50 条登录与操作记录</span></div
        >
        <a-table
          :data="activities"
          :pagination="false"
          row-key="id"
          :scroll="{ x: 900 }"
        >
          <template #columns>
            <a-table-column title="时间" data-index="created_at" :width="190"
              ><template #cell="{ record }">{{
                formatDate(record.created_at)
              }}</template></a-table-column
            >
            <a-table-column title="动作" data-index="action" :width="250"
              ><template #cell="{ record }"
                ><div class="activity-action"
                  ><strong>{{ actionLabel(record.action) }}</strong></div
                ></template
              ></a-table-column
            >
            <a-table-column title="对象" :width="180"
              ><template #cell="{ record }"
                >{{ targetTypeLabel(record.target_type)
                }}{{
                  record.target_id ? ` #${record.target_id}` : ''
                }}</template
              ></a-table-column
            >
            <a-table-column
              title="来源 IP"
              data-index="ip_address"
              :width="170"
            />
            <a-table-column title="备注" data-index="remark" />
          </template>
          <template #empty><a-empty description="暂无操作记录" /></template>
        </a-table>
      </section>
    </a-spin>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import dayjs from 'dayjs';
  import { useRoute, useRouter } from 'vue-router';
  import { request } from '../api/client';
  import { useAuthStore } from '../store';
  import type {
    AccountActivity,
    AccountCenterData,
    AccountSession,
    IdentityVerification,
  } from '../types';
  import { apiErrorMessage } from '../utils/admin-forms';
  import { validateStrongPassword } from '../utils/password-policy';

  type AccountTab = 'profile' | 'security' | 'logs';
  const route = useRoute();
  const router = useRouter();
  const auth = useAuthStore();
  const loading = ref(false);
  const savingProfile = ref(false);
  const savingIdentity = ref(false);
  const savingPassword = ref(false);
  const revokingSessionId = ref<string | null>(null);
  const revokingOthers = ref(false);
  const profile = reactive({
    username: '',
    avatar: '',
    email: '',
    phone: '',
    status: '',
    referral_code: '',
    created_at: '',
  });
  const profileForm = reactive({ email: '', phone: '' });
  const identityForm = reactive({ real_name: '', id_number: '', mobile: '' });
  const passwordForm = reactive({
    current_password: '',
    password: '',
    password_confirmation: '',
  });
  const identity = ref<IdentityVerification | null>(null);
  const sessions = ref<AccountSession[]>([]);
  const activities = ref<AccountActivity[]>([]);
  const tabs: Array<{ key: AccountTab; label: string; icon: string }> = [
    { key: 'profile', label: '个人中心', icon: 'icon-user' },
    { key: 'security', label: '安全设置', icon: 'icon-safe' },
    { key: 'logs', label: '日志记录', icon: 'icon-file' },
  ];
  const activeTab = computed<AccountTab>(() => {
    const value = String(route.query.tab || 'profile') as AccountTab;
    return tabs.some((tab) => tab.key === value) ? value : 'profile';
  });
  const selectTab = (tab: AccountTab): void => {
    router.replace({ path: '/account', query: { tab } });
  };
  const otherSessionsCount = computed(
    () => sessions.value.filter((session) => !session.is_current).length
  );

  const identityLabels: Record<string, string> = {
    approved: '已认证',
    pending: '审核中',
    rejected: '已驳回',
  };
  const identityColors: Record<string, string> = {
    approved: 'green',
    pending: 'arcoblue',
    rejected: 'orange',
  };
  const accountStatusLabels: Record<string, string> = {
    active: '账户正常',
    frozen: '账户已冻结',
    closed: '账户已关闭',
  };
  const accountStatusColors: Record<string, string> = {
    active: 'green',
    frozen: 'orange',
    closed: 'red',
  };
  const accountStatusLabel = (status: string): string =>
    accountStatusLabels[status] || '账户状态未知';
  const accountStatusColor = (status: string): string =>
    accountStatusColors[status] || 'gray';
  const identityLabel = computed(
    () => identityLabels[identity.value?.status || ''] || '未认证'
  );
  const identityColor = computed(
    () => identityColors[identity.value?.status || ''] || 'gray'
  );
  const formatDate = (value: string | null | undefined): string =>
    value ? dayjs(value).format('YYYY-MM-DD HH:mm:ss') : '-';
  const actionLabels: Record<string, string> = {
    'auth.login.success': '登录成功',
    'auth.login.failed': '登录失败',
    'account.profile.update': '更新个人资料',
    'account.password.update': '修改登录密码',
    'account.identity.submit': '提交实名认证',
    'account.session.revoke': '撤销登录会话',
    'account.sessions.revoke_others': '退出其他设备',
    'account.security.session.revoke': '撤销登录会话',
    'account.identity.review': '审核实名申请',
    'user.update': '更新用户权限',
    'access.role.create': '创建角色',
    'access.role.update': '更新角色',
    'access.role.delete': '删除角色',
    'access.permission.create': '创建权限',
    'access.permission.update': '更新权限',
    'access.permission.delete': '删除权限',
  };
  const targetTypeLabels: Record<string, string> = {
    auth: '登录认证',
    user: '用户',
    identity_verification: '实名认证',
    personal_access_token: '登录会话',
    browser_session: '浏览器会话',
    role: '角色',
    permission: '权限',
  };
  const actionLabel = (action: string): string =>
    actionLabels[action] || '业务操作';
  const targetTypeLabel = (targetType: string): string =>
    targetTypeLabels[targetType] || '其他资源';

  const load = async (): Promise<void> => {
    loading.value = true;
    try {
      const data = await request<AccountCenterData>({ url: '/account' });
      Object.assign(profile, {
        username: data.profile.username,
        avatar: data.profile.avatar || '',
        email: data.profile.email || '',
        phone: data.profile.phone || '',
        status: data.profile.status,
        referral_code: data.profile.referral_code,
        created_at: data.profile.created_at || '',
      });
      Object.assign(profileForm, {
        email: data.profile.email || '',
        phone: data.profile.phone || '',
      });
      identity.value = data.identity;
      sessions.value = data.security.sessions;
      activities.value = data.security.activities;
    } catch {
      Message.error('账户信息加载失败');
    } finally {
      loading.value = false;
    }
  };
  const loadSecurity = async (): Promise<void> => {
    const data = await request<AccountCenterData['security']>({
      url: '/account/security',
    });
    sessions.value = data.sessions;
    activities.value = data.activities;
  };
  const saveProfile = async (): Promise<void> => {
    savingProfile.value = true;
    try {
      const data = await request<{ profile: AccountCenterData['profile'] }>({
        url: '/account/profile',
        method: 'put',
        data: {
          email: profileForm.email || null,
          phone: profileForm.phone || null,
        },
      });
      Object.assign(profile, {
        email: data.profile.email || '',
        phone: data.profile.phone || '',
      });
      if (auth.user)
        Object.assign(auth.user, {
          email: data.profile.email,
          phone: data.profile.phone,
        });
      Message.success('个人资料已保存');
    } catch {
      Message.error('资料保存失败，请检查邮箱或手机号格式');
    } finally {
      savingProfile.value = false;
    }
  };
  const submitIdentity = async (): Promise<void> => {
    if (
      !identityForm.real_name.trim() ||
      !identityForm.id_number.trim() ||
      !identityForm.mobile.trim()
    ) {
      Message.warning('请完整填写实名认证资料');
      return;
    }
    savingIdentity.value = true;
    try {
      const data = await request<{ identity: IdentityVerification }>({
        url: '/account/identity',
        method: 'post',
        data: identityForm,
      });
      identity.value = data.identity;
      Object.assign(identityForm, { real_name: '', id_number: '', mobile: '' });
      Message.success('认证资料已提交，等待审核');
    } catch {
      Message.error('实名认证提交失败，请检查资料');
    } finally {
      savingIdentity.value = false;
    }
  };
  const changePassword = async (): Promise<void> => {
    if (passwordForm.password !== passwordForm.password_confirmation) {
      Message.warning('两次输入的新密码不一致');
      return;
    }
    const passwordError = validateStrongPassword(passwordForm.password, [
      profile.username,
      profile.email,
      profile.phone,
    ]);
    if (passwordError) {
      Message.warning(passwordError);
      return;
    }
    savingPassword.value = true;
    try {
      await request({
        url: '/account/password',
        method: 'put',
        data: passwordForm,
      });
      Message.success('密码已修改，请重新登录');
      auth.clear();
      await router.replace('/login');
    } catch {
      Message.error('密码修改失败，请检查当前密码');
    } finally {
      savingPassword.value = false;
    }
  };
  const revokeSession = async (session: AccountSession): Promise<void> => {
    revokingSessionId.value = session.id;
    try {
      await request({
        url: `/account/sessions/${session.id}`,
        method: 'delete',
      });
      Message.success('登录会话已撤销');
      await loadSecurity();
    } catch (error) {
      Message.error(apiErrorMessage(error, '会话撤销失败'));
    } finally {
      revokingSessionId.value = null;
    }
  };
  const revokeOtherSessions = async (): Promise<void> => {
    revokingOthers.value = true;
    try {
      await request({
        url: '/account/sessions/revoke-others',
        method: 'post',
      });
      Message.success('其他设备已全部退出');
      await loadSecurity();
    } catch (error) {
      Message.error(apiErrorMessage(error, '其他会话撤销失败'));
    } finally {
      revokingOthers.value = false;
    }
  };
  onMounted(load);
</script>

<style scoped lang="less">
  .account-tabs {
    display: flex;
    gap: 2px;
    margin-bottom: 16px;
    padding: 4px;
    background: var(--canvas);
    border: 1px solid var(--line);
    border-radius: 6px;
  }
  .account-tabs button {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    min-width: 132px;
    min-height: 38px;
    padding: 0 18px;
    color: var(--muted);
    background: transparent;
    border: 0;
    border-radius: 4px;
    cursor: pointer;
    font-size: 13px;
  }
  .account-tabs button:hover {
    color: var(--ink);
    background: var(--surface);
  }
  .account-tabs button.active {
    color: var(--accent);
    background: var(--surface);
    font-weight: 700;
  }
  .account-tabs button:focus-visible,
  .shortcut-grid button:focus-visible {
    outline: 2px solid var(--accent);
    outline-offset: 2px;
  }
  .account-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(320px, 0.65fr);
    gap: 16px;
    align-items: start;
  }
  .account-main,
  .account-side {
    display: grid;
    gap: 16px;
    min-width: 0;
  }
  .content-band {
    padding: 22px 24px;
  }
  .section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 20px;
  }
  .section-heading > div {
    display: flex;
    align-items: center;
    gap: 10px;
  }
  .section-heading h3 {
    margin: 0;
    font-size: 16px;
  }
  .section-index {
    color: var(--accent);
    font-family: 'IBM Plex Mono', monospace;
    font-size: 11px;
    font-weight: 700;
  }
  .identity-summary {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 22px;
    padding-bottom: 18px;
    border-bottom: 1px solid var(--line);
  }
  .identity-summary strong,
  .identity-summary span {
    display: block;
  }
  .identity-summary span,
  .section-copy,
  .muted,
  .identity-note {
    color: var(--muted);
    font-size: 12px;
  }
  .identity-summary span {
    margin-top: 4px;
  }
  .identity-summary--large {
    align-items: flex-start;
    margin-bottom: 26px;
  }
  .identity-summary--large > div {
    padding-top: 5px;
  }
  .identity-summary--large strong {
    font-size: 18px;
  }
  .profile-facts {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1px;
    margin-top: 4px;
    background: var(--line);
    border: 1px solid var(--line);
  }
  .profile-facts div {
    min-width: 0;
    padding: 15px;
    background: var(--surface);
  }
  .profile-facts span,
  .profile-facts strong {
    display: block;
  }
  .profile-facts span {
    color: var(--muted);
    font-size: 11px;
  }
  .profile-facts strong {
    margin-top: 6px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .profile-hint {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 18px;
    color: var(--muted);
    font-size: 12px;
  }
  .shortcut-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
  }
  .shortcut-grid button {
    display: grid;
    grid-template-columns: 28px minmax(0, 1fr) 16px;
    gap: 10px;
    align-items: start;
    min-height: 72px;
    padding: 12px 14px;
    color: var(--accent);
    text-align: left;
    background: var(--canvas);
    border: 1px solid var(--line);
    border-radius: 4px;
    cursor: pointer;
  }
  .shortcut-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    grid-column: 1;
    grid-row: 1 / 3;
    width: 28px;
    height: 28px;
    color: var(--accent);
    background: var(--brand-blue-soft);
    border-radius: 6px;
  }
  .shortcut-copy {
    display: flex;
    min-width: 0;
    flex-direction: column;
    grid-column: 2;
    grid-row: 1 / 3;
    gap: 4px;
  }
  .shortcut-grid button:hover {
    background: var(--brand-blue-soft);
    border-color: var(--accent-bright);
  }
  .shortcut-grid strong,
  .shortcut-grid small {
    display: block;
  }
  .shortcut-grid strong {
    overflow: hidden;
    color: var(--ink);
    font-size: 13px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .shortcut-grid small {
    color: var(--muted);
    font-size: 11px;
    line-height: 1.5;
  }
  .shortcut-arrow {
    align-self: center;
    grid-column: 3;
    grid-row: 1 / 3;
    justify-self: end;
    color: var(--muted);
  }
  .overview-list {
    margin: 0;
  }
  .overview-list div {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 0;
    border-bottom: 1px solid var(--line);
  }
  .overview-list div:last-child {
    border-bottom: 0;
  }
  .overview-list dt {
    color: var(--muted);
    font-size: 12px;
  }
  .overview-list dd {
    margin: 0;
    overflow: hidden;
    font-size: 13px;
    font-weight: 600;
    text-align: right;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .profile-form,
  .identity-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 16px;
  }
  .profile-form .arco-form-item:first-child {
    grid-column: 1 / -1;
  }
  .security-panel .profile-form .arco-form-item:first-child {
    grid-column: auto;
  }
  .password-form {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0 16px;
  }
  .subsection-title {
    margin: 0 0 15px;
    font-size: 14px;
  }
  .form-actions {
    display: flex;
    justify-content: flex-end;
    margin-top: 4px;
  }
  .identity-alert {
    margin-bottom: 16px;
  }
  .identity-result {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 1px;
    margin-bottom: 20px;
    background: var(--line);
    border: 1px solid var(--line);
  }
  .identity-result div {
    padding: 14px;
    background: var(--surface);
  }
  .identity-result span,
  .identity-result strong {
    display: block;
  }
  .identity-result span {
    color: var(--muted);
    font-size: 11px;
  }
  .identity-result strong {
    margin-top: 6px;
    font-size: 13px;
  }
  .identity-form-wrap .arco-alert {
    margin-bottom: 18px;
  }
  .identity-note {
    padding: 14px;
    background: var(--canvas);
    border: 1px solid var(--line);
  }
  .security-panel .section-copy {
    margin: -6px 0 18px;
    line-height: 1.7;
  }
  .sessions-panel .arco-list {
    margin: 0 -8px;
  }
  .session-row {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    width: 100%;
  }
  .session-row > div {
    min-width: 0;
  }
  .session-row strong,
  .session-row span {
    display: block;
  }
  .session-row strong .arco-tag {
    margin-left: 6px;
  }
  .session-row span {
    color: var(--muted);
    font-size: 11px;
  }
  .activity-panel {
    margin-top: 16px;
  }
  .activity-action strong,
  .activity-action span {
    display: block;
  }
  .activity-action span {
    margin-top: 2px;
    color: var(--muted);
    font-size: 10px;
  }
  @media (max-width: 1200px) {
    .account-grid {
      grid-template-columns: 1fr;
    }
  }
  @media (max-width: 680px) {
    .account-tabs button {
      flex: 1;
      min-width: 0;
      padding: 0 10px;
      justify-content: center;
    }
    .profile-form,
    .password-form,
    .identity-form,
    .identity-result,
    .profile-facts,
    .shortcut-grid {
      grid-template-columns: 1fr;
    }
    .profile-form .arco-form-item:first-child {
      grid-column: auto;
    }
  }
</style>
