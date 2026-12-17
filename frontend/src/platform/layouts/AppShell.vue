<template>
  <a-layout class="app-shell">
    <a-layout-sider
      v-if="!isMobile"
      class="app-sidebar"
      :width="224"
      :collapsed="collapsed"
      collapsible
      @collapse="collapsed = $event"
    >
      <div class="brand" :class="{ 'brand--collapsed': collapsed }">
        <img :src="siteConfig.logo_url || defaultLogo" :alt="siteName" />
        <div v-if="!collapsed"
          ><strong>{{ siteName }}</strong></div
        >
      </div>
      <a-menu
        :selected-keys="[activeMenuPath]"
        :collapsed="collapsed"
        @menu-item-click="navigate"
      >
        <template v-for="group in visibleGroups" :key="group.label">
          <div v-if="!collapsed" class="menu-label">{{ group.label }}</div>
          <a-menu-item
            v-for="item in group.items"
            :key="item.path"
            :title="item.label"
          >
            <component :is="item.icon" />
            <span v-if="!collapsed" class="menu-item-label">{{
              item.label
            }}</span>
          </a-menu-item>
        </template>
      </a-menu>
      <div v-if="!collapsed" class="sidebar-foot">
        <div class="sidebar-runtime">
          <span class="sidebar-status-dot" :class="sidebarStatusClass"></span>
          {{ sidebarStatusText }}
        </div>
        <a
          v-if="siteConfig.icp_number"
          class="sidebar-filing"
          href="https://beian.miit.gov.cn/"
          target="_blank"
          rel="noopener noreferrer"
        >
          {{ siteConfig.icp_number }}
        </a>
      </div>
    </a-layout-sider>

    <a-drawer
      v-model:visible="drawerVisible"
      class="mobile-drawer"
      :width="280"
      :footer="false"
      placement="left"
    >
      <template #title>{{ siteName }}</template>
      <a-menu
        :selected-keys="[activeMenuPath]"
        @menu-item-click="navigateMobile"
      >
        <template v-for="group in visibleGroups" :key="group.label">
          <div class="menu-label">{{ group.label }}</div>
          <a-menu-item v-for="item in group.items" :key="item.path"
            ><component :is="item.icon" />{{ item.label }}</a-menu-item
          >
        </template>
      </a-menu>
    </a-drawer>

    <a-layout class="app-main" :class="{ 'app-main--collapsed': collapsed }">
      <header class="topbar">
        <div class="topbar-title">
          <a-button
            v-if="isMobile"
            type="text"
            shape="circle"
            aria-label="打开导航"
            @click="drawerVisible = true"
            ><icon-menu
          /></a-button>
          <div
            ><span>{{ siteName }} 控制台</span
            ><h1>{{ route.meta.title }}</h1></div
          >
        </div>
        <div class="topbar-actions">
          <a-tooltip content="对接说明">
            <a-button
              type="text"
              shape="circle"
              aria-label="打开对接说明"
              @click="router.push('/developer-docs')"
            >
              <icon-book />
            </a-button>
          </a-tooltip>
          <a-popover trigger="click" position="br">
            <a-tooltip :content="`服务状态：${healthSummaryText}`">
              <a-button
                type="text"
                shape="circle"
                :aria-label="`服务状态：${healthSummaryText}`"
              >
                <icon-safe />
              </a-button>
            </a-tooltip>
            <template #content>
              <section class="service-status-panel" aria-label="服务状态详情">
                <header class="service-status-header">
                  <div>
                    <span>服务状态</span>
                    <strong>服务状态：{{ healthSummaryText }}</strong>
                  </div>
                  <a-tooltip content="刷新状态">
                    <a-button
                      type="text"
                      shape="circle"
                      size="mini"
                      aria-label="刷新服务状态"
                      :loading="healthLoading"
                      @click.stop="handleRefreshHealth"
                    >
                      <icon-refresh />
                    </a-button>
                  </a-tooltip>
                </header>
                <div class="service-status-row">
                  <span>数据库</span>
                  <a-tag size="small" :color="databaseStatus.color">
                    {{ databaseStatus.label }}
                  </a-tag>
                </div>
                <div class="service-status-row">
                  <span>Redis</span>
                  <a-tag size="small" :color="redisStatus.color">
                    {{ redisStatus.label }}
                  </a-tag>
                </div>
                <div class="service-status-row">
                  <span>任务调度</span>
                  <a-tag size="small" :color="schedulerStatus.color">
                    {{ schedulerStatus.label }}
                  </a-tag>
                </div>
                <div class="service-status-row">
                  <span>队列进程</span>
                  <a-tag size="small" :color="queueWorkerStatus.color">
                    {{ queueWorkerStatus.label }}
                  </a-tag>
                </div>
                <footer class="service-status-time">
                  最近检查：{{ healthCheckedAtText }}
                </footer>
              </section>
            </template>
          </a-popover>
          <a-dropdown trigger="click">
            <button
              class="user-trigger"
              type="button"
              aria-label="打开用户菜单"
              aria-haspopup="menu"
              ><a-avatar :size="30">{{
                auth.user?.username.slice(0, 1).toUpperCase()
              }}</a-avatar
              ><span>{{ auth.user?.username }}</span
              ><icon-down
            /></button>
            <template #content>
              <a-doption @click="goAccount('profile')"
                ><icon-user />个人中心</a-doption
              >
              <a-doption @click="goAccount('security')"
                ><icon-safe />安全设置</a-doption
              >
              <a-doption @click="goAccount('logs')"
                ><icon-file />日志记录</a-doption
              >
              <a-divider class="user-menu-divider" />
              <a-doption disabled
                >角色数量：{{ auth.user?.roles.length || 0 }}</a-doption
              >
              <a-doption @click="handleLogout"
                ><icon-export />退出登录</a-doption
              >
            </template>
          </a-dropdown>
        </div>
      </header>
      <a-layout-content class="page-content"
        ><router-view :key="route.fullPath"
      /></a-layout-content>
    </a-layout>
  </a-layout>
