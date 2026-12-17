import { computed, ref } from 'vue';
import { createPinia, defineStore } from 'pinia';
import { request } from '../api/client';
import type { UserInfo } from '../types';

export const pinia = createPinia();

export const useAuthStore = defineStore('auth', () => {
  const user = ref<UserInfo | null>(null);
  const isRestoring = ref(false);
  const restoreAttempted = ref(false);
  const isAuthenticated = computed(() => Boolean(user.value));

  function acceptUser(value: UserInfo): void {
    user.value = value;
    restoreAttempted.value = true;
  }

  function clear(): void {
    user.value = null;
    restoreAttempted.value = true;
  }

  async function login(loginName: string, password: string): Promise<void> {
    const data = await request<{ user: UserInfo }>({
      url: '/auth/login',
      method: 'post',
      data: { login: loginName, password },
    });
    acceptUser(data.user);
  }

  async function restore(force = false): Promise<void> {
    if (user.value || isRestoring.value || (restoreAttempted.value && !force))
      return;
    restoreAttempted.value = true;
    isRestoring.value = true;
    try {
      const data = await request<{ user: UserInfo }>({ url: '/me' });
      acceptUser(data.user);
    } catch (error) {
      user.value = null;
      throw error;
    } finally {
      isRestoring.value = false;
    }
  }

  async function logout(): Promise<void> {
    try {
      await request({ url: '/auth/logout', method: 'post' });
    } finally {
      clear();
    }
  }

  return {
    user,
    isRestoring,
    restoreAttempted,
    isAuthenticated,
    acceptUser,
    clear,
    login,
    restore,
    logout,
  };
});
