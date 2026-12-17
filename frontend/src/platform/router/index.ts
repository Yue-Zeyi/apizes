import { createRouter, createWebHistory, RouteRecordRaw } from 'vue-router';
import { Message } from '@arco-design/web-vue';
import { pinia, useAuthStore } from '../store';
import { hasAnyPermission, hasPermission } from '../utils/permissions';

const routes: RouteRecordRaw[] = [
  {
    path: '/login',
    name: 'login',
    component: () => import('../views/LoginView.vue'),
    meta: { public: true },
  },
  {
    path: '/register',
    name: 'register',
    component: () => import('../views/RegisterView.vue'),
    meta: { public: true },
  },
  {
    path: '/reset-password',
    name: 'reset-password',
    component: () => import('../views/ResetPasswordView.vue'),
    meta: { public: true },
  },
  {
    path: '/',
    component: () => import('../layouts/AppShell.vue'),
    redirect: '/dashboard',
    children: [
      {
        path: 'dashboard',
        component: () => import('../views/DashboardView.vue'),
        meta: { title: '工作台' },
      },
      {
        path: 'market',
        component: () => import('../views/MarketView.vue'),
        meta: { title: '接口市场' },
      },
      {
        path: 'developer-docs',
        component: () => import('../views/DeveloperDocsView.vue'),
        meta: { title: '对接说明' },
      },
      {
        path: 'market/products/:id',
        component: () => import('../views/ProductDetailView.vue'),
        meta: { title: '商品详情' },
      },
      { path: 'products', redirect: '/market' },
      { path: 'packages', redirect: '/market' },
      {
        path: 'my-packages',
        component: () => import('../views/MyPackagesView.vue'),
        meta: { title: '我的套餐' },
      },
      {
        path: 'api-keys',
        component: () => import('../views/ApiKeysView.vue'),
        meta: { title: '密钥管理' },
      },
      {
        path: 'wallet',
        component: () => import('../views/WalletView.vue'),
        meta: { title: '财务订单' },
      },
      {
        path: 'calls',
        component: () => import('../views/CallsView.vue'),
        meta: { title: '调用记录' },
      },
      {
        path: 'referral',
        component: () => import('../views/ReferralView.vue'),
        meta: { title: '推广中心' },
      },
      {
        path: 'account',
        component: () => import('../views/AccountCenterView.vue'),
        meta: { title: '账户中心' },
      },
      {
        path: 'admin/overview',
        component: () => import('../views/AdminDashboardView.vue'),
        meta: {
          title: '运营概览',
          permission: 'api.call.log.view',
        },
      },
      {
        path: 'admin/products',
        component: () => import('../views/ProductManagementView.vue'),
        meta: {
          title: '商品管理',
          resource: 'products',
          permission: 'api.product.manage',
        },
      },
      {
        path: 'admin/products/new',
        component: () => import('../views/ProductEditorView.vue'),
        meta: {
          title: '新建 API 商品',
          permission: 'api.product.manage',
        },
      },
      {
        path: 'admin/products/:id/edit',
        component: () => import('../views/ProductEditorView.vue'),
        meta: {
          title: '编辑 API 商品',
          permission: 'api.product.manage',
        },
      },
      {
        path: 'admin/packages',
        component: () => import('../views/AdminResourceView.vue'),
        meta: {
          title: '套餐管理',
          resource: 'packages',
          permission: 'api.package.manage',
        },
      },
      {
        path: 'admin/providers',
        component: () => import('../views/ProviderManagementView.vue'),
        meta: {
          title: '供应渠道',
          resource: 'providers',
          permission: 'api.provider.manage',
        },
      },
      {
        path: 'admin/users',
        component: () => import('../views/UserManagementView.vue'),
        meta: {
          title: '用户管理',
          resource: 'users',
          permissionsAny: ['user.manage', 'wallet.adjust'],
        },
      },
      {
        path: 'admin/identity-verifications',
        component: () => import('../views/IdentityReviewView.vue'),
        meta: { title: '实名审核', permission: 'user.manage' },
      },
      {
        path: 'admin/calls',
        component: () => import('../views/AdminCallsView.vue'),
        meta: {
          title: '调用监控',
          resource: 'calls',
          permission: 'api.call.log.view',
        },
      },
      {
        path: 'admin/finance',
        component: () => import('../views/AdminResourceView.vue'),
        meta: {
          title: '财务结算',
          resource: 'payouts',
          permission: 'commission.settle',
        },
      },
      {
        path: 'admin/access',
        component: () => import('../views/AccessManagementView.vue'),
        meta: {
          title: '权限管理',
          permissionsAny: ['access.role.manage', 'access.permission.manage'],
        },
      },
      {
        path: 'admin/archive',
        component: () => import('../views/ArchiveManagementView.vue'),
        meta: {
          title: '详情归档',
          permission: 'system.settings',
        },
      },
      {
        path: 'admin/settings',
        component: () => import('../views/SystemSettingsView.vue'),
        meta: { title: '系统配置', permission: 'system.settings' },
      },
      {
        path: 'admin/settings/:section(basic|storage|payment|gateway|referral|mail)',
        component: () => import('../views/SystemSettingsView.vue'),
        meta: { title: '系统配置', permission: 'system.settings' },
      },
      {
        path: 'admin/settings/payment/:channel(alipay|wechat|common)',
        component: () => import('../views/SystemSettingsView.vue'),
        meta: { title: '支付渠道配置', permission: 'system.settings' },
      },
    ],
  },
  { path: '/:pathMatch(.*)*', redirect: '/dashboard' },
];

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior: () => ({ top: 0 }),
});

router.beforeEach(async (to) => {
  if (to.meta.public) return true;
  const auth = useAuthStore(pinia);
  try {
    await auth.restore();
  } catch {
    return { name: 'login', query: { redirect: to.fullPath } };
  }
  if (!auth.isAuthenticated)
    return { name: 'login', query: { redirect: to.fullPath } };
  const required =
    typeof to.meta.permission === 'string' ? to.meta.permission : undefined;
  const permissionsAny = Array.isArray(to.meta.permissionsAny)
    ? to.meta.permissionsAny.map(String)
    : undefined;
  if (
    !hasPermission(auth.user?.permissions || [], required) ||
    !hasAnyPermission(auth.user?.permissions || [], permissionsAny) ||
    (to.path.startsWith('/admin') &&
      !hasPermission(auth.user?.permissions || [], 'admin.console.access'))
  ) {
    Message.warning('没有访问该页面的权限');
    return '/dashboard';
  }
  return true;
});

export default router;
