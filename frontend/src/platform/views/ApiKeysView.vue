<template>
  <section>
    <header class="page-header">
      <div>
        <span class="page-kicker">密钥管理</span>
        <h2>密钥管理</h2>
        <p>密钥仅在创建后显示一次，平台只保存 SHA-256 哈希。</p>
      </div>
      <a-space>
        <a-button @click="router.push('/developer-docs')">
          <icon-book />对接说明
        </a-button>
        <a-button :loading="loading" @click="load">
          <icon-refresh />刷新
        </a-button>
        <a-button type="primary" @click="openCreate">
          <icon-plus />创建密钥
        </a-button>
      </a-space>
    </header>

    <div class="content-band">
      <a-table
        :loading="loading"
        :data="keys"
        :pagination="false"
        :scroll="{ x: 1240 }"
        row-key="id"
      >
        <template #columns>
          <a-table-column title="名称" :width="170">
            <template #cell="{ record }">
              <div class="key-name">
                <strong>{{ record.name }}</strong>
                <span class="mono">{{ record.key_prefix }}••••••</span>
              </div>
            </template>
          </a-table-column>
          <a-table-column title="商品范围" :width="250">
            <template #cell="{ record }">
              <a-space v-if="record.scope?.length" wrap :size="4">
                <a-tag
                  v-for="code in record.scope"
                  :key="code"
                  color="arcoblue"
                >
                  {{ productName(code) }}
                </a-tag>
              </a-space>
              <span v-else class="muted">全部商品</span>
            </template>
          </a-table-column>
          <a-table-column title="到期时间" :width="175">
            <template #cell="{ record }">
              <span
                v-if="record.expires_at"
                :class="{ 'expiry--past': isPast(record.expires_at) }"
              >
                {{ formatDate(record.expires_at) }}
              </span>
              <span v-else class="muted">永不过期</span>
            </template>
          </a-table-column>
          <a-table-column title="调用次数" :width="105" align="right">
            <template #cell="{ record }">
              <strong class="call-count">{{ record.calls_count }}</strong>
            </template>
          </a-table-column>
          <a-table-column title="最近使用" :width="175">
            <template #cell="{ record }">
              {{
                record.last_used_at
                  ? formatDate(record.last_used_at)
                  : '从未使用'
              }}
            </template>
          </a-table-column>
          <a-table-column title="状态" :width="110">
            <template #cell="{ record }">
              <a-tag :color="statusColor(record.status)">
                {{ statusLabel(record.status) }}
              </a-tag>
            </template>
          </a-table-column>
          <a-table-column title="操作" :width="270" fixed="right">
            <template #cell="{ record }">
              <div class="key-actions">
                <a-switch
                  :model-value="record.status === 'active'"
                  :disabled="record.status === 'revoked'"
                  :loading="statusLoadingId === record.id"
                  checked-text="启用"
                  unchecked-text="停用"
                  @change="toggleStatus(record, $event)"
                />
                <a-button
                  type="text"
                  :disabled="record.status === 'revoked'"
                  @click="openEdit(record)"
                >
                  <icon-edit />编辑
                </a-button>
                <a-popconfirm
                  content="撤销后无法恢复，确认继续？"
                  :ok-button-props="{ status: 'danger' }"
                  @ok="revoke(record)"
                >
                  <a-button
                    type="text"
                    status="danger"
                    :disabled="record.status === 'revoked'"
                  >
                    <icon-delete />撤销
                  </a-button>
                </a-popconfirm>
              </div>
            </template>
          </a-table-column>
        </template>
        <template #empty>
          <div class="empty-wrap"><a-empty description="尚未创建密钥" /></div>
        </template>
      </a-table>
    </div>

    <a-modal
      v-model:visible="createVisible"
      title="创建密钥"
      :footer="false"
      unmount-on-close
    >
      <a-form :model="createForm" layout="vertical">
        <a-form-item label="名称" required>
          <a-input
            v-model="createForm.name"
            maxlength="128"
            placeholder="例如：生产环境"
          />
        </a-form-item>
        <a-form-item label="商品范围">
          <a-select
            v-model="createForm.scope"
            multiple
            allow-clear
            :max-tag-count="3"
            placeholder="全部商品"
          >
            <a-option
              v-for="product in products"
              :key="product.key"
              :value="product.key"
            >
              {{ product.name }} · {{ product.version }}
            </a-option>
          </a-select>
        </a-form-item>
        <a-form-item label="到期时间">
          <a-date-picker
            v-model="createForm.expires_at"
            show-time
            allow-clear
            value-format="YYYY-MM-DD HH:mm:ss"
            class="date-control"
          />
        </a-form-item>
      </a-form>
      <div class="modal-actions">
        <a-button @click="createVisible = false">取消</a-button>
        <a-button type="primary" :loading="creating" @click="createKey">
          <icon-plus />创建密钥
        </a-button>
      </div>
    </a-modal>

    <a-modal
      v-model:visible="editVisible"
      title="编辑密钥"
      :footer="false"
      unmount-on-close
    >
      <a-form :model="editForm" layout="vertical">
        <a-form-item label="名称" required>
          <a-input v-model="editForm.name" maxlength="128" />
        </a-form-item>
        <a-form-item label="商品范围">
          <a-select
            v-model="editForm.scope"
            multiple
            allow-clear
            :max-tag-count="3"
            placeholder="全部商品"
          >
            <a-option
              v-for="product in products"
              :key="product.key"
              :value="product.key"
            >
              {{ product.name }} · {{ product.version }}
            </a-option>
          </a-select>
        </a-form-item>
        <a-form-item label="到期时间">
          <a-date-picker
            v-model="editForm.expires_at"
            show-time
            allow-clear
            value-format="YYYY-MM-DD HH:mm:ss"
            class="date-control"
          />
        </a-form-item>
        <a-form-item label="状态" required>
          <a-radio-group v-model="editForm.status" type="button">
            <a-radio value="active">启用</a-radio>
            <a-radio value="disabled">停用</a-radio>
          </a-radio-group>
        </a-form-item>
      </a-form>
      <div class="modal-actions">
        <a-button @click="editVisible = false">取消</a-button>
        <a-button type="primary" :loading="saving" @click="saveKey">
          <icon-save />保存变更
        </a-button>
      </div>
    </a-modal>

    <a-modal
      v-model:visible="secretVisible"
      title="密钥已创建"
      :footer="false"
      unmount-on-close
      @close="clearSecret"
    >
      <a-alert type="warning">关闭后将无法再次查看完整密钥。</a-alert>
      <div class="secret-box">
        <code>{{ plaintext }}</code>
        <a-button type="primary" @click="copySecret">
          <icon-copy />复制
        </a-button>
      </div>
    </a-modal>
  </section>
