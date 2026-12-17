<template>
  <section>
    <header class="page-header"
      ><div
        ><span class="page-kicker">数据生命周期</span><h2>详情归档</h2
        ><p>请求与响应正文按保留策略归档，调用主表继续保留计费事实。</p></div
      ><a-button :loading="loading" @click="load"
        ><icon-refresh />刷新</a-button
      ></header
    >
    <div class="metric-grid archive-metrics">
      <article class="metric-card"
        ><span>热数据</span
        ><strong>{{ data.hot_count.toLocaleString() }}</strong
        ><i></i
      ></article>
      <article class="metric-card"
        ><span>已归档</span
        ><strong>{{ data.archived_count.toLocaleString() }}</strong
        ><i></i
      ></article>
      <article class="metric-card"
        ><span>归档批次</span
        ><strong>{{ data.archive_batch_count.toLocaleString() }}</strong
        ><i></i
      ></article>
      <article class="metric-card"
        ><span>实际存储大小</span
        ><strong>{{ formatBytes(data.archived_bytes) }}</strong
        ><i></i
      ></article>
    </div>
    <div class="content-band"
      ><header class="band-header"><h3>归档状态</h3></header>
      <a-descriptions :column="2" bordered>
        <a-descriptions-item label="最早热数据">{{
          data.oldest_hot_at || '无'
        }}</a-descriptions-item>
        <a-descriptions-item label="最近归档时间">{{
          data.latest_archive_at || '尚未执行'
        }}</a-descriptions-item>
        <a-descriptions-item label="当前写入磁盘">{{
          data.disk
        }}</a-descriptions-item>
        <a-descriptions-item label="最近文件磁盘">{{
          data.latest_archive_disk || '无'
        }}</a-descriptions-item>
        <a-descriptions-item label="最近文件">{{
          data.latest_archive_path || '无'
        }}</a-descriptions-item>
        <a-descriptions-item label="压缩前大小">{{
          formatBytes(data.archived_original_bytes)
        }}</a-descriptions-item>
        <a-descriptions-item label="压缩节省比例">{{
          compressionSaving
        }}</a-descriptions-item>
        <a-descriptions-item label="热数据保留策略"
          >{{ data.retention_days }} 天</a-descriptions-item
        >
      </a-descriptions>
      <a-alert
        v-if="data.unmeasured_batch_count > 0"
        type="info"
        class="archive-alert"
        >有
        {{ data.unmeasured_batch_count.toLocaleString() }}
        个历史归档批次缺少实际存储大小，已归档数量不受影响；新批次会自动记录。</a-alert
      >
      <a-alert
        v-if="data.latest_archive_path && !data.latest_archive_exists"
        type="warning"
        class="archive-alert"
        >最近归档文件在记录磁盘中不可见，请检查对象存储配置或存储挂载。</a-alert
      >
    </div>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { request } from '../api/client';

  interface ArchiveStatus {
    hot_count: number;
    archived_count: number;
    archived_bytes: number;
    archived_original_bytes: number;
    archive_batch_count: number;
    unmeasured_batch_count: number;
    oldest_hot_at: string | null;
    latest_archive_at: string | null;
    latest_archive_path: string | null;
    latest_archive_disk: string | null;
    latest_archive_exists: boolean;
    retention_days: number;
    disk: string;
  }
  const data = reactive<ArchiveStatus>({
    hot_count: 0,
    archived_count: 0,
    archived_bytes: 0,
    archived_original_bytes: 0,
    archive_batch_count: 0,
    unmeasured_batch_count: 0,
    oldest_hot_at: null,
    latest_archive_at: null,
    latest_archive_path: null,
    latest_archive_disk: null,
    latest_archive_exists: true,
    retention_days: 30,
    disk: 'local',
  });
  const loading = ref(false);
  const load = async () => {
    loading.value = true;
    try {
      Object.assign(
        data,
        await request<ArchiveStatus>({ url: '/admin/v1/archive/status' })
      );
    } catch {
      Message.error('归档状态加载失败');
    } finally {
      loading.value = false;
    }
  };
  const formatBytes = (value: number) => {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let normalized = Math.max(Number(value) || 0, 0);
    let unit = 0;
    while (normalized >= 1024 && unit < units.length - 1) {
      normalized /= 1024;
      unit += 1;
    }
    return `${unit === 0 ? normalized.toFixed(0) : normalized.toFixed(1)} ${
      units[unit]
    }`;
  };
  const compressionSaving = computed(() => {
    if (data.archived_original_bytes <= 0) return '暂无数据';
    const saving = Math.max(
      0,
      1 - data.archived_bytes / data.archived_original_bytes
    );
    return `${(saving * 100).toFixed(1)}%`;
  });
  onMounted(load);
</script>

<style scoped lang="less">
  .archive-metrics {
    grid-template-columns: repeat(4, 1fr);
  }
  .archive-alert {
    margin-top: 16px;
  }
</style>
