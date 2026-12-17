<template>
  <section class="debug-console">
    <header class="debug-header">
      <div>
        <h3>在线调试</h3>
        <p>通过统一网关发送真实请求，响应和计费结果会写入调用记录。</p>
      </div>
      <a-tag color="orange"><icon-exclamation-circle />真实调用</a-tag>
    </header>

    <a-alert type="warning" class="billing-warning">
      本操作可能扣减套餐次数或账户余额。请勿提交与接口无关的敏感信息。
    </a-alert>

    <div class="debug-toolbar">
      <div class="key-selector">
        <label>调用密钥</label>
        <a-select
          v-model="selectedKeyId"
          placeholder="选择可用于当前商品的密钥"
          allow-clear
        >
          <a-option v-for="key in availableKeys" :key="key.id" :value="key.id">
            {{ key.name }} · {{ key.key_prefix }}••••
          </a-option>
        </a-select>
      </div>
      <a-button type="text" @click="router.push('/api-keys')">
        <icon-lock />管理密钥
      </a-button>
      <a-radio-group v-model="editorMode" type="button" class="editor-mode">
        <a-radio value="form"><icon-list />参数表单</a-radio>
        <a-radio value="json"><icon-code />JSON 模式</a-radio>
      </a-radio-group>
    </div>

    <div class="debug-workspace">
      <section class="request-pane">
        <header class="pane-heading">
          <div>
            <span>请求</span>
            <strong
              >{{ product.http_method || 'POST' }}
              {{ product.endpoint }}</strong
            >
          </div>
          <a-button size="mini" @click="resetPayload">填充示例</a-button>
        </header>

        <div v-if="editorMode === 'form'" class="schema-form">
          <template v-if="fields.length">
            <a-form-item
              v-for="field in fields"
              :key="field.name"
              :label="field.label"
              :required="field.required"
              :validate-status="fieldErrors[field.name] ? 'error' : undefined"
              :help="fieldErrors[field.name] || field.description"
            >
              <a-select
                v-if="field.control === 'enum'"
                :model-value="enumValue(field.name)"
                allow-clear
                @change="(value) => setFieldValue(field.name, value)"
              >
                <a-option
                  v-for="option in field.property.enum"
                  :key="String(option)"
                  :value="enumOptionValue(option)"
                >
                  {{ String(option) }}
                </a-option>
              </a-select>
              <a-switch
                v-else-if="field.control === 'boolean'"
                :model-value="Boolean(payload[field.name])"
                checked-text="是"
                unchecked-text="否"
                @change="(value) => setFieldValue(field.name, value)"
              />
              <a-input-number
                v-else-if="field.control === 'number'"
                :model-value="numberValue(field.name)"
                :precision="field.property.type === 'integer' ? 0 : undefined"
                @change="(value) => setFieldValue(field.name, value)"
              />
              <div v-else-if="field.control === 'json'" class="nested-json">
                <a-textarea
                  v-model="nestedJson[field.name]"
                  :auto-size="{ minRows: 4, maxRows: 10 }"
                  class="mono"
                  :placeholder="field.property.type === 'array' ? '[]' : '{}'"
                  @blur="applyNestedJson(field)"
                />
              </div>
              <a-textarea
                v-else
                :model-value="stringValue(field.name)"
                :auto-size="{ minRows: 1, maxRows: 5 }"
                :placeholder="field.property.description || field.name"
                @input="(value) => setFieldValue(field.name, value)"
              />
              <template #extra>
                <code>{{ field.name }}</code>
              </template>
            </a-form-item>
          </template>
          <a-empty v-else description="该接口没有定义请求参数，可直接发送" />
        </div>

        <JsonCodeEditor
          v-else
          v-model="payload"
          label="请求参数 JSON"
          :min-rows="16"
          :max-rows="26"
          @validity-change="handleJsonValidity"
        />

        <div class="send-bar">
          <div>
            <span v-if="!selectedKeyId">请先选择密钥</span>
            <span v-else-if="!jsonValid">{{ jsonError }}</span>
            <span v-else-if="Object.keys(fieldErrors).length"
              >请修正参数后再发送</span
            >
            <span v-else>请求将按商品计费规则结算</span>
          </div>
          <a-button
            type="primary"
            :loading="sending"
            :disabled="!selectedKeyId || !jsonValid"
            @click="sendRequest"
          >
            <icon-play-arrow />发送请求
          </a-button>
        </div>
      </section>

      <section class="response-pane">
        <header class="pane-heading">
          <div>
            <span>响应</span>
            <strong>{{ responseTitle }}</strong>
          </div>
          <a-button v-if="responseValue" size="mini" @click="copyResponse">
            <icon-copy />复制响应
          </a-button>
        </header>
        <dl v-if="lastResult" class="response-meta">
          <div
            ><dt>请求 ID</dt><dd>{{ lastResult.request_id }}</dd></div
          >
          <div
            ><dt>业务状态</dt
            ><dd>{{ resultCodeLabel(lastResult.result_code) }}</dd></div
          >
          <div
            ><dt>计费来源</dt
            ><dd>{{ billingSourceLabel(lastResult.billing_source) }}</dd></div
          >
          <div
            ><dt>本次费用</dt
            ><dd>{{ formatMoney(lastResult.selling_amount) }}</dd></div
          >
          <div
            ><dt>耗时</dt><dd>{{ lastResult.latency_ms ?? '-' }} ms</dd></div
          >
        </dl>
        <pre class="response-code"><code>{{ formattedResponse }}</code></pre>
      </section>
    </div>

    <section class="debug-lower">
      <a-tabs v-model:active-key="lowerTab" type="line">
        <a-tab-pane key="history" title="调试历史">
          <a-table
            :data="history"
            :loading="historyLoading"
            :pagination="false"
            row-key="request_id"
            size="small"
            :scroll="{ x: 850 }"
          >
            <template #columns>
              <a-table-column title="时间" :width="180">
                <template #cell="{ record }">{{
                  formatDate(record.created_at)
                }}</template>
              </a-table-column>
              <a-table-column
                title="请求 ID"
                data-index="request_id"
                :width="240"
              />
              <a-table-column title="结果" :width="140">
                <template #cell="{ record }">
                  <a-badge
                    :status="
                      record.status === 'success'
                        ? 'success'
                        : record.status === 'pending'
                        ? 'processing'
                        : 'danger'
                    "
                    :text="resultCodeLabel(record.result_code)"
                  />
                </template>
              </a-table-column>
              <a-table-column title="计费来源" :width="110">
                <template #cell="{ record }">{{
                  billingSourceLabel(record.billing_source)
                }}</template>
              </a-table-column>
              <a-table-column title="费用" :width="130">
                <template #cell="{ record }">{{
                  formatMoney(record.selling_amount)
                }}</template>
              </a-table-column>
              <a-table-column title="耗时" :width="100">
                <template #cell="{ record }"
                  >{{ record.latency_ms ?? '-' }} ms</template
                >
              </a-table-column>
            </template>
            <template #empty><a-empty description="暂无调试历史" /></template>
          </a-table>
        </a-tab-pane>
        <a-tab-pane key="samples" title="代码示例">
          <div class="sample-toolbar">
            <a-radio-group v-model="sampleLanguage" type="button">
              <a-radio value="curl">cURL</a-radio>
              <a-radio value="javascript">JavaScript</a-radio>
              <a-radio value="php">PHP</a-radio>
              <a-radio value="python">Python</a-radio>
            </a-radio-group>
            <a-button @click="copyCodeSample"><icon-copy />复制代码</a-button>
          </div>
          <pre class="sample-code"><code>{{ activeCodeSample }}</code></pre>
        </a-tab-pane>
      </a-tabs>
    </section>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref, watch } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import dayjs from 'dayjs';
  import { useRouter } from 'vue-router';
  import { request } from '../api/client';
  import type {
    ApiKeySummary,
    ApiProduct,
    DebugHistoryRow,
    DebugProductResult,
  } from '../types';
  import { apiErrorMessage } from '../utils/admin-forms';
  import { formatMoney } from '../utils/billing';
  import { billingSourceLabel, resultCodeLabel } from '../utils/labels';
  import {
    buildCodeSamples,
    buildDebugFields,
    buildDebugPayload,
    extractDebugResult,
    type CodeSamples,
    type DebugField,
    type DebugSchemaDocument,
    validateDebugPayload,
  } from '../utils/debug-console';
  import JsonCodeEditor from './JsonCodeEditor.vue';

  const props = defineProps<{ product: ApiProduct }>();
  const router = useRouter();
  const keys = ref<ApiKeySummary[]>([]);
  const selectedKeyId = ref<number>();
  const editorMode = ref<'form' | 'json'>('form');
  const lowerTab = ref<'history' | 'samples'>('history');
  const sampleLanguage = ref<keyof CodeSamples>('curl');
  const payload = ref<Record<string, unknown>>({});
  const nestedJson = reactive<Record<string, string>>({});
  const fieldErrors = reactive<Record<string, string>>({});
  const sending = ref(false);
  const historyLoading = ref(false);
  const jsonValid = ref(true);
  const jsonError = ref('');
  const lastResult = ref<DebugProductResult | null>(null);
  const responseValue = ref<unknown>(null);
  const history = ref<DebugHistoryRow[]>([]);

  const schema = computed(
    () => props.product.request_schema as DebugSchemaDocument | undefined
  );
  const fields = computed(() => buildDebugFields(schema.value));
  const availableKeys = computed(() =>
    keys.value.filter((key) => {
      if (key.status !== 'active') return false;
      if (key.expires_at && dayjs(key.expires_at).isBefore(dayjs()))
        return false;
      return !key.scope?.length || key.scope.includes(props.product.code);
    })
  );
  const codeSamples = computed(() =>
    buildCodeSamples({
      method: props.product.http_method || 'POST',
      endpoint: props.product.endpoint,
      payload: payload.value,
      origin: import.meta.env.VITE_API_PUBLIC_ORIGIN || window.location.origin,
      contentType: props.product.request_content_type || 'application/json',
    })
  );
  const activeCodeSample = computed(
    () => codeSamples.value[sampleLanguage.value]
  );
  const responseTitle = computed(() => {
    if (!responseValue.value) return '等待发送';
    if (lastResult.value?.status === 'success') return '调用成功';
    return '调用失败';
  });
  const formattedResponse = computed(() =>
    responseValue.value
      ? JSON.stringify(responseValue.value, null, 2)
      : '发送请求后将在这里展示平台标准响应。'
  );

  const resetPayload = (): void => {
    payload.value = buildDebugPayload(
      schema.value,
      props.product.request_example as Record<string, unknown> | undefined
    );
    fields.value
      .filter((field) => field.control === 'json')
      .forEach((field) => {
        nestedJson[field.name] = JSON.stringify(
          payload.value[field.name] ??
            (field.property.type === 'array' ? [] : {}),
          null,
          2
        );
      });
    Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key]);
    jsonValid.value = true;
    jsonError.value = '';
  };
  const loadKeys = async (): Promise<void> => {
    const data = await request<{ keys: ApiKeySummary[] }>({
      url: '/console/v1/api-keys',
    });
    keys.value = data.keys;
    if (!availableKeys.value.some((key) => key.id === selectedKeyId.value)) {
      selectedKeyId.value = availableKeys.value[0]?.id;
    }
  };
  const loadHistory = async (): Promise<void> => {
    historyLoading.value = true;
    try {
      history.value = await request<DebugHistoryRow[]>({
        url: `/console/v1/products/${props.product.id}/debug-history`,
      });
    } catch (error) {
      Message.error(apiErrorMessage(error, '调试历史加载失败'));
    } finally {
      historyLoading.value = false;
    }
  };
  const loadContext = async (): Promise<void> => {
    try {
      await Promise.all([loadKeys(), loadHistory()]);
    } catch (error) {
      Message.error(apiErrorMessage(error, '调试环境加载失败'));
    }
  };

  const setFieldValue = (name: string, value: unknown): void => {
    payload.value[name] = value;
    delete fieldErrors[name];
  };
  const stringValue = (name: string): string =>
    payload.value[name] === null || payload.value[name] === undefined
      ? ''
      : String(payload.value[name]);
  const numberValue = (name: string): number | undefined => {
    const value = payload.value[name];
    return typeof value === 'number' ? value : undefined;
  };
  const enumValue = (name: string): string | number | undefined => {
    const value = payload.value[name];
    return typeof value === 'string' || typeof value === 'number'
      ? value
      : undefined;
  };
  const enumOptionValue = (value: unknown): string | number =>
    typeof value === 'number' ? value : String(value);
  const applyNestedJson = (field: DebugField): void => {
    try {
      const parsed: unknown = JSON.parse(nestedJson[field.name] || 'null');
      if (field.property.type === 'array' && !Array.isArray(parsed)) {
        throw new Error(`${field.label}必须是 JSON 数组`);
      }
      if (
        field.property.type === 'object' &&
        (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed))
      ) {
        throw new Error(`${field.label}必须是 JSON 对象`);
      }
      payload.value[field.name] = parsed;
      delete fieldErrors[field.name];
    } catch (error) {
      fieldErrors[field.name] =
        error instanceof Error ? error.message : `${field.label}的 JSON 无效`;
    }
  };
  const handleJsonValidity = (valid: boolean, message: string): void => {
    jsonValid.value = valid;
    jsonError.value = message;
  };

  const sendRequest = async (): Promise<void> => {
    if (!selectedKeyId.value || !jsonValid.value) return;
    const errors = validateDebugPayload(payload.value, schema.value);
    Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key]);
    Object.assign(fieldErrors, errors);
    if (Object.keys(errors).length) {
      editorMode.value = 'form';
      Message.warning('请修正请求参数');
      return;
    }
    sending.value = true;
    lastResult.value = null;
    try {
      const result = await request<DebugProductResult>({
        url: `/console/v1/products/${props.product.id}/debug`,
        method: 'post',
        data: { api_key_id: selectedKeyId.value, payload: payload.value },
      });
      lastResult.value = result;
      responseValue.value = result;
      Message.success('调试请求完成');
    } catch (error) {
      const apiResponse = (
        error as { response?: { data?: Record<string, unknown> } }
      ).response?.data;
      const debugResult = extractDebugResult(apiResponse);
      lastResult.value = debugResult;
      responseValue.value = debugResult ||
        apiResponse || { message: '网络请求失败' };
      Message.error(apiErrorMessage(error, '调试请求失败'));
    } finally {
      sending.value = false;
      await loadHistory();
    }
  };
  const copyText = async (value: string, success: string): Promise<void> => {
    try {
      await navigator.clipboard.writeText(value);
      Message.success(success);
    } catch {
      Message.error('复制失败，请手动复制');
    }
  };
  const copyResponse = (): Promise<void> =>
    copyText(formattedResponse.value, '响应已复制');
  const copyCodeSample = (): Promise<void> =>
    copyText(activeCodeSample.value, '代码示例已复制');
  const formatDate = (value: string | null | undefined): string =>
    value ? dayjs(value).format('YYYY-MM-DD HH:mm:ss') : '-';

  watch(
    () => props.product.id,
    () => {
      resetPayload();
      lastResult.value = null;
      responseValue.value = null;
      loadContext();
    }
  );
  onMounted(() => {
    resetPayload();
    loadContext();
  });
