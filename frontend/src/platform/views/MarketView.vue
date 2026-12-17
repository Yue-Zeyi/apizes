<template>
  <section class="market-page">
    <header class="page-header market-header">
      <div>
        <span class="page-kicker">接口商品中心</span>
        <h2>接口市场</h2>
        <p
          >统一查找、比较和调试平台 API，套餐价格与按次价格在同一商品内展示。</p
        >
      </div>
      <a-input-search
        v-model="searchInput"
        class="market-search"
        placeholder="搜索接口名称、编码、标签或业务能力"
        allow-clear
        search-button
        @search="applyKeyword"
        @press-enter="applyKeywordFromInputEvent"
        @clear="applyKeyword('')"
      />
    </header>

    <nav class="market-category-strip" aria-label="接口分类">
      <button
        type="button"
        :class="{ active: filters.categoryId === undefined }"
        @click="selectCategory(undefined)"
      >
        <span class="category-icon category-icon--all"><icon-apps /></span>
        <span>
          <strong>全部接口</strong>
          <small>{{ totalProductCount }} 项服务</small>
        </span>
      </button>
      <button
        v-for="category in categories"
        :key="category.id"
        type="button"
        :class="{ active: filters.categoryId === category.id }"
        :style="{ '--category-color': categoryAccentColor(category.color) }"
        @click="selectCategory(category.id)"
      >
        <span
          class="category-icon"
          :style="categoryAccentStyle(category.color)"
        >
          <component :is="category.icon" />
        </span>
        <span>
          <strong>{{ category.name }}</strong>
          <small>{{ category.product_count || 0 }} 项服务</small>
        </span>
      </button>
    </nav>

    <section class="market-filter-band">
      <div class="filter-group">
        <span class="filter-label">计费方式</span>
        <a-select
          v-model="filters.billingMode"
          class="billing-mode-select"
          aria-label="计费模式"
          @change="loadProducts"
        >
          <a-option value="all">全部计费方式</a-option>
          <a-option value="balance_only">按次余额</a-option>
          <a-option value="package_first">套餐优先</a-option>
          <a-option value="package_only">仅次数套餐</a-option>
        </a-select>
        <label class="featured-filter">
          <a-switch v-model="filters.featuredOnly" @change="loadProducts" />
          <span>只看推荐</span>
        </label>
      </div>
      <div class="filter-summary">
        <span class="result-count">共 {{ totalProducts }} 个可用接口</span>
        <a-tooltip content="刷新接口列表">
          <a-button shape="circle" aria-label="刷新接口列表" @click="loadAll">
            <icon-refresh />
          </a-button>
        </a-tooltip>
      </div>
    </section>

    <section class="market-results">
      <header class="results-heading">
        <div>
          <span>{{ selectedCategory?.name || '全部接口' }}</span>
          <p>
            {{
              selectedCategory?.description ||
              '覆盖物流、数据验证、AI 等多类标准化服务'
            }}
          </p>
        </div>
        <a-button v-if="hasFilters" type="text" @click="resetFilters">
          清除筛选
        </a-button>
      </header>

      <a-spin :loading="loading">
        <div v-if="products.length" class="market-product-list">
          <article
            v-for="product in products"
            :key="product.id"
            class="market-product-row market-product-card"
            role="link"
            tabindex="0"
            :style="{
              '--category-color': categoryAccentColor(product.category?.color),
            }"
            @click="openDetail(product.id)"
            @keydown.enter="openDetail(product.id)"
          >
            <div class="product-card-head">
              <div
                class="product-mark"
                :style="categoryAccentStyle(product.category?.color)"
              >
                <component :is="product.category?.icon || 'icon-apps'" />
              </div>
              <div class="product-title-line">
                <h3>{{ product.name }}</h3>
                <a-tag v-if="product.is_featured" color="orange">推荐</a-tag>
                <a-tag :color="product.status === 'active' ? 'green' : 'gray'">
                  {{ product.status === 'active' ? '可用' : '已下架' }}
                </a-tag>
              </div>
              <span class="product-category">{{
                product.category?.name || '其他服务'
              }}</span>
            </div>
            <div class="product-summary">
              <p>
                {{
                  product.short_description ||
                  product.description ||
                  '统一鉴权、标准响应与可追溯计费。'
                }}
              </p>
              <div class="product-meta">
                <span class="endpoint mono">
                  <b>{{ product.http_method || 'POST' }}</b>
                  {{ product.endpoint }}
                </span>
                <a-tag v-for="tag in product.tags?.slice(0, 3)" :key="tag">
                  {{ tag }}
                </a-tag>
              </div>
            </div>
            <dl class="product-commercials">
              <div
                ><dt>调用次数</dt
                ><dd>{{ formatCount(product.calls_count) }}</dd></div
              >
              <div
                ><dt>计费模式</dt
                ><dd>{{ billingLabel(product.billing_mode) }}</dd></div
              >
              <div
                ><dt>最低单价</dt
                ><dd v-if="product.pricing_summary" class="price"
                  >{{
                    formatMoney(
                      displayUnitPrice(product.pricing_summary).amount
                    )
                  }}<small>/ 次</small></dd
                ><dd v-else>-</dd></div
              >
              <div
                ><dt>可选套餐</dt
                ><dd
                  >{{
                    product.pricing_summary?.active_package_count || 0
                  }}
                  个</dd
                ></div
              >
            </dl>
            <div class="product-actions">
              <a-button @click.stop="openDebug(product.id)">
                <icon-play-arrow />在线调试
              </a-button>
              <a-button type="primary" @click.stop="openDetail(product.id)">
                查看详情<icon-right />
              </a-button>
            </div>
          </article>
        </div>
        <div v-else class="market-empty">
          <a-empty description="当前筛选条件下没有接口商品" />
          <a-button @click="resetFilters">清除筛选</a-button>
        </div>
      </a-spin>

      <div v-if="totalProducts > products.length" class="pagination-bar">
        <a-pagination
          :total="totalProducts"
          :current="currentPage"
          :page-size="pageSize"
          show-total
          @change="loadProducts"
        />
      </div>
    </section>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { useRouter } from 'vue-router';
  import { request } from '../api/client';
  import type { ApiCategory, ApiProduct, PageData } from '../types';
  import { billingLabel, formatMoney } from '../utils/billing';
  import {
    buildMarketParams,
    categoryAccentColor,
    categoryAccentStyle,
    displayUnitPrice,
    marketKeywordFromEvent,
    type MarketFilters,
  } from '../utils/market';

  const router = useRouter();
  const loading = ref(false);
  const searchInput = ref('');
  const categories = ref<ApiCategory[]>([]);
  const products = ref<ApiProduct[]>([]);
  const totalProducts = ref(0);
  const currentPage = ref(1);
  const pageSize = 24;
  const filters = reactive<MarketFilters>({
    keyword: '',
    categoryId: undefined,
    billingMode: 'all',
    featuredOnly: false,
  });
  const totalProductCount = computed(() =>
    categories.value.reduce(
      (total, category) => total + (category.product_count || 0),
      0
    )
  );
  const selectedCategory = computed(() =>
    categories.value.find((category) => category.id === filters.categoryId)
  );
  const formatCount = (value: number | undefined): string => {
    const count = Number(value || 0);
    return count >= 10000
      ? `${(count / 10000).toFixed(1)} 万`
      : count.toLocaleString('zh-CN');
  };
  const hasFilters = computed(
    () =>
      Boolean(filters.keyword) ||
      filters.categoryId !== undefined ||
      filters.billingMode !== 'all' ||
      filters.featuredOnly
  );

  const applyProductPage = (
    result: ApiProduct[] | PageData<ApiProduct>,
    page: number
  ): void => {
    if (Array.isArray(result)) {
      products.value = result;
      totalProducts.value = result.length;
      currentPage.value = 1;
      return;
    }
    products.value = result.data;
    totalProducts.value = result.total || result.data.length;
    currentPage.value = result.current_page || page;
  };

  const fetchProducts = async (
    page: number
  ): Promise<ApiProduct[] | PageData<ApiProduct>> =>
    request<ApiProduct[] | PageData<ApiProduct>>({
      url: '/console/v1/products',
      params: { ...buildMarketParams(filters), page, page_size: pageSize },
    });

  const loadProducts = async (page: unknown = 1): Promise<void> => {
    const pageNumber = typeof page === 'number' ? page : Number(page) || 1;
    loading.value = true;
    try {
      applyProductPage(await fetchProducts(pageNumber), pageNumber);
    } catch {
      Message.error('接口列表加载失败');
    } finally {
      loading.value = false;
    }
  };
  const loadAll = async (): Promise<void> => {
    loading.value = true;
    try {
      const [categoryRows, productRows] = await Promise.all([
        request<ApiCategory[]>({ url: '/console/v1/market/categories' }),
        fetchProducts(1),
      ]);
      categories.value = categoryRows;
      applyProductPage(productRows, 1);
    } catch {
      Message.error('接口市场加载失败');
    } finally {
      loading.value = false;
    }
  };
  const applyKeyword = (value: string): Promise<void> => {
    filters.keyword = value;
    return loadProducts(1);
  };
  const applyKeywordFromInputEvent = (event: KeyboardEvent): Promise<void> => {
    return applyKeyword(marketKeywordFromEvent(event, searchInput.value));
  };
  const selectCategory = (categoryId: number | undefined): Promise<void> => {
    filters.categoryId = categoryId;
    return loadProducts(1);
  };
  const resetFilters = (): Promise<void> => {
    searchInput.value = '';
    Object.assign(filters, {
      keyword: '',
      categoryId: undefined,
      billingMode: 'all',
      featuredOnly: false,
    });
    return loadProducts(1);
  };
  const openDetail = (productId: number): ReturnType<typeof router.push> =>
    router.push(`/market/products/${productId}`);
  const openDebug = (productId: number): ReturnType<typeof router.push> =>
    router.push({
      path: `/market/products/${productId}`,
      query: { tab: 'debug' },
    });

  onMounted(loadAll);
