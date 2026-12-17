<template>
  <section class="product-editor-page">
    <header class="editor-header">
      <div class="editor-title">
        <a-tooltip content="返回商品管理">
          <a-button shape="circle" aria-label="返回商品管理" @click="goBack">
            <icon-left />
          </a-button>
        </a-tooltip>
        <div>
          <span class="page-kicker">接口商品配置</span>
          <h2>{{
            isCreating ? '新建 API 商品' : form.name || '编辑 API 商品'
          }}</h2>
          <p v-if="!isCreating" class="mono"
            >{{ form.code }} · {{ form.version }}</p
          >
          <p v-else>先保存基础商品，再配置套餐和上游路由。</p>
        </div>
      </div>
      <div class="editor-actions">
        <span v-if="isDirty" class="dirty-indicator"><i></i> 有未保存修改</span>
        <a-button @click="goBack">取消</a-button>
        <a-button type="primary" :loading="saving" @click="saveProduct">
          <icon-save /> 保存商品
        </a-button>
      </div>
    </header>

    <nav class="editor-tabs">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        :class="{ active: activeTab === tab.key }"
        :disabled="tab.requiresProduct && isCreating"
        @click="activeTab = tab.key"
      >
        <component :is="tab.icon" />
        <span>{{ tab.label }}</span>
        <small v-if="tab.requiresProduct && isCreating">保存后可用</small>
      </button>
    </nav>

    <a-spin :loading="loading" class="editor-spin">
      <main class="editor-content">
        <section v-if="activeTab === 'base'" class="editor-section">
          <header class="section-heading">
            <div>
              <h3>基础商品</h3>
              <p>定义商品身份、分类、展示内容、计费方式和发布状态。</p>
            </div>
            <a-tag :color="statusColor(form.status)">{{
              statusLabel(form.status)
            }}</a-tag>
          </header>
          <a-form :model="form" layout="vertical">
            <a-grid :cols="3" :col-gap="14" :row-gap="2">
              <a-grid-item :span="1">
                <a-form-item label="商品编码" required>
                  <a-input
                    v-model="form.code"
                    :disabled="!isCreating"
                    placeholder="logistics.track"
                  />
                </a-form-item>
              </a-grid-item>
              <a-grid-item :span="1">
                <a-form-item label="商品名称" required>
                  <a-input v-model="form.name" placeholder="全球物流查询" />
                </a-form-item>
              </a-grid-item>
              <a-grid-item :span="1">
                <a-form-item label="所属分类">
                  <a-select
                    v-model="form.category_id"
                    allow-clear
                    placeholder="选择分类"
                  >
                    <a-option
                      v-for="category in options.categories"
                      :key="category.id"
                      :value="category.id"
                    >
                      {{ category.name }} · {{ category.code }}
                    </a-option>
                  </a-select>
                </a-form-item>
              </a-grid-item>
            </a-grid>
            <a-form-item label="商品简介" required>
              <a-input
                v-model="form.short_description"
                :max-length="255"
                show-word-limit
                placeholder="用于商品列表的一句话能力说明"
              />
            </a-form-item>
            <a-form-item label="详细介绍">
              <a-textarea
                v-model="form.description"
                :auto-size="{ minRows: 4, maxRows: 9 }"
                placeholder="说明数据覆盖、适用场景、服务保障与限制"
              />
            </a-form-item>
            <a-grid :cols="3" :col-gap="14">
              <a-grid-item>
                <a-form-item label="默认零售价" required>
                  <a-input v-model="form.default_retail_price" long>
                    <template #prefix>¥</template>
                  </a-input>
                </a-form-item>
              </a-grid-item>
              <a-grid-item>
                <a-form-item label="计费模式" required>
                  <a-select v-model="form.billing_mode">
                    <a-option value="balance_only">仅余额按次</a-option>
                    <a-option value="package_first"
                      >套餐优先，余额兜底</a-option
                    >
                    <a-option value="package_only">仅次数套餐</a-option>
                  </a-select>
                </a-form-item>
              </a-grid-item>
              <a-grid-item>
                <a-form-item label="展示排序" required>
                  <a-input-number v-model="form.sort_order" long />
                </a-form-item>
              </a-grid-item>
            </a-grid>
            <a-grid :cols="3" :col-gap="14">
              <a-grid-item>
                <a-form-item label="渠道商单价">
                  <a-input v-model="form.channel_price" long
                    ><template #prefix>¥</template></a-input
                  >
                </a-form-item>
              </a-grid-item>
              <a-grid-item :span="2"
                ><a-alert type="info"
                  >留空表示渠道商沿用零售价；修改会保留历史价格快照。</a-alert
                ></a-grid-item
              >
            </a-grid>
            <a-grid :cols="3" :col-gap="14">
              <a-grid-item :span="2">
                <a-form-item label="展示标签">
                  <a-select
                    v-model="form.tags"
                    multiple
                    allow-create
                    placeholder="输入标签后回车"
                  />
                </a-form-item>
              </a-grid-item>
              <a-grid-item>
                <a-form-item label="商品状态" required>
                  <a-select v-model="form.status">
                    <a-option value="draft">草稿</a-option>
                    <a-option value="active">上架</a-option>
                    <a-option value="inactive">下架</a-option>
                  </a-select>
                </a-form-item>
              </a-grid-item>
            </a-grid>
            <div class="binary-setting">
              <div>
                <strong>商品中心推荐</strong>
                <span>推荐商品会优先排列并显示推荐标记。</span>
              </div>
              <a-switch v-model="form.is_featured" />
            </div>
          </a-form>
        </section>

        <section v-else-if="activeTab === 'pricing'" class="editor-section">
          <header class="section-heading">
            <div>
              <h3>价格与套餐</h3>
              <p>默认按次价格在基础商品中维护；这里配置当前商品的次数套餐。</p>
            </div>
            <a-button type="primary" @click="openPackage()">
              <icon-plus /> 新建套餐
            </a-button>
          </header>
          <div class="price-summary-row">
            <div>
              <span>默认按次价格</span>
              <strong>{{ formatMoney(form.default_retail_price) }}</strong>
            </div>
            <div>
              <span>套餐数量</span>
              <strong>{{ packages.length }}</strong>
            </div>
            <div>
              <span>推荐套餐</span>
              <strong>{{ recommendedPackage?.name || '未设置' }}</strong>
            </div>
            <div>
              <span>计费限制</span>
              <strong>{{ billingLabel(form.billing_mode) }}</strong>
            </div>
          </div>
          <div class="editor-table-scroll">
            <a-table
              :data="packages"
              :pagination="false"
              :scroll="{ x: 950 }"
              row-key="id"
            >
              <template #columns>
                <a-table-column title="套餐" :width="260">
                  <template #cell="{ record }">
                    <div class="package-name-cell">
                      <strong>{{ record.name }}</strong>
                      <span class="mono">{{ record.code }}</span>
                    </div>
                  </template>
                </a-table-column>
                <a-table-column title="售价" :width="130">
                  <template #cell="{ record }">{{
                    formatMoney(record.sale_price)
                  }}</template>
                </a-table-column>
                <a-table-column
                  title="次数"
                  data-index="total_units"
                  :width="120"
                />
                <a-table-column title="折算单价" :width="140">
                  <template #cell="{ record }">
                    {{
                      formatMoney(
                        packageUnitPrice(
                          record.sale_price,
                          record.total_units
                        ) || '0'
                      )
                    }}
                  </template>
                </a-table-column>
                <a-table-column title="有效期" :width="100">
                  <template #cell="{ record }"
                    >{{ record.validity_days }} 天</template
                  >
                </a-table-column>
                <a-table-column title="状态" :width="100">
                  <template #cell="{ record }">
                    <a-tag :color="statusColor(record.status || 'draft')">
                      {{ statusLabel(record.status || 'draft') }}
                    </a-tag>
                  </template>
                </a-table-column>
                <a-table-column title="操作" :width="100">
                  <template #cell="{ record }">
                    <a-button type="text" @click="openPackage(record)">
                      <icon-edit /> 编辑
                    </a-button>
                  </template>
                </a-table-column>
              </template>
              <template #empty>
                <div class="empty-wrap"
                  ><a-empty description="当前商品暂无套餐"
                /></div>
              </template>
            </a-table>
          </div>
        </section>

        <section v-else-if="activeTab === 'guide'" class="editor-section">
          <header class="section-heading">
            <div>
              <h3>使用教程与示例</h3>
              <p
                >教程使用纯文本 Markdown，示例保存为 JSON
                对象并展示在商品详情中。</p
              >
            </div>
          </header>
          <a-form :model="form" layout="vertical">
            <a-form-item label="使用教程">
              <a-textarea
                v-model="form.usage_guide"
                class="guide-textarea"
                :auto-size="{ minRows: 9, maxRows: 18 }"
                placeholder="说明申请、鉴权、调用限制和常见返回结果"
              />
            </a-form-item>
          </a-form>
          <div class="json-editor-grid">
            <JsonCodeEditor
              v-model="form.request_example"
              label="请求示例"
              placeholder='{"mobile":"13800138000"}'
            />
            <JsonCodeEditor
              v-model="form.response_example"
              label="响应示例"
              placeholder='{"code":"OK","data":{}}'
            />
          </div>
        </section>

        <section v-else-if="activeTab === 'platform'" class="editor-section">
          <header class="section-heading">
            <div>
              <h3>平台调用</h3>
              <p>定义下游开发者看到的统一请求方法、路径和字段契约。</p>
            </div>
            <div class="platform-path-preview mono">
              <span>{{ form.http_method }}</span
              >{{ form.endpoint || '/api/v1/...' }}
            </div>
          </header>
          <a-form :model="form" layout="vertical">
            <a-grid :cols="3" :col-gap="14">
              <a-grid-item>
                <a-form-item label="HTTP 方法" required>
                  <a-radio-group v-model="form.http_method" type="button">
                    <a-radio value="POST">POST</a-radio>
                    <a-radio value="GET">GET</a-radio>
                    <a-radio value="PUT">PUT</a-radio>
                    <a-radio value="PATCH">PATCH</a-radio>
                    <a-radio value="DELETE">DELETE</a-radio>
                  </a-radio-group>
                </a-form-item>
              </a-grid-item>
              <a-grid-item>
                <a-form-item label="接口版本" required>
                  <a-input v-model="form.version" placeholder="v1" />
                </a-form-item>
              </a-grid-item>
              <a-grid-item>
                <a-form-item label="请求格式" required>
                  <a-select v-model="form.request_content_type">
                    <a-option value="application/json">POST JSON</a-option>
                    <a-option value="application/x-www-form-urlencoded"
                      >表单</a-option
                    >
                    <a-option value="multipart/form-data">文件表单</a-option>
                    <a-option value="query">Query 参数</a-option>
                  </a-select>
                </a-form-item>
              </a-grid-item>
            </a-grid>
            <a-form-item label="平台路径" required>
              <a-input
                v-model="form.endpoint"
                placeholder="/api/v1/logistics/track"
              >
                <template #prepend>{{ form.http_method }}</template>
              </a-input>
            </a-form-item>
          </a-form>
          <div class="schema-editor-stack">
            <SchemaFieldEditor
              v-model="form.request_schema"
              title="请求参数说明"
              description="字段表同时用于商品文档和平台参数校验契约。"
            />
            <SchemaFieldEditor
              v-model="form.response_schema"
              title="响应参数说明"
              description="平台统一响应中的业务 data 字段。"
            />
          </div>
        </section>

        <section v-else-if="activeTab === 'routes'" class="editor-section">
          <header class="section-heading">
            <div>
              <h3>上游路由</h3>
              <p>商品可绑定多个供应商，数值越小的路由优先级越高。</p>
            </div>
            <a-button type="primary" @click="openProviderRoutes">
              <icon-cloud /> 配置供应商路由
            </a-button>
          </header>
          <div class="editor-table-scroll">
            <a-table
              :data="providerRoutes"
              :pagination="false"
              :scroll="{ x: 960 }"
              row-key="id"
            >
              <template #columns>
                <a-table-column title="供应商" :width="240">
                  <template #cell="{ record }">
                    <div class="package-name-cell">
                      <strong>{{
                        record.provider?.name || `供应商 ${record.provider_id}`
                      }}</strong>
                      <span class="mono">{{ record.provider?.code }}</span>
                    </div>
                  </template>
                </a-table-column>
                <a-table-column
                  title="优先级"
                  data-index="priority"
                  :width="100"
                />
                <a-table-column title="采购成本" :width="130">
                  <template #cell="{ record }">{{
                    formatMoney(record.cost_price)
                  }}</template>
                </a-table-column>
                <a-table-column title="超时" :width="110">
                  <template #cell="{ record }"
                    >{{ record.timeout_ms }} ms</template
                  >
                </a-table-column>
                <a-table-column title="凭证" :width="180">
                  <template #cell="{ record }">{{
                    record.credential?.name || '未绑定'
                  }}</template>
                </a-table-column>
                <a-table-column title="状态" :width="100">
                  <template #cell="{ record }">
                    <a-tag
                      :color="record.status === 'active' ? 'green' : 'gray'"
                    >
                      {{ record.status === 'active' ? '启用' : '停用' }}
                    </a-tag>
                  </template>
                </a-table-column>
                <a-table-column title="操作" :width="100">
                  <template #cell>
                    <a-button type="text" @click="openProviderRoutes">
                      <icon-edit /> 配置
                    </a-button>
                  </template>
                </a-table-column>
              </template>
              <template #empty>
                <div class="empty-wrap"
                  ><a-empty description="当前商品还没有供应商路由"
                /></div>
              </template>
            </a-table>
          </div>
        </section>

        <section v-else class="editor-section validation-section">
          <header class="section-heading">
            <div>
              <h3>发布检查</h3>
              <p>检查商品中心展示、调用契约、计费配置和上游可用性。</p>
            </div>
            <a-tag :color="failedChecks ? 'orange' : 'green'">
              {{ failedChecks ? `${failedChecks} 项待处理` : '可以发布' }}
            </a-tag>
          </header>
          <div class="check-list">
            <article v-for="check in readinessChecks" :key="check.label">
              <span :class="{ passed: check.passed }">
                <icon-check v-if="check.passed" />
                <icon-exclamation v-else />
              </span>
              <div>
                <strong>{{ check.label }}</strong>
                <p>{{ check.detail }}</p>
              </div>
              <a-tag :color="check.passed ? 'green' : 'orange'">
                {{ check.passed ? '通过' : '待处理' }}
              </a-tag>
            </article>
          </div>
        </section>
      </main>
    </a-spin>

    <a-modal
      v-model:visible="packageVisible"
      :title="packageEditingId ? '编辑次数套餐' : '新建次数套餐'"
      width="min(680px, calc(100vw - 32px))"
      :footer="false"
      unmount-on-close
    >
      <a-form :model="packageForm" class="package-form" layout="vertical">
        <a-grid :cols="2" :col-gap="12">
          <a-grid-item>
            <a-form-item label="套餐编码" required>
              <a-input
                v-model="packageForm.code"
                :disabled="Boolean(packageEditingId)"
                placeholder="LOGISTICS_1000"
              />
            </a-form-item>
          </a-grid-item>
          <a-grid-item>
            <a-form-item label="套餐名称" required>
              <a-input v-model="packageForm.name" placeholder="物流 1000 次" />
            </a-form-item>
          </a-grid-item>
        </a-grid>
        <a-form-item label="套餐说明">
          <a-textarea
            v-model="packageForm.description"
            :auto-size="{ minRows: 2, maxRows: 4 }"
          />
        </a-form-item>
        <a-grid :cols="3" :col-gap="10">
          <a-grid-item>
            <a-form-item label="销售价格" required>
              <a-input v-model="packageForm.sale_price" long />
            </a-form-item>
          </a-grid-item>
          <a-grid-item>
            <a-form-item label="调用次数" required>
              <a-input-number v-model="packageForm.total_units" :min="1" long />
            </a-form-item>
          </a-grid-item>
          <a-grid-item>
            <a-form-item label="有效天数" required>
              <a-input-number
                v-model="packageForm.validity_days"
                :min="1"
                long
              />
            </a-form-item>
          </a-grid-item>
        </a-grid>
        <a-grid :cols="3" :col-gap="10">
          <a-grid-item>
            <a-form-item label="展示角标">
              <a-input v-model="packageForm.badge" placeholder="推荐" />
            </a-form-item>
          </a-grid-item>
          <a-grid-item>
            <a-form-item label="展示排序">
              <a-input-number v-model="packageForm.sort_order" long />
            </a-form-item>
          </a-grid-item>
          <a-grid-item>
            <a-form-item label="状态" required>
              <a-select v-model="packageForm.status">
                <a-option value="draft">草稿</a-option>
                <a-option value="active">上架</a-option>
                <a-option value="inactive">下架</a-option>
              </a-select>
            </a-form-item>
          </a-grid-item>
        </a-grid>
        <div class="binary-setting">
          <div>
            <strong>推荐套餐</strong>
            <span>推荐套餐会在商品详情中优先展示。</span>
          </div>
          <a-switch v-model="packageForm.is_recommended" />
        </div>
      </a-form>
      <div class="modal-actions">
        <a-button @click="packageVisible = false">取消</a-button>
        <a-button type="primary" :loading="savingPackage" @click="savePackage">
          <icon-save /> 保存套餐
        </a-button>
      </div>
    </a-modal>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue';
  import { Message, Modal } from '@arco-design/web-vue';
  import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
  import JsonCodeEditor from '../components/JsonCodeEditor.vue';
  import SchemaFieldEditor from '../components/SchemaFieldEditor.vue';
  import { request } from '../api/client';
  import type {
    AdminProductDetail,
    ApiPackage,
    ApiProduct,
    ProductOptionsData,
    RouteRow,
  } from '../types';
  import type { JsonSchemaDocument } from '../utils/product-config';
  import { apiErrorMessage } from '../utils/admin-forms';
  import { billingLabel, formatMoney, toMoney6 } from '../utils/billing';
  import { packageUnitPrice } from '../utils/market';

  type EditorTab =
    | 'base'
    | 'pricing'
    | 'guide'
    | 'platform'
    | 'routes'
    | 'validation';
  interface ProductForm {
    category_id?: number;
    code: string;
    name: string;
    version: string;
    endpoint: string;
    http_method: string;
    request_content_type: string;
    short_description: string;
    description: string;
    tags: string[];
    usage_guide: string;
    request_schema: JsonSchemaDocument;
    response_schema: JsonSchemaDocument;
    request_example: Record<string, unknown>;
    response_example: Record<string, unknown>;
    default_retail_price: string;
    channel_price?: string;
    billing_mode: string;
    is_featured: boolean;
    sort_order: number;
    status: string;
  }

  const route = useRoute();
  const router = useRouter();
  const productId = computed(() => Number(route.params.id) || undefined);
  const isCreating = computed(() => productId.value === undefined);
  const loading = ref(false);
  const saving = ref(false);
  const activeTab = ref<EditorTab>('base');
  const options = reactive<ProductOptionsData>({
    categories: [],
    products: [],
  });
  const packages = ref<ApiPackage[]>([]);
  const providerRoutes = ref<RouteRow[]>([]);
  const initialSnapshot = ref('');
  const form = reactive<ProductForm>({
    category_id: undefined,
    code: '',
    name: '',
    version: 'v1',
    endpoint: '/api/v1/',
    http_method: 'POST',
    request_content_type: 'application/json',
    short_description: '',
    description: '',
    tags: [],
    usage_guide: '',
    request_schema: { type: 'object', properties: {} },
    response_schema: { type: 'object', properties: {} },
    request_example: {},
    response_example: { code: 'OK', data: {} },
    default_retail_price: '0',
    channel_price: undefined,
    billing_mode: 'balance_only',
    is_featured: false,
    sort_order: 100,
    status: 'draft',
  });
  const tabs: Array<{
    key: EditorTab;
    label: string;
    icon: string;
    requiresProduct?: boolean;
  }> = [
    { key: 'base', label: '基础商品', icon: 'icon-file' },
    {
      key: 'pricing',
      label: '价格与套餐',
      icon: 'icon-gift',
      requiresProduct: true,
    },
    { key: 'guide', label: '使用教程', icon: 'icon-book' },
    { key: 'platform', label: '平台调用', icon: 'icon-code' },
    {
      key: 'routes',
      label: '上游路由',
      icon: 'icon-cloud',
      requiresProduct: true,
    },
    {
      key: 'validation',
      label: '发布检查',
      icon: 'icon-check-circle',
      requiresProduct: true,
    },
  ];
  const packageVisible = ref(false);
  const savingPackage = ref(false);
  const packageEditingId = ref<number>();
  const packageForm = reactive({
    code: '',
    name: '',
    description: '',
    sale_price: '0',
    total_units: 100,
    validity_days: 30,
    badge: '',
    is_recommended: false,
    sort_order: 100,
    status: 'draft',
  });

  const snapshot = (): string => JSON.stringify(form);
  const isDirty = computed(
    () => Boolean(initialSnapshot.value) && snapshot() !== initialSnapshot.value
  );
  const recommendedPackage = computed(() =>
    packages.value.find((item) => item.is_recommended)
  );
  const readinessChecks = computed(() => [
    {
      label: '商品展示信息',
      passed: Boolean(
        form.name.trim() && form.short_description.trim() && form.category_id
      ),
      detail: '商品名称、简介和分类均已填写。',
    },
    {
      label: '平台调用契约',
      passed: Boolean(
        form.endpoint.startsWith('/') && form.http_method && form.version
      ),
      detail: '平台方法、版本和统一调用路径完整。',
    },
    {
      label: '请求与响应文档',
      passed: Boolean(
        Object.keys(form.request_schema.properties || {}).length &&
          Object.keys(form.response_schema.properties || {}).length
      ),
      detail: '至少配置一个请求字段和一个响应字段。',
    },
    {
      label: '计费配置',
      passed:
        form.billing_mode !== 'package_only' ||
        packages.value.some((item) => item.status === 'active'),
      detail:
        form.billing_mode === 'package_only'
          ? '仅套餐商品至少需要一个上架套餐。'
          : '当前计费模式允许默认按次价格。',
    },
    {
      label: '供应商路由',
      passed: providerRoutes.value.some((item) => item.status === 'active'),
      detail: '至少配置一个启用的上游供应商路由。',
    },
  ]);
  const failedChecks = computed(
    () => readinessChecks.value.filter((item) => !item.passed).length
  );
  const statusLabel = (status: string): string =>
    ({ active: '已上架', draft: '草稿', inactive: '已下架' }[status] ||
    '状态未知');
  const statusColor = (status: string): string =>
    ({ active: 'green', draft: 'orange', inactive: 'gray' }[status] || 'gray');

  const hydrateProduct = (product: ApiProduct): void => {
    Object.assign(form, {
      category_id: product.category_id || undefined,
      code: product.code,
      name: product.name,
      version: product.version || 'v1',
      endpoint: product.endpoint,
      http_method: product.http_method || 'POST',
      request_content_type: product.request_content_type || 'application/json',
      short_description: product.short_description || '',
      description: product.description || '',
      tags: product.tags || [],
      usage_guide: product.usage_guide || '',
      request_schema: product.request_schema || {
        type: 'object',
        properties: {},
      },
      response_schema: product.response_schema || {
        type: 'object',
        properties: {},
      },
      request_example: product.request_example || {},
      response_example: product.response_example || {},
      default_retail_price: String(product.default_retail_price || '0'),
      channel_price:
        String(
          product.prices?.find(
            (price) =>
              price.customer_type === 'channel' && price.status === 'active'
          )?.unit_price || ''
        ) || undefined,
      billing_mode: product.billing_mode,
      is_featured: Boolean(product.is_featured),
      sort_order: product.sort_order || 0,
      status: product.status,
    });
  };
  const load = async (): Promise<void> => {
    loading.value = true;
    try {
      const optionRows = await request<ProductOptionsData>({
        url: '/admin/v1/product-options',
      });
      Object.assign(options, optionRows);
      if (productId.value) {
        const detail = await request<AdminProductDetail>({
          url: `/admin/v1/products/${productId.value}`,
        });
        hydrateProduct(detail.product);
        packages.value = detail.packages;
        providerRoutes.value = detail.routes;
      }
      initialSnapshot.value = snapshot();
    } catch (error) {
      Message.error(apiErrorMessage(error, '商品配置加载失败'));
    } finally {
      loading.value = false;
    }
  };
  const productPayload = (): Record<string, unknown> => ({
    category_id: form.category_id || null,
    code: form.code.trim(),
    name: form.name.trim(),
    version: form.version.trim(),
    endpoint: form.endpoint.trim(),
    http_method: form.http_method,
    request_content_type: form.request_content_type,
    short_description: form.short_description.trim() || null,
    description: form.description.trim() || null,
    tags: form.tags.map((tag) => tag.trim()).filter(Boolean),
    usage_guide: form.usage_guide.trim() || null,
    request_schema: form.request_schema,
    response_schema: form.response_schema,
    request_example: form.request_example,
    response_example: form.response_example,
    default_retail_price: toMoney6(form.default_retail_price),
    channel_price: form.channel_price ? toMoney6(form.channel_price) : null,
    billing_mode: form.billing_mode,
    is_featured: form.is_featured,
    sort_order: form.sort_order,
    status: form.status,
  });
  const saveProduct = async (): Promise<void> => {
    if (!form.code.trim() || !form.name.trim() || !form.endpoint.trim()) {
      Message.warning('请完整填写商品编码、名称和平台路径');
      return;
    }
    saving.value = true;
    try {
      const saved = await request<ApiProduct>({
        url: productId.value
          ? `/admin/v1/products/${productId.value}`
          : '/admin/v1/products',
        method: productId.value ? 'put' : 'post',
        data: productPayload(),
      });
      hydrateProduct(saved);
      initialSnapshot.value = snapshot();
      Message.success('商品已保存');
      if (!productId.value) {
        await router.replace(`/admin/products/${saved.id}/edit`);
      } else {
        await load();
      }
    } catch (error) {
      Message.error(apiErrorMessage(error, '商品保存失败'));
    } finally {
      saving.value = false;
    }
  };
  const openPackage = (item?: ApiPackage): void => {
    packageEditingId.value = item?.id;
    Object.assign(packageForm, {
      code: item?.code || '',
      name: item?.name || '',
      description: item?.description || '',
      sale_price: String(item?.sale_price || '0'),
      total_units: item?.total_units || 100,
      validity_days: item?.validity_days || 30,
      badge: item?.badge || '',
      is_recommended: Boolean(item?.is_recommended),
      sort_order: item?.sort_order || 100,
      status: item?.status || 'draft',
    });
    packageVisible.value = true;
  };
  const savePackage = async (): Promise<void> => {
    if (
      !productId.value ||
      !packageForm.code.trim() ||
      !packageForm.name.trim()
    ) {
      Message.warning('请填写套餐编码和名称');
      return;
    }
    savingPackage.value = true;
    try {
      await request({
        url: packageEditingId.value
          ? `/admin/v1/packages/${packageEditingId.value}`
          : '/admin/v1/packages',
        method: packageEditingId.value ? 'put' : 'post',
        data: {
          ...packageForm,
          product_id: productId.value,
          code: packageForm.code.trim(),
          name: packageForm.name.trim(),
          description: packageForm.description.trim() || null,
          sale_price: toMoney6(packageForm.sale_price),
          badge: packageForm.badge.trim() || null,
        },
      });
      Message.success('套餐已保存');
      packageVisible.value = false;
      await load();
    } catch (error) {
      Message.error(apiErrorMessage(error, '套餐保存失败'));
    } finally {
      savingPackage.value = false;
    }
  };
  const openProviderRoutes = (): void => {
    router.push({
      path: '/admin/providers',
      query: { tab: 'routes', product_id: String(productId.value) },
    });
  };
  const goBack = (): void => {
    router.push('/admin/products');
  };

  onBeforeRouteLeave(() => {
    if (!isDirty.value) return true;
    return new Promise<boolean>((resolve) => {
      Modal.confirm({
        title: '离开商品配置？',
        content: '商品配置尚未保存，离开后本次修改将丢失。',
        okText: '确认离开',
        cancelText: '继续编辑',
        onOk: () => resolve(true),
        onCancel: () => resolve(false),
      });
    });
  });
  onMounted(load);
