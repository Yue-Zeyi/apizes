<template>
  <section class="product-detail-page">
    <div class="detail-back">
      <a-button type="text" @click="router.push('/market')">
        <icon-left /> 返回接口市场
      </a-button>
    </div>

    <a-spin :loading="loading">
      <template v-if="product">
        <header
          class="product-identity"
          :style="{
            '--category-color': categoryAccentColor(product.category?.color),
          }"
        >
          <div class="identity-main">
            <div class="identity-category">
              <span :style="categoryAccentStyle(product.category?.color)"
                ><component :is="product.category?.icon || 'icon-apps'"
              /></span>
              {{ product.category?.name || 'API 服务' }}
            </div>
            <h2>{{ product.name }}</h2>
            <p>{{ product.short_description || product.description }}</p>
            <div class="identity-tags">
              <a-tag>{{ billingLabel(product.billing_mode) }}</a-tag>
              <a-tag v-for="tag in product.tags" :key="tag">{{ tag }}</a-tag>
            </div>
          </div>
          <aside class="identity-purchase">
            <span>最低调用价格</span>
            <strong v-if="product.pricing_summary">
              {{
                formatMoney(displayUnitPrice(product.pricing_summary).amount)
              }}
              <small>/ 次</small>
            </strong>
            <p
              >{{
                product.pricing_summary?.active_package_count || 0
              }}
              个可售套餐</p
            >
            <a-button
              v-if="recommendedPackage"
              type="primary"
              long
              @click="openPurchase(recommendedPackage)"
            >
              <icon-gift /> 购买推荐套餐
            </a-button>
            <a-button v-else long @click="router.push('/api-keys')">
              <icon-lock /> 管理密钥
            </a-button>
          </aside>
        </header>

        <nav class="detail-tabs">
          <button
            v-for="tab in tabs"
            :key="tab.key"
            type="button"
            :class="{ active: activeTab === tab.key }"
            @click="activeTab = tab.key"
          >
            <component :is="tab.icon" /> {{ tab.label }}
          </button>
        </nav>

        <main class="detail-content">
          <section v-if="activeTab === 'overview'" class="detail-section">
            <h3>产品介绍</h3>
            <p class="long-copy">
              {{ product.description || product.short_description }}
            </p>
            <div class="product-facts">
              <div>
                <span>平台版本</span>
                <strong>{{ product.version }}</strong>
              </div>
              <div>
                <span>请求格式</span>
                <strong>{{ product.request_content_type }}</strong>
              </div>
              <div>
                <span>计费模式</span>
                <strong>{{ billingLabel(product.billing_mode) }}</strong>
              </div>
              <div>
                <span>统一鉴权</span>
                <strong>密钥认证</strong>
              </div>
              <div>
                <span>累计调用</span>
                <strong>{{ formatCount(product.calls_count) }} 次</strong>
              </div>
            </div>
            <div v-if="product.usage_guide" class="usage-guide">
              <h3>使用说明</h3>
              <p>{{ product.usage_guide }}</p>
            </div>
          </section>

          <ApiDebugPanel v-else-if="activeTab === 'debug'" :product="product" />

          <section
            v-else-if="activeTab === 'documentation'"
            class="detail-section"
          >
            <div class="integration-guide">
              <div>
                <strong>第一次接入这个接口？</strong>
                <span>先了解密钥、请求编号和返回结果，再开始调用。</span>
              </div>
              <a-button @click="router.push('/developer-docs')">
                <icon-book />查看对接说明
              </a-button>
            </div>
            <h3>平台调用地址</h3>
            <div class="endpoint-strip mono">
              <span>{{ product.http_method }}</span>
              <code>{{ product.endpoint }}</code>
              <a-button size="small" @click="copyText(product.endpoint)">
                <icon-copy /> 复制
              </a-button>
            </div>
            <div class="schema-block">
              <header>
                <h3>请求参数</h3>
                <a-tag>{{ product.request_content_type }}</a-tag>
              </header>
              <a-table
                :data="requestRows"
                :pagination="false"
                :bordered="{ cell: true }"
                row-key="name"
              >
                <template #columns>
                  <a-table-column title="字段" data-index="name" :width="160" />
                  <a-table-column
                    title="名称"
                    data-index="title"
                    :width="160"
                  />
                  <a-table-column title="类型" data-index="type" :width="100" />
                  <a-table-column title="必填" :width="80">
                    <template #cell="{ record }">
                      <a-tag :color="record.required ? 'red' : 'gray'">
                        {{ record.required ? '是' : '否' }}
                      </a-tag>
                    </template>
                  </a-table-column>
                  <a-table-column title="说明" data-index="description" />
                  <a-table-column
                    title="示例"
                    data-index="example"
                    :width="180"
                  />
                </template>
                <template #empty
                  ><a-empty description="暂无请求字段"
                /></template>
              </a-table>
            </div>
            <div class="schema-block">
              <header><h3>响应参数</h3></header>
              <a-table
                :data="responseRows"
                :pagination="false"
                :bordered="{ cell: true }"
                row-key="name"
              >
                <template #columns>
                  <a-table-column title="字段" data-index="name" :width="180" />
                  <a-table-column
                    title="名称"
                    data-index="title"
                    :width="180"
                  />
                  <a-table-column title="类型" data-index="type" :width="110" />
                  <a-table-column title="说明" data-index="description" />
                  <a-table-column
                    title="示例"
                    data-index="example"
                    :width="180"
                  />
                </template>
                <template #empty
                  ><a-empty description="暂无响应字段"
                /></template>
              </a-table>
            </div>
          </section>

          <section v-else-if="activeTab === 'examples'" class="detail-section">
            <div class="example-grid">
              <div>
                <header>
                  <h3>请求示例</h3>
                  <a-button
                    size="small"
                    @click="copyText(formattedJson(product.request_example))"
                  >
                    <icon-copy /> 复制
                  </a-button>
                </header>
                <pre><code>{{ formattedJson(product.request_example) }}</code></pre>
              </div>
              <div>
                <header>
                  <h3>响应示例</h3>
                  <a-button
                    size="small"
                    @click="copyText(formattedJson(product.response_example))"
                  >
                    <icon-copy /> 复制
                  </a-button>
                </header>
                <pre><code>{{ formattedJson(product.response_example) }}</code></pre>
              </div>
            </div>
          </section>

          <section v-else class="detail-section package-section">
            <header>
              <div>
                <h3>次数套餐</h3>
                <p>套餐仅适用于当前 API，多个套餐按最早到期顺序抵扣。</p>
              </div>
            </header>
            <div v-if="product.packages?.length" class="detail-package-grid">
              <article
                v-for="item in product.packages"
                :key="item.id"
                class="detail-package"
                :class="{ recommended: item.is_recommended }"
              >
                <a-tag v-if="item.badge" color="orange">{{ item.badge }}</a-tag>
                <h4>{{ item.name }}</h4>
                <p>{{ item.description || '固定次数套餐' }}</p>
                <strong>{{ formatMoney(item.sale_price) }}</strong>
                <dl>
                  <div
                    ><dt>额度</dt
                    ><dd>{{ item.total_units.toLocaleString() }} 次</dd></div
                  >
                  <div
                    ><dt>有效期</dt><dd>{{ item.validity_days }} 天</dd></div
                  >
                  <div
                    ><dt>折算</dt
                    ><dd
                      >{{ formatMoney(item.unit_price || '0') }} / 次</dd
                    ></div
                  >
                </dl>
                <a-button
                  :type="item.is_recommended ? 'primary' : 'outline'"
                  long
                  @click="openPurchase(item)"
                >
                  <icon-gift /> 选择套餐
                </a-button>
              </article>
            </div>
            <a-empty v-else description="当前商品暂无可售套餐" />
          </section>
        </main>
      </template>
      <div v-else-if="!loading" class="detail-empty">
        <a-result status="404" title="商品不存在或已下架">
          <template #extra>
            <a-button type="primary" @click="router.push('/market')">
              返回接口市场
            </a-button>
          </template>
        </a-result>
      </div>
    </a-spin>

    <PackagePurchaseModal
      v-model:visible="purchaseVisible"
      :selected-package="selectedPackage"
      @purchased="load"
    />
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { useRoute, useRouter } from 'vue-router';
  import PackagePurchaseModal from '../components/PackagePurchaseModal.vue';
  import ApiDebugPanel from '../components/ApiDebugPanel.vue';
  import { request } from '../api/client';
  import type { ApiPackage, ApiProduct } from '../types';
  import { billingLabel, formatMoney } from '../utils/billing';
  import {
    categoryAccentColor,
    categoryAccentStyle,
    displayUnitPrice,
  } from '../utils/market';
  import {
    schemaToRows,
    type JsonSchemaDocument,
  } from '../utils/product-config';

  type DetailTab =
    | 'overview'
    | 'debug'
    | 'documentation'
    | 'examples'
    | 'packages';

  const route = useRoute();
  const router = useRouter();
  const loading = ref(false);
  const product = ref<ApiProduct | null>(null);
  const validTabs: DetailTab[] = [
    'overview',
    'debug',
    'documentation',
    'examples',
    'packages',
  ];
  const requestedTab = String(route.query.tab || 'overview') as DetailTab;
  const activeTab = ref<DetailTab>(
    validTabs.includes(requestedTab) ? requestedTab : 'overview'
  );
  const purchaseVisible = ref(false);
  const selectedPackage = ref<ApiPackage | null>(null);
  const tabs: Array<{ key: DetailTab; label: string; icon: string }> = [
    { key: 'overview', label: '产品介绍', icon: 'icon-file' },
    { key: 'debug', label: '在线调试', icon: 'icon-play-arrow' },
    { key: 'documentation', label: '接口文档', icon: 'icon-code' },
    { key: 'examples', label: '调用示例', icon: 'icon-brackets' },
    { key: 'packages', label: '套餐价格', icon: 'icon-gift' },
  ];
  const requestRows = computed(() =>
    schemaToRows(product.value?.request_schema as JsonSchemaDocument)
  );
  const responseRows = computed(() =>
    schemaToRows(product.value?.response_schema as JsonSchemaDocument)
  );
  const recommendedPackage = computed(
    () =>
      product.value?.packages?.find((item) => item.is_recommended) ||
      product.value?.packages?.[0] ||
      null
  );
  const formatCount = (value: number | undefined): string => {
    const count = Number(value || 0);
    return count >= 10000
      ? `${(count / 10000).toFixed(1)} 万`
      : count.toLocaleString('zh-CN');
  };

  const load = async (): Promise<void> => {
    loading.value = true;
    try {
      product.value = await request<ApiProduct>({
        url: `/console/v1/products/${route.params.id}`,
      });
    } catch {
      product.value = null;
    } finally {
      loading.value = false;
    }
  };
  const formattedJson = (value: unknown): string =>
    JSON.stringify(value || {}, null, 2);
  const openPurchase = (item: ApiPackage): void => {
    selectedPackage.value = item;
    purchaseVisible.value = true;
  };
  const copyText = async (value: string): Promise<void> => {
    try {
      await navigator.clipboard.writeText(value);
      Message.success('已复制');
    } catch {
      Message.error('复制失败，请手动复制');
    }
  };

  onMounted(load);