</template>

<script setup lang="ts">
  import { onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import dayjs from 'dayjs';
  import { useRouter } from 'vue-router';
  import { request } from '../api/client';

  type KeyStatus = 'active' | 'disabled' | 'revoked';

  interface KeyRow {
    id: number;
    name: string;
    key_prefix: string;
    scope: string[] | null;
    expires_at: string | null;
    last_used_at: string | null;
    status: KeyStatus;
    calls_count: number;
    created_at: string;
    updated_at: string;
  }

  interface ProductOption {
    key: string;
    code: string;
    name: string;
    version: string;
    endpoint: string;
  }

  interface ApiKeyIndexResponse {
    keys: KeyRow[];
    products: ProductOption[];
  }

  interface KeyForm {
    name: string;
    scope: string[];
    expires_at?: string;
  }

  interface EditKeyForm extends KeyForm {
    status: 'active' | 'disabled';
  }

  const router = useRouter();
  const keys = ref<KeyRow[]>([]);
  const products = ref<ProductOption[]>([]);
  const loading = ref(false);
  const creating = ref(false);
  const saving = ref(false);
  const statusLoadingId = ref<number | null>(null);
  const createVisible = ref(false);
  const editVisible = ref(false);
  const secretVisible = ref(false);
  const editingKey = ref<KeyRow | null>(null);
  const editingOriginal = ref<EditKeyForm | null>(null);
  const plaintext = ref('');
  const createForm = reactive<KeyForm>({ name: '', scope: [] });
  const editForm = reactive<EditKeyForm>({
    name: '',
    scope: [],
    status: 'active',
  });

  const statusLabel = (status: KeyStatus): string =>
    ({ active: '已启用', disabled: '已停用', revoked: '已撤销' }[status]);
  const statusColor = (status: KeyStatus): string =>
    ({ active: 'green', disabled: 'orange', revoked: 'red' }[status]);
  const formatDate = (value: string): string =>
    dayjs(value).format('YYYY-MM-DD HH:mm');
  const isPast = (value: string): boolean => dayjs(value).isBefore(dayjs());
  const productName = (code: string): string =>
    products.value.find((product) => product.code === code)?.name || code;

  const load = async (): Promise<void> => {
    loading.value = true;
    try {
      const data = await request<ApiKeyIndexResponse>({
        url: '/console/v1/api-keys',
      });
      keys.value = data.keys;
      products.value = data.products;
    } catch {
      Message.error('密钥加载失败');
    } finally {
      loading.value = false;
    }
  };

  const openCreate = (): void => {
    Object.assign(createForm, { name: '', scope: [], expires_at: undefined });
    createVisible.value = true;
  };

  const createKey = async (): Promise<void> => {
    if (!createForm.name.trim()) {
      Message.warning('请输入密钥名称');
      return;
    }
    creating.value = true;
    try {
      const data = await request<{ plaintext: string; key: KeyRow }>({
        url: '/console/v1/api-keys',
        method: 'post',
        data: {
          name: createForm.name.trim(),
          scope: createForm.scope.length ? createForm.scope : null,
          expires_at: createForm.expires_at || null,
        },
      });
      plaintext.value = data.plaintext;
      createVisible.value = false;
      secretVisible.value = true;
      await load();
    } catch {
      Message.error('密钥创建失败');
    } finally {
      creating.value = false;
    }
  };

  const openEdit = (apiKey: KeyRow): void => {
    if (apiKey.status === 'revoked') return;
    editingKey.value = apiKey;
    const formValue: EditKeyForm = {
      name: apiKey.name,
      scope: apiKey.scope ? [...apiKey.scope] : [],
      expires_at: apiKey.expires_at
        ? dayjs(apiKey.expires_at).format('YYYY-MM-DD HH:mm:ss')
        : undefined,
      status: apiKey.status,
    };
    Object.assign(editForm, formValue);
    editingOriginal.value = { ...formValue, scope: [...formValue.scope] };
    editVisible.value = true;
  };

  const saveKey = async (): Promise<void> => {
    if (!editingKey.value || !editForm.name.trim()) {
      Message.warning('请输入密钥名称');
      return;
    }
    const original = editingOriginal.value;
    const payload: Record<string, unknown> = {};
    const name = editForm.name.trim();
    if (!original || name !== original.name) payload.name = name;
    if (!original || editForm.expires_at !== original.expires_at)
      payload.expires_at = editForm.expires_at || null;
    if (
      !original ||
      JSON.stringify(editForm.scope) !== JSON.stringify(original.scope)
    )
      payload.scope = editForm.scope.length ? editForm.scope : null;
    if (!original || editForm.status !== original.status)
      payload.status = editForm.status;
    if (!Object.keys(payload).length) {
      editVisible.value = false;
      return;
    }

    saving.value = true;
    try {
      const updated = await request<KeyRow>({
        url: `/console/v1/api-keys/${editingKey.value.id}`,
        method: 'put',
        data: payload,
      });
      const row = keys.value.find((apiKey) => apiKey.id === updated.id);
      if (row) Object.assign(row, updated);
      editVisible.value = false;
      Message.success('密钥已更新');
    } catch {
      Message.error('密钥更新失败');
    } finally {
      saving.value = false;
    }
  };

  const toggleStatus = async (
    apiKey: KeyRow,
    value: string | number | boolean
  ): Promise<void> => {
    if (apiKey.status === 'revoked') return;
    statusLoadingId.value = apiKey.id;
    try {
      const updated = await request<KeyRow>({
        url: `/console/v1/api-keys/${apiKey.id}`,
        method: 'put',
        data: { status: value ? 'active' : 'disabled' },
      });
      Object.assign(apiKey, updated);
      Message.success(
        updated.status === 'active' ? '密钥已启用' : '密钥已停用'
      );
    } catch {
      Message.error('密钥状态更新失败');
    } finally {
      statusLoadingId.value = null;
    }
  };

  const revoke = async (apiKey: KeyRow): Promise<void> => {
    try {
      const revoked = await request<KeyRow>({
        url: `/console/v1/api-keys/${apiKey.id}`,
        method: 'delete',
      });
      Object.assign(apiKey, revoked);
      Message.success('密钥已撤销');
    } catch {
      Message.error('密钥撤销失败');
    }
  };

  const copySecret = async (): Promise<void> => {
    try {
      await navigator.clipboard.writeText(plaintext.value);
      Message.success('已复制');
    } catch {
      Message.error('复制失败，请手动复制');
    }
  };
  const clearSecret = (): void => {
    plaintext.value = '';
  };

  onMounted(load);
</script>

<style scoped lang="less">
  .key-name strong,
  .key-name span {
    display: block;
  }
  .key-name span {
    margin-top: 4px;
    color: var(--color-text-3);
    font-size: 11px;
  }
  .muted {
    color: var(--color-text-3);
  }
  .expiry--past {
    color: rgb(var(--danger-6));
  }
  .call-count {
    font-variant-numeric: tabular-nums;
  }
  .key-actions,
  .modal-actions,
  .secret-box {
    display: flex;
    align-items: center;
    gap: 8px;
  }
  .key-actions {
    min-width: 238px;
  }
  .date-control {
    width: 100%;
  }
  .modal-actions {
    justify-content: flex-end;
    padding-top: 16px;
    background: var(--color-bg-popup);
    border-top: 1px solid var(--color-border-2);
  }
  .secret-box {
    margin-top: 16px;
    padding: 12px;
    color: var(--color-text-1);
    background: var(--color-fill-1);
    border: 1px solid var(--color-border-2);
    border-radius: 4px;
  }
  .secret-box code {
    flex: 1;
    min-width: 0;
    overflow-wrap: anywhere;
  }
</style>