</script>

<style scoped lang="less">
  .editor-header,
  .editor-title,
  .editor-actions,
  .section-heading,
  .binary-setting,
  .platform-path-preview,
  .package-name-cell,
  .check-list article {
    display: flex;
    align-items: center;
  }
  .editor-header {
    justify-content: space-between;
    gap: 24px;
    margin-bottom: 14px;
  }
  .editor-title {
    gap: 12px;
  }
  .editor-title h2 {
    margin: 3px 0 0;
    font-size: 23px;
  }
  .editor-title p {
    margin: 5px 0 0;
    color: var(--color-text-3);
    font-size: 12px;
  }
  .editor-actions {
    gap: 9px;
  }
  .dirty-indicator {
    margin-right: 4px;
    color: rgb(var(--warning-7));
    font-size: 12px;
  }
  .dirty-indicator i {
    display: inline-block;
    width: 7px;
    height: 7px;
    margin-right: 6px;
    background: rgb(var(--warning-6));
    border-radius: 50%;
  }
  .editor-tabs {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    background: var(--color-bg-2);
    border: 1px solid var(--color-border-1);
  }
  .editor-tabs button {
    display: grid;
    grid-template-columns: auto auto;
    gap: 4px 8px;
    align-content: center;
    justify-content: center;
    min-height: 66px;
    padding: 8px 10px;
    color: var(--color-text-3);
    background: transparent;
    border: 0;
    border-bottom: 3px solid transparent;
    cursor: pointer;
  }
  .editor-tabs button + button {
    border-left: 1px solid var(--color-border-1);
  }
  .editor-tabs button.active {
    color: rgb(var(--primary-6));
    background: var(--color-primary-light-1);
    border-bottom-color: rgb(var(--primary-6));
  }
  .editor-tabs button:disabled {
    color: var(--color-text-4);
    background: var(--color-fill-1);
    cursor: not-allowed;
  }
  .editor-tabs small {
    grid-column: 1 / -1;
    font-size: 9px;
  }
  :deep(.editor-spin) {
    display: block;
    width: 100%;
  }
  .editor-content {
    min-height: 580px;
    margin-top: 14px;
    padding: 26px 28px 34px;
    background: var(--color-bg-2);
    border: 1px solid var(--color-border-1);
  }
  .section-heading {
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--color-border-1);
  }
  .section-heading h3 {
    margin: 0;
    font-size: 17px;
  }
  .section-heading p {
    margin: 6px 0 0;
    color: var(--color-text-3);
  }
  .binary-setting {
    justify-content: space-between;
    gap: 20px;
    padding: 14px 16px;
    background: var(--color-fill-1);
    border: 1px solid var(--color-border-1);
  }
  .binary-setting strong,
  .binary-setting span,
  .package-name-cell strong,
  .package-name-cell span {
    display: block;
  }
  .binary-setting span,
  .package-name-cell span {
    margin-top: 3px;
    color: var(--color-text-3);
    font-size: 11px;
  }
  .price-summary-row {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 1px;
    margin-bottom: 20px;
    background: var(--color-border-1);
    border: 1px solid var(--color-border-1);
  }
  .price-summary-row > div {
    padding: 15px;
    background: var(--color-bg-2);
  }
  .price-summary-row span {
    display: block;
    color: var(--color-text-3);
    font-size: 11px;
  }
  .price-summary-row strong {
    display: block;
    margin-top: 6px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .package-name-cell {
    align-items: flex-start;
    flex-direction: column;
  }
  .json-editor-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-top: 22px;
  }
  .editor-table-scroll {
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
  }
  .platform-path-preview {
    gap: 8px;
    max-width: 440px;
    padding: 8px 10px;
    color: var(--color-text-2);
    background: var(--color-primary-light-1);
    border: 1px solid var(--color-primary-light-3);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .platform-path-preview span {
    color: rgb(var(--primary-6));
    font-weight: 700;
  }
  .schema-editor-stack {
    display: grid;
    gap: 28px;
    margin-top: 24px;
  }
  .schema-editor-stack > * + * {
    padding-top: 25px;
    border-top: 1px solid var(--color-border-1);
  }
  .check-list {
    border: 1px solid var(--color-border-1);
  }
  .check-list article {
    gap: 14px;
    min-height: 76px;
    padding: 12px 16px;
  }
  .check-list article + article {
    border-top: 1px solid var(--color-border-1);
  }
  .check-list article > span {
    display: grid;
    flex: 0 0 34px;
    width: 34px;
    height: 34px;
    color: rgb(var(--warning-6));
    background: var(--color-warning-light-1);
    place-items: center;
    border-radius: 50%;
  }
  .check-list article > span.passed {
    color: rgb(var(--success-6));
    background: var(--color-success-light-1);
  }
  .check-list article > div {
    flex: 1;
  }
  .check-list p {
    margin: 4px 0 0;
    color: var(--color-text-3);
  }
  @media (max-width: 900px) {
    .editor-header {
      align-items: stretch;
      flex-direction: column;
    }
    .editor-actions {
      justify-content: flex-end;
    }
    .editor-tabs {
      display: flex;
      overflow-x: auto;
    }
    .editor-tabs button {
      flex: 0 0 130px;
    }
    .price-summary-row,
    .json-editor-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }
  @media (max-width: 620px) {
    .editor-content {
      padding: 20px 16px;
    }
    .editor-content :deep(.arco-grid) {
      display: block;
    }
    .editor-content :deep(.arco-grid-item) {
      width: 100%;
    }
    .package-form :deep(.arco-grid) {
      display: block;
    }
    .package-form :deep(.arco-grid-item) {
      width: 100%;
    }
    .editor-actions {
      flex-wrap: wrap;
    }
    .dirty-indicator {
      width: 100%;
    }
    .section-heading {
      align-items: stretch;
      flex-direction: column;
    }
    .price-summary-row,
    .json-editor-grid {
      grid-template-columns: 1fr;
    }
  }
</style>