</script>

<style scoped lang="less">
  .product-detail-page {
    height: calc(100vh - 72px);
    width: calc(100% + 56px);
    min-height: calc(100vh - 72px);
    margin: -24px -28px -48px;
    padding: 24px 28px 48px;
    overflow-y: auto;
  }
  .product-detail-page > :deep(.arco-spin) {
    display: block;
    width: 100%;
  }
  .detail-back {
    margin: -7px 0 10px;
  }
  .product-identity {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 280px;
    gap: 44px;
    padding: 28px 32px;
    background: var(--surface);
    border: 1px solid var(--line);
    border-top: 4px solid var(--category-color);
  }
  .identity-category,
  .identity-tags,
  .endpoint-strip,
  .integration-guide,
  .schema-block > header,
  .example-grid header,
  .package-section > header {
    display: flex;
    align-items: center;
  }
  .integration-guide {
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 24px;
    padding: 16px 18px;
    background: var(--brand-blue-soft);
    border-left: 4px solid var(--brand-blue);
  }
  .integration-guide strong,
  .integration-guide span {
    display: block;
  }
  .integration-guide strong {
    font-size: 13px;
  }
  .integration-guide span {
    margin-top: 5px;
    color: var(--muted);
    font-size: 11px;
  }
  .identity-category {
    gap: 8px;
    color: var(--muted);
    font-size: 12px;
  }
  .identity-category span {
    display: grid;
    width: 34px;
    height: 34px;
    place-items: center;
    border-radius: 4px;
  }
  .product-identity h2 {
    margin: 18px 0 8px;
    font-size: 29px;
  }
  .identity-main > p {
    max-width: 720px;
    margin: 0;
    color: var(--muted);
    line-height: 1.8;
  }
  .identity-tags {
    flex-wrap: wrap;
    gap: 7px;
    margin-top: 18px;
  }
  .identity-purchase {
    padding-left: 28px;
    border-left: 1px solid var(--line);
  }
  .identity-purchase > span,
  .identity-purchase > p {
    color: var(--muted);
    font-size: 12px;
  }
  .identity-purchase > strong {
    display: block;
    margin: 8px 0;
    font-size: 27px;
  }
  .identity-purchase small {
    color: var(--muted);
    font-size: 12px;
  }
  .detail-tabs {
    display: flex;
    margin-top: 14px;
    padding: 0 18px;
    background: var(--surface);
    border: 1px solid var(--line);
  }
  .detail-tabs button {
    display: flex;
    align-items: center;
    gap: 7px;
    min-height: 54px;
    padding: 0 20px;
    color: var(--muted);
    background: transparent;
    border: 0;
    border-bottom: 2px solid transparent;
    cursor: pointer;
  }
  .detail-tabs button.active {
    color: var(--accent);
    border-bottom-color: var(--accent);
  }
  .detail-content {
    width: 100%;
    min-height: 0;
    margin-top: 14px;
    padding: 28px 32px;
    background: var(--surface);
    border: 1px solid var(--line);
  }
  .detail-section,
  .detail-section > * {
    width: 100%;
  }
  .detail-section > h3,
  .schema-block h3,
  .example-grid h3,
  .package-section h3,
  .usage-guide h3 {
    margin: 0;
    font-size: 16px;
  }
  .long-copy,
  .usage-guide p {
    width: 100%;
    max-width: none;
    color: var(--muted);
    line-height: 1.9;
    white-space: pre-line;
  }
  .product-facts {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 1px;
    margin-top: 24px;
    background: var(--line);
    border: 1px solid var(--line);
  }
  .product-facts div {
    min-width: 0;
    padding: 16px;
    background: var(--surface);
  }
  .product-facts span,
  .detail-package dt {
    display: block;
    color: var(--muted);
    font-size: 11px;
  }
  .product-facts strong {
    display: block;
    margin-top: 6px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .usage-guide {
    margin-top: 30px;
    padding-top: 24px;
    border-top: 1px solid var(--line);
  }
  .endpoint-strip {
    gap: 12px;
    margin: 14px 0 28px;
    padding: 11px 12px;
    color: var(--brand-blue-deep);
    background: var(--brand-blue-soft);
    border: 1px solid var(--line);
  }
  .endpoint-strip span {
    color: var(--accent);
    font-weight: 700;
  }
  .endpoint-strip code {
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .schema-block + .schema-block {
    margin-top: 30px;
  }
  .schema-block > header,
  .example-grid header,
  .package-section > header {
    justify-content: space-between;
    gap: 14px;
    margin-bottom: 12px;
  }
  .example-grid {
    width: 100%;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
  }
  .example-grid > div {
    min-width: 0;
  }
  .example-grid pre {
    min-height: 320px;
    margin: 0;
    padding: 18px;
    color: var(--brand-blue-soft);
    background: var(--surface-strong);
    border: 1px solid var(--surface-strong-line);
    overflow: auto;
    line-height: 1.7;
  }
  .package-section > header p {
    margin: 6px 0 0;
    color: var(--muted);
  }
  .detail-package-grid {
    width: 100%;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
  }
  .detail-package {
    display: flex;
    flex-direction: column;
    min-height: 310px;
    padding: 20px;
    border: 1px solid var(--line);
    border-top: 3px solid var(--accent-bright);
    border-radius: 6px;
  }
  .detail-package.recommended {
    border-top-color: var(--warning);
  }
  .detail-package h4 {
    margin: 15px 0 7px;
    font-size: 18px;
  }
  .detail-package > p {
    min-height: 40px;
    margin: 0;
    color: var(--muted);
  }
  .detail-package > strong {
    margin: 18px 0;
    font-size: 24px;
  }
  .detail-package dl {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    margin: 0 0 18px;
    padding: 12px 0;
    border-top: 1px solid var(--line);
  }
  .detail-package dd {
    margin: 5px 0 0;
    font-size: 12px;
    font-weight: 700;
  }
  .detail-package .arco-btn {
    margin-top: auto;
  }
  .detail-empty {
    min-height: 520px;
    background: var(--surface);
    border: 1px solid var(--line);
  }
  :deep(.debug-console) {
    width: 100%;
  }
  @media (max-width: 1000px) {
    .product-identity {
      grid-template-columns: 1fr;
      gap: 24px;
    }
    .identity-purchase {
      padding: 22px 0 0;
      border-top: 1px solid var(--line);
      border-left: 0;
    }
    .detail-package-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .product-facts {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }
  }
  @media (max-width: 899px) {
    .product-detail-page {
      width: calc(100% + 32px);
      margin: -18px -16px -40px;
      padding: 18px 16px 40px;
    }
    .product-identity,
    .detail-content {
      padding: 20px;
    }
    .product-identity h2 {
      font-size: 24px;
    }
    .detail-tabs {
      padding: 0;
      overflow-x: auto;
    }
    .detail-tabs button {
      flex: 0 0 auto;
      padding: 0 14px;
    }
    .product-facts,
    .example-grid,
    .detail-package-grid {
      grid-template-columns: 1fr;
    }
    .schema-block {
      overflow-x: auto;
    }
  }
</style>
