<template>
  <section class="my-packages-page">
    <header class="page-header">
      <div>
        <span class="page-kicker">套餐额度</span>
        <h2>我的套餐</h2>
        <p>额度按到期时间优先扣减，过期未使用次数不退回余额。</p>
      </div>
      <a-button type="primary" @click="$router.push('/market')">
        <icon-plus />购买套餐
      </a-button>
    </header>

    <div class="content-band packages-table-band">
      <a-table
        :loading="loading"
        :data="packages"
        :pagination="false"
        :scroll="{ x: 900 }"
        row-key="id"
      >
        <template #columns>
          <a-table-column title="套餐">
            <template #cell="{ record }">
              <strong>{{ record.package_name_snapshot }}</strong>
              <div class="mono subtext">{{ record.entitlement_no }}</div>
            </template>
          </a-table-column>
          <a-table-column title="额度进度" :width="280">
            <template #cell="{ record }">
              <div class="progress-row">
                <a-progress
                  :percent="
                    record.total_units > 0
                      ? (record.consumed_units / record.total_units) * 100
                      : 0
                  "
                  :show-text="false"
                />
                <span class="subtext">
                  可用 {{ record.available_units.toLocaleString() }} / 共
                  {{ record.total_units.toLocaleString() }}
                </span>
              </div>
            </template>
          </a-table-column>
          <a-table-column title="预占" data-index="reserved_units" />
          <a-table-column title="已消耗" data-index="consumed_units" />
          <a-table-column title="到期时间" data-index="expires_at" />
          <a-table-column title="状态">
            <template #cell="{ record }">
              <a-tag :color="statusColor(record.status)">
                {{ statusLabel(record.status) }}
              </a-tag>
            </template>
          </a-table-column>
        </template>
        <template #empty>
          <div class="empty-wrap"><a-empty description="尚未购买套餐" /></div>
        </template>
      </a-table>
      <div v-if="total > pageSize" class="pagination-bar">
        <a-pagination
          :total="total"
          :current="currentPage"
          :page-size="pageSize"
          show-total
          @change="load"
        />
      </div>
    </div>
  </section>
</template>

<script setup lang="ts">
  import { onMounted, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { request } from '../api/client';
  import type { PageData, UserPackage } from '../types';
  import { statusColor, statusLabel } from '../utils/labels';

  const packages = ref<UserPackage[]>([]);
  const currentPage = ref(1);
  const pageSize = 20;
  const total = ref(0);
  const loading = ref(false);
  const load = async (nextPage = currentPage.value) => {
    loading.value = true;
    try {
      const result = await request<PageData<UserPackage>>({
        url: '/console/v1/user-packages',
        params: { page: nextPage, page_size: pageSize },
      });
      packages.value = result.data;
      total.value = result.total || result.data.length;
      currentPage.value = result.current_page || nextPage;
    } catch {
      Message.error('套餐加载失败');
    } finally {
      loading.value = false;
    }
  };
  onMounted(load);
</script>

<style scoped lang="less">
  .packages-table-band {
    min-height: 180px;
  }
  .subtext {
    color: var(--muted);
    font-size: 11px;
    margin-top: 4px;
  }
  .pagination-bar {
    display: flex;
    justify-content: flex-end;
    padding: 14px 16px 0;
  }
</style>