</template>

<script setup lang="ts">
  import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
  } from 'vue';
  import { useRoute, useRouter } from 'vue-router';
  import defaultLogo from '@/assets/logo.png';
  import { useAuthStore } from '../store';
  import { useSiteRuntime } from '../composables/use-site-runtime';
  import { hasAnyPermission, hasPermission } from '../utils/permissions';
  import { healthSummary, statusDisplay } from '../utils/runtime-status';

  interface MenuItem {
    label: string;
    path: string;
    icon: string;
    permission?: string;
    permissionsAny?: string[];
  }
  interface MenuGroup {
    label: string;
    items: MenuItem[];
    permission?: string;
  }

  const router = useRouter();
  const route = useRoute();
  const auth = useAuthStore();
  const {
    siteConfig,
    siteName,
    health,
    healthLoading,
    healthError,
    healthCheckedAt,
    loadSiteConfig,
    loadHealth,
  } = useSiteRuntime();
  const collapsed = ref(false);
  const drawerVisible = ref(false);
  const isMobile = ref(window.innerWidth < 900);
  const databaseStatus = computed(() =>
    statusDisplay(health.value?.database || 'unknown')
  );
  const redisStatus = computed(() =>
    statusDisplay(health.value?.redis || 'unknown')
  );
  const schedulerStatus = computed(() =>
    statusDisplay(health.value?.scheduler || 'unknown')
  );
  const queueWorkerStatus = computed(() =>
    statusDisplay(health.value?.queue_worker || 'unknown')
  );
  const healthSummaryText = computed(() =>
    healthLoading.value && !health.value
      ? '正在检查'
      : healthSummary(health.value, healthError.value)
  );
  const sidebarStatusText = computed(() => healthSummaryText.value);
  const sidebarStatusClass = computed(() => ({
    'sidebar-status-dot--healthy': healthSummaryText.value === '服务正常',
    'sidebar-status-dot--checking': healthSummaryText.value === '正在检查',
    'sidebar-status-dot--error': !['服务正常', '正在检查'].includes(
      healthSummaryText.value
    ),
  }));
  const healthCheckedAtText = computed(() =>
    healthCheckedAt.value
      ? healthCheckedAt.value.toLocaleString('zh-CN', { hour12: false })
      : '尚未检查'
  );

  const groups: MenuGroup[] = [
    {
      label: '总览',
      items: [{ label: '工作台', path: '/dashboard', icon: 'icon-dashboard' }],
    },
    {
      label: 'API 消费',
      items: [
        { label: '接口市场', path: '/market', icon: 'icon-apps' },
        { label: '我的套餐', path: '/my-packages', icon: 'icon-storage' },
        { label: '密钥管理', path: '/api-keys', icon: 'icon-lock' },
        { label: '对接说明', path: '/developer-docs', icon: 'icon-book' },
        { label: '财务订单', path: '/wallet', icon: 'icon-storage' },
        { label: '调用记录', path: '/calls', icon: 'icon-list' },
        { label: '推广中心', path: '/referral', icon: 'icon-share-alt' },
        { label: '账户中心', path: '/account', icon: 'icon-user' },
      ],
    },
    {
      label: '运营管理',
      permission: 'admin.console.access',
      items: [
        {
          label: '运营概览',
          path: '/admin/overview',
          icon: 'icon-dashboard',
          permission: 'api.call.log.view',
        },
        {
          label: '商品管理',
          path: '/admin/products',
          icon: 'icon-settings',
          permission: 'api.product.manage',
        },
        {
          label: '套餐管理',
          path: '/admin/packages',
          icon: 'icon-tool',
          permission: 'api.package.manage',
        },
        {
          label: '供应渠道',
          path: '/admin/providers',
          icon: 'icon-cloud',
          permission: 'api.provider.manage',
        },
        {
          label: '用户管理',
          path: '/admin/users',
          icon: 'icon-user-group',
          permissionsAny: ['user.manage', 'wallet.adjust'],
        },
        {
          label: '实名审核',
          path: '/admin/identity-verifications',
          icon: 'icon-safe',
          permission: 'user.manage',
        },
        {
          label: '调用监控',
          path: '/admin/calls',
          icon: 'icon-eye',
          permission: 'api.call.log.view',
        },
        {
          label: '财务结算',
          path: '/admin/finance',
          icon: 'icon-file',
          permission: 'commission.settle',
        },
        {
          label: '权限管理',
          path: '/admin/access',
          icon: 'icon-user-group',
          permissionsAny: ['access.role.manage', 'access.permission.manage'],
        },
        {
          label: '详情归档',
          path: '/admin/archive',
          icon: 'icon-storage',
          permission: 'system.settings',
        },
        {
          label: '系统配置',
          path: '/admin/settings',
          icon: 'icon-settings',
          permission: 'system.settings',
        },
      ],
    },
  ];

  const visibleGroups = computed(() =>
    groups
      .filter((group) =>
        hasPermission(auth.user?.permissions || [], group.permission)
      )
      .map((group) => ({
        ...group,
        items: group.items.filter(
          (item) =>
            hasPermission(auth.user?.permissions || [], item.permission) &&
            hasAnyPermission(auth.user?.permissions || [], item.permissionsAny)
        ),
      }))
      .filter((group) => group.items.length)
  );

  const activeMenuPath = computed(() => {
    const { path } = route;
    const items = visibleGroups.value.flatMap((group) => group.items);
    return (
      items
        .filter(
          (item) => path === item.path || path.startsWith(`${item.path}/`)
        )
        .sort((a, b) => b.path.length - a.path.length)[0]?.path || path
    );
  });

  const ensureSelectedMenuVisible = (): void => {
    nextTick(() => {
      document
        .querySelector<HTMLElement>('.app-sidebar .arco-menu-selected')
        ?.scrollIntoView({ block: 'nearest' });
    });
  };

  const updateViewport = () => {
    isMobile.value = window.innerWidth < 900;
  };
  onMounted(() => {
    window.addEventListener('resize', updateViewport);
    ensureSelectedMenuVisible();
    loadSiteConfig();
    loadHealth();
  });
  onBeforeUnmount(() => window.removeEventListener('resize', updateViewport));
  watch(activeMenuPath, ensureSelectedMenuVisible);
  const navigate = (path: string) => router.push(path);
  const navigateMobile = (path: string) => {
    drawerVisible.value = false;
    router.push(path);
  };
  const goAccount = (tab: 'profile' | 'security' | 'logs') =>
    router.push({ path: '/account', query: { tab } });
  const handleRefreshHealth = (): void => {
    loadHealth();
  };
  const handleLogout = async () => {
    await auth.logout();
    await router.replace('/login');
  };
</script>