</script>

<style scoped lang="less">
  .debug-console {
    min-width: 0;
  }
  .debug-header,
  .debug-toolbar,
  .pane-heading,
  .send-bar,
  .sample-toolbar {
    display: flex;
    align-items: center;
  }
  .debug-header,
  .pane-heading,
  .send-bar,
  .sample-toolbar {
    justify-content: space-between;
  }
  .debug-header {
    gap: 18px;
  }
  .debug-header h3 {
    margin: 0;
    font-size: 17px;
  }
  .debug-header p {
    margin: 6px 0 0;
    color: var(--muted);
    font-size: 12px;
  }
  .billing-warning {
    margin: 18px 0;
  }
  .debug-toolbar {
    gap: 10px;
    padding: 12px 14px;
    background: var(--color-fill-1);
    border: 1px solid var(--color-border-2);
    border-radius: 6px;
  }
  .key-selector {
    display: grid;
    grid-template-columns: auto minmax(220px, 320px);
    gap: 10px;
    align-items: center;
  }
  .key-selector label {
    color: var(--muted);
    font-size: 12px;
  }
  .editor-mode {
    margin-left: auto;
  }
  .debug-workspace {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(360px, 0.92fr);
    margin-top: 14px;
    border: 1px solid var(--color-border-2);
    border-radius: 6px;
    overflow: hidden;
  }
  .request-pane,
  .response-pane {
    min-width: 0;
  }
  .response-pane {
    background: var(--surface-strong);
    border-left: 1px solid var(--surface-strong-line);
  }
  .pane-heading {
    min-height: 64px;
    padding: 0 18px;
    background: var(--color-fill-1);
    border-bottom: 1px solid var(--color-border-2);
  }
  .response-pane .pane-heading {
    color: var(--brand-blue-soft);
    background: var(--surface-strong-raised);
    border-color: var(--surface-strong-line);
  }
  .pane-heading span,
  .pane-heading strong {
    display: block;
  }
  .pane-heading span {
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
  }
  .response-pane .pane-heading span {
    color: var(--accent-bright);
  }
  .pane-heading strong {
    margin-top: 4px;
    font-family: 'SFMono-Regular', Consolas, monospace;
    font-size: 12px;
  }
  .schema-form {
    min-height: 390px;
    max-height: 650px;
    padding: 18px;
    overflow-y: auto;
  }
  .schema-form :deep(.arco-form-item) {
    margin-bottom: 18px;
  }
  .schema-form :deep(.arco-form-item-extra) code {
    color: var(--color-text-3);
    font-size: 10px;
  }
  .nested-json :deep(textarea) {
    color: var(--brand-blue-soft);
    background: var(--surface-strong-raised);
    border-color: var(--surface-strong-line);
  }
  .request-pane > :deep(.json-editor) {
    min-height: 390px;
    padding: 18px;
  }
  .send-bar {
    min-height: 64px;
    padding: 10px 18px;
    border-top: 1px solid var(--line);
  }
  .send-bar span {
    color: var(--muted);
    font-size: 11px;
  }
  .response-meta {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1px;
    margin: 0;
    background: var(--surface-strong-line);
    border-bottom: 1px solid var(--surface-strong-line);
  }
  .response-meta div {
    min-width: 0;
    padding: 11px 14px;
    background: var(--surface-strong-raised);
  }
  .response-meta dt {
    color: var(--accent-bright);
    font-size: 10px;
  }
  .response-meta dd {
    margin: 4px 0 0;
    overflow: hidden;
    color: var(--brand-blue-soft);
    font-family: 'SFMono-Regular', Consolas, monospace;
    font-size: 11px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .response-code,
  .sample-code {
    margin: 0;
    overflow: auto;
    color: var(--brand-blue-soft);
    background: var(--surface-strong);
    font-family: 'SFMono-Regular', Consolas, monospace;
    font-size: 12px;
    line-height: 1.7;
    white-space: pre-wrap;
    word-break: break-word;
  }
  .response-code {
    min-height: 390px;
    max-height: 650px;
    padding: 18px;
  }
  .debug-lower {
    margin-top: 18px;
    border-top: 1px solid var(--line);
  }
  .sample-toolbar {
    margin-bottom: 10px;
  }
  .sample-code {
    min-height: 280px;
    padding: 18px;
  }
  @media (max-width: 1100px) {
    .debug-workspace {
      grid-template-columns: 1fr;
    }
    .response-pane {
      border-top: 1px solid var(--surface-strong-line);
      border-left: 0;
    }
  }
</style>