</script>

<style scoped lang="less">
  .market-header {
    align-items: center;
  }
  .market-search {
    width: min(480px, 42vw);
  }
  .market-category-strip {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    background: var(--surface);
    border: 1px solid var(--line);
  }
  .market-category-strip button {
    position: relative;
    display: grid;
    grid-template-columns: 40px minmax(0, 1fr);
    gap: 11px;
    align-items: center;
    min-height: 72px;
    padding: 11px 15px;
    color: var(--ink);
    background: transparent;
    border: 0;
    border-right: 1px solid var(--line);
    cursor: pointer;
    text-align: left;
  }
  .market-category-strip button:last-child {
    border-right: 0;
  }
  .market-category-strip button::after {
    position: absolute;
    right: 13px;
    bottom: -1px;
    left: 13px;
    height: 3px;
    background: var(--category-color, var(--accent));
    content: '';
    opacity: 0;
  }
  .market-category-strip button:hover {
    background: var(--canvas);
  }
  .market-category-strip button.active {
    background: var(--brand-blue-soft);
  }
  .market-category-strip button.active::after {
    opacity: 1;
  }
  .market-category-strip strong,
  .market-category-strip small {
    display: block;
  }
  .market-category-strip strong {
    overflow: hidden;
    font-size: 13px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .market-category-strip small {
    margin-top: 4px;
    color: var(--muted);
    font-size: 10px;
  }
  .category-icon {
    display: grid;
    width: 38px;
    height: 38px;
    place-items: center;
    border-radius: 4px;
  }
  .category-icon--all {
    color: var(--accent);
    background: var(--brand-blue-soft);
  }
  .market-filter-band {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    min-height: 58px;
    margin-top: 14px;
    padding: 9px 13px;
    background: var(--surface);
    border: 1px solid var(--line);
  }
  .filter-group,
  .filter-summary,
  .featured-filter {
    display: flex;
    align-items: center;
    gap: 11px;
  }
  .filter-label,
  .result-count,
  .featured-filter {
    color: var(--muted);
    font-size: 12px;
  }
  :deep(.billing-mode-select) {
    flex: 0 0 180px;
    width: 180px;
  }
  .result-count {
    white-space: nowrap;
  }
  .market-results {
    min-height: 430px;
    margin-top: 14px;
  }
  .results-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-height: 68px;
    padding: 12px 18px;
    background: var(--surface);
    border: 1px solid var(--line);
    border-bottom: 0;
  }
  .results-heading span {
    font-size: 15px;
    font-weight: 700;
  }
  .results-heading p {
    margin: 4px 0 0;
    color: var(--muted);
    font-size: 11px;
  }
  .market-product-list {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
  }
  .market-product-row {
    position: relative;
    display: flex;
    flex-direction: column;
    min-height: 342px;
    padding: 20px;
    background: var(--surface);
    border: 1px solid var(--line);
    border-top: 3px solid var(--category-color);
    border-radius: 6px;
    cursor: pointer;
    transition: border-color 0.18s ease, box-shadow 0.18s ease,
      transform 0.18s ease;
  }
  .market-product-row:hover {
    border-color: var(--accent-bright);
    transform: translateY(-2px);
  }
  .market-product-row:focus-visible {
    outline: 2px solid var(--accent);
    outline-offset: 2px;
  }
  .product-mark {
    display: grid;
    width: 52px;
    height: 52px;
    border: 1px solid var(--line);
    place-items: center;
    border-radius: 6px;
    font-size: 21px;
  }
  .product-card-head {
    display: grid;
    grid-template-columns: 52px minmax(0, 1fr);
    gap: 12px;
    align-items: center;
  }
  .product-summary {
    min-width: 0;
    margin-top: 16px;
  }
  .product-title-line,
  .product-meta,
  .product-actions {
    display: flex;
    align-items: center;
    gap: 8px;
  }
  .product-title-line h3 {
    margin: 0;
    overflow: hidden;
    font-size: 17px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .product-category {
    grid-column: 2;
    margin-top: 4px;
    color: var(--muted);
    font-size: 11px;
  }
  .product-summary > p {
    max-width: 720px;
    margin: 8px 0 11px;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.65;
  }
  .product-meta {
    flex-wrap: wrap;
  }
  .endpoint {
    max-width: 380px;
    padding: 5px 8px;
    color: var(--muted);
    background: var(--brand-blue-soft);
    border: 1px solid var(--line);
    overflow: hidden;
    font-size: 10px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .endpoint b {
    margin-right: 7px;
    color: var(--accent);
  }
  .product-commercials {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px 0;
    margin: 17px 0 0;
    padding: 13px 0;
    border-top: 1px solid var(--line);
    border-bottom: 1px solid var(--line);
  }
  .product-commercials div {
    min-width: 0;
    padding: 2px 10px 2px 0;
  }
  .product-commercials dt {
    color: var(--muted);
    font-size: 10px;
  }
  .product-commercials dd {
    margin: 7px 0 0;
    overflow: hidden;
    font-size: 12px;
    font-weight: 700;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .product-commercials .price {
    color: var(--warning);
    font-size: 16px;
  }
  .product-commercials small {
    margin-left: 2px;
    color: var(--muted);
    font-size: 9px;
  }
  .product-actions {
    justify-content: flex-end;
    margin-top: auto;
    padding-top: 17px;
  }
  .market-empty {
    display: grid;
    min-height: 390px;
    background: var(--surface);
    border: 1px solid var(--line);
    place-content: center;
    justify-items: center;
    gap: 12px;
  }
  .pagination-bar {
    display: flex;
    justify-content: flex-end;
    padding: 16px 2px 0;
  }
  @media (max-width: 1280px) {
    .market-product-list {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }
  @media (max-width: 980px) {
    .market-product-list {
      grid-template-columns: 1fr;
    }
  }
  @media (max-width: 720px) {
    .market-header {
      align-items: stretch;
    }
    .market-search {
      width: 100%;
    }
    .market-category-strip {
      display: flex;
      overflow-x: auto;
    }
    .market-category-strip button {
      flex: 0 0 180px;
    }
    .market-filter-band {
      align-items: flex-start;
      flex-direction: column;
    }
    .product-mark {
      display: none;
    }
    .product-card-head {
      grid-template-columns: 1fr;
    }
    .product-category {
      grid-column: 1;
    }
  }
</style>
