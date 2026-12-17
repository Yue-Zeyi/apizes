<template>
  <section>
    <header class="page-header">
      <div>
        <span class="page-kicker">接口商品管理</span>
        <h2>API 商品管理</h2>
        <p>维护商品分类、展示内容、调用协议、价格套餐与上游路由。</p>
      </div>
      <div class="header-actions">
        <a-button @click="openCategoryManager">
          <icon-apps /> 分类管理
        </a-button>
        <a-button type="primary" @click="router.push('/admin/products/new')">
          <icon-plus /> 新建商品
        </a-button>
      </div>
    </header>

    <div class="product-admin-filters">
      <a-input-search
        v-model="keyword"
        class="product-filter-search"
        placeholder="搜索商品名称或编码"
        allow-clear
        search-button
        @search="applyFilters"
        @clear="applyFilters"
      />
      <a-select
        v-model="categoryFilter"
        class="product-filter-select"
        placeholder="全部分类"
        allow-clear
        @change="applyFilters"
      >
        <a-option
          v-for="category in options.categories"
          :key="category.id"
          :value="category.id"
        >
          {{ category.name }}
        </a-option>
      </a-select>
      <a-select
        v-model="statusFilter"
        class="product-filter-select"
        @change="applyFilters"
      >
        <a-option value="all">全部状态</a-option>
        <a-option value="active">已上架</a-option>
        <a-option value="draft">草稿</a-option>
        <a-option value="inactive">已下架</a-option>
      </a-select>
      <span>{{ total }} 个商品</span>
      <a-tooltip content="刷新">
        <a-button shape="circle" aria-label="刷新商品" @click="loadAll">
          <icon-refresh />
        </a-button>
      </a-tooltip>
    </div>

    <section class="content-band">
      <a-table
        :data="products"
        :loading="loading"
        :pagination="false"
        :scroll="{ x: 1050 }"
        row-key="id"
      >
        <template #columns>
          <a-table-column title="商品" :width="260">
            <template #cell="{ record }">
              <div class="product-primary">
                <span
                  class="product-category-swatch"
                  :style="{
                    backgroundColor: record.category
                      ? categoryBackgroundColor(record.category.color)
                      : '#98A2AD',
                  }"
                ></span>
                <div>
                  <strong>{{ record.name }}</strong>
                  <span class="mono"
                    >{{ record.code }} · {{ record.version }}</span
                  >
                </div>
              </div>
            </template>
          </a-table-column>
          <a-table-column title="分类" :width="140">
            <template #cell="{ record }">
              {{ record.category?.name || '未分类' }}
            </template>
          </a-table-column>
          <a-table-column title="平台调用" :width="280">
            <template #cell="{ record }">
              <div class="endpoint-cell mono">
                <a-tag>{{ record.http_method || 'POST' }}</a-tag>
                <span>{{ record.endpoint }}</span>
              </div>
            </template>
          </a-table-column>
          <a-table-column title="计费" :width="150">
            <template #cell="{ record }">
              <strong>{{ formatMoney(record.default_retail_price) }}</strong>
              <span class="subtext">{{
                billingLabel(record.billing_mode)
              }}</span>
            </template>
          </a-table-column>
          <a-table-column title="推荐" :width="80">
            <template #cell="{ record }">
              <a-tag :color="record.is_featured ? 'orange' : 'gray'">
                {{ record.is_featured ? '是' : '否' }}
              </a-tag>
            </template>
          </a-table-column>
          <a-table-column title="状态" :width="100">
            <template #cell="{ record }">
              <a-tag :color="statusColor(record.status)">
                {{ statusLabel(record.status) }}
              </a-tag>
            </template>
          </a-table-column>
          <a-table-column title="操作" :width="120" fixed="right">
            <template #cell="{ record }">
              <a-button
                type="text"
                @click="router.push(`/admin/products/${record.id}/edit`)"
              >
                <icon-edit /> 配置
              </a-button>
            </template>
          </a-table-column>
        </template>
        <template #empty>
          <div class="empty-wrap"><a-empty description="暂无商品" /></div>
        </template>
      </a-table>
      <div v-if="total > products.length" class="pagination-bar">
        <a-pagination
          :total="total"
          :page-size="20"
          simple
          @change="loadProducts"
        />
      </div>
    </section>

    <a-drawer
      v-model:visible="categoryManagerVisible"
      width="min(760px, 100vw)"
      :footer="false"
      unmount-on-close
    >
      <template #title>商品分类管理</template>
      <div class="drawer-toolbar">
        <p>分类只影响商品发现和展示，不改变历史订单与调用。</p>
        <a-button type="primary" @click="openCategory()">
          <icon-plus /> 新建分类
        </a-button>
      </div>
      <a-table
        :data="categories"
        :loading="categoryLoading"
        :pagination="false"
        row-key="id"
      >
        <template #columns>
          <a-table-column title="分类" :width="230">
            <template #cell="{ record }">
              <div class="category-primary">
                <span
                  :style="{
                    backgroundColor: categoryBackgroundColor(record.color),
                    color: categoryForegroundColor(record.color),
                  }"
                >
                  <component :is="record.icon" />
                </span>
                <div>
                  <strong>{{ record.name }}</strong>
                  <small class="mono">{{ record.code }}</small>
                </div>
              </div>
            </template>
          </a-table-column>
          <a-table-column
            title="商品数"
            data-index="products_count"
            :width="90"
          />
          <a-table-column title="排序" data-index="sort_order" :width="80" />
          <a-table-column title="状态" :width="90">
            <template #cell="{ record }">
              <a-tag :color="record.status === 'active' ? 'green' : 'gray'">
                {{ record.status === 'active' ? '启用' : '停用' }}
              </a-tag>
            </template>
          </a-table-column>
          <a-table-column title="操作" :width="90">
            <template #cell="{ record }">
              <a-button type="text" @click="openCategory(record)">
                <icon-edit /> 编辑
              </a-button>
            </template>
          </a-table-column>
        </template>
      </a-table>
    </a-drawer>

    <a-modal
      v-model:visible="categoryEditVisible"
      :title="categoryEditingId ? '编辑分类' : '新建分类'"
      width="min(520px, calc(100vw - 32px))"
      :footer="false"
      unmount-on-close
    >
      <a-form :model="categoryForm" class="category-form" layout="vertical">
        <a-grid :cols="2" :col-gap="12">
          <a-grid-item>
            <a-form-item label="分类编码" required>
              <a-input
                v-model="categoryForm.code"
                :disabled="Boolean(categoryEditingId)"
                placeholder="logistics"
              />
            </a-form-item>
          </a-grid-item>
          <a-grid-item>
            <a-form-item label="分类名称" required>
              <a-input v-model="categoryForm.name" placeholder="物流服务" />
            </a-form-item>
          </a-grid-item>
        </a-grid>
        <a-form-item label="分类说明">
          <a-textarea
            v-model="categoryForm.description"
            :auto-size="{ minRows: 2, maxRows: 4 }"
          />
        </a-form-item>
        <a-grid :cols="2" :col-gap="12">
          <a-grid-item>
            <a-form-item label="图标" required>
              <a-select v-model="categoryForm.icon">
                <a-option
                  v-for="icon in categoryIcons"
                  :key="icon"
                  :value="icon"
                >
                  {{ icon }}
                </a-option>
              </a-select>
            </a-form-item>
          </a-grid-item>
          <a-grid-item>
            <a-form-item label="展示颜色" required>
              <div class="color-control">
                <input
                  v-model="categoryForm.color"
                  type="color"
                  aria-label="选择分类颜色"
                />
                <a-input v-model="categoryForm.color" class="mono" />
              </div>
            </a-form-item>
          </a-grid-item>
        </a-grid>
        <a-grid :cols="2" :col-gap="12">
          <a-grid-item>
            <a-form-item label="展示排序" required>
              <a-input-number v-model="categoryForm.sort_order" long />
            </a-form-item>
          </a-grid-item>
          <a-grid-item>
            <a-form-item label="状态" required>
              <a-select v-model="categoryForm.status">
                <a-option value="active">启用</a-option>
                <a-option value="inactive">停用</a-option>
              </a-select>
            </a-form-item>
          </a-grid-item>
        </a-grid>
      </a-form>
      <div class="modal-actions">
        <a-button @click="categoryEditVisible = false">取消</a-button>
        <a-button
          type="primary"
          :loading="savingCategory"
          @click="saveCategory"
        >
          <icon-save /> 保存分类
        </a-button>
      </div>
    </a-modal>
  </section>
</template>

<script setup lang="ts">
  import { onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { useRouter } from 'vue-router';
  import { request } from '../api/client';
  import type {
    ApiCategory,
    ApiProduct,
    PageData,
    ProductOptionsData,
  } from '../types';
  import { apiErrorMessage } from '../utils/admin-forms';
  import { billingLabel, formatMoney } from '../utils/billing';
  import {
    categoryBackgroundColor,
    categoryForegroundColor,
  } from '../utils/market';

  type AdminCategory = ApiCategory & { products_count?: number };

  const router = useRouter();
  const loading = ref(false);
  const products = ref<ApiProduct[]>([]);
  const total = ref(0);
  const keyword = ref('');
  const categoryFilter = ref<number>();
  const statusFilter = ref('all');
  const options = reactive<ProductOptionsData>({
    categories: [],
    products: [],
  });
  const categoryManagerVisible = ref(false);
  const categoryEditVisible = ref(false);
  const categoryLoading = ref(false);
  const savingCategory = ref(false);
  const categoryEditingId = ref<number>();
  const categories = ref<AdminCategory[]>([]);
  const categoryForm = reactive({
    code: '',
    name: '',
    description: '',
    icon: 'icon-apps',
    color: '#0F62FE',
    sort_order: 0,
    status: 'active',
  });
  const categoryIcons = [
    'icon-apps',
    'icon-safe',
    'icon-cloud',
    'icon-robot',
    'icon-storage',
    'icon-location',
    'icon-code',
    'icon-building',
    'icon-user-group',
    'icon-public',
  ];

  const statusLabel = (status: string): string =>
    ({ active: '已上架', draft: '草稿', inactive: '已下架' }[status] ||
    '状态未知');
  const statusColor = (status: string): string =>
    ({ active: 'green', draft: 'orange', inactive: 'gray' }[status] || 'gray');

  const loadProducts = async (page = 1): Promise<void> => {
    loading.value = true;
    try {
      const response = await request<PageData<ApiProduct>>({
        url: '/admin/v1/products',
        params: {
          page,
          keyword: keyword.value.trim() || undefined,
          category_id: categoryFilter.value,
          status: statusFilter.value === 'all' ? undefined : statusFilter.value,
        },
      });
      products.value = response.data;
      total.value = response.total || response.data.length;
    } catch (error) {
      Message.error(apiErrorMessage(error, '商品列表加载失败'));
    } finally {
      loading.value = false;
    }
  };
  const applyFilters = (): void => {
    loadProducts(1);
  };
  const loadOptions = async (): Promise<void> => {
    Object.assign(
      options,
      await request<ProductOptionsData>({ url: '/admin/v1/product-options' })
    );
  };
  const loadAll = async (): Promise<void> => {
    await Promise.all([loadProducts(), loadOptions()]);
  };
  const loadCategories = async (): Promise<void> => {
    categoryLoading.value = true;
    try {
      const response = await request<PageData<AdminCategory>>({
        url: '/admin/v1/categories',
        params: { page_size: 100 },
      });
      categories.value = response.data;
    } catch (error) {
      Message.error(apiErrorMessage(error, '分类列表加载失败'));
    } finally {
      categoryLoading.value = false;
    }
  };
  const openCategoryManager = (): void => {
    categoryManagerVisible.value = true;
    loadCategories();
  };
  const openCategory = (category?: AdminCategory): void => {
    categoryEditingId.value = category?.id;
    Object.assign(categoryForm, {
      code: category?.code || '',
      name: category?.name || '',
      description: category?.description || '',
      icon: category?.icon || 'icon-apps',
      color: category?.color || '#0F62FE',
      sort_order: category?.sort_order || 0,
      status: category?.status || 'active',
    });
    categoryEditVisible.value = true;
  };
  const saveCategory = async (): Promise<void> => {
    if (!categoryForm.code.trim() || !categoryForm.name.trim()) {
      Message.warning('请填写分类编码和名称');
      return;
    }
    savingCategory.value = true;
    try {
      await request({
        url: categoryEditingId.value
          ? `/admin/v1/categories/${categoryEditingId.value}`
          : '/admin/v1/categories',
        method: categoryEditingId.value ? 'put' : 'post',
        data: {
          ...categoryForm,
          code: categoryForm.code.trim(),
          name: categoryForm.name.trim(),
          description: categoryForm.description.trim() || null,
          color: categoryForm.color.toUpperCase(),
        },
      });
      Message.success('分类已保存');
      categoryEditVisible.value = false;
      await Promise.all([loadCategories(), loadOptions(), loadProducts()]);
    } catch (error) {
      Message.error(apiErrorMessage(error, '分类保存失败'));
    } finally {
      savingCategory.value = false;
    }
  };

  onMounted(loadAll);
</script>

<style scoped lang="less">
  .header-actions,
  .product-admin-filters,
  .product-primary,
  .endpoint-cell,
  .drawer-toolbar,
  .category-primary,
  .color-control {
    display: flex;
    align-items: center;
  }
  .header-actions {
    gap: 9px;
  }
  .product-admin-filters {
    gap: 10px;
    min-height: 56px;
    margin-bottom: 14px;
    padding: 9px 12px;
    background: var(--color-bg-2);
    border: 1px solid var(--color-border-1);
  }
  .product-admin-filters :deep(.product-filter-search) {
    flex: 0 0 280px;
    width: 280px;
  }
  :deep(.product-filter-select) {
    flex: 0 0 170px;
    width: 170px;
  }
  .product-admin-filters > span {
    flex: 1;
    color: var(--color-text-3);
    font-size: 12px;
    text-align: right;
    white-space: nowrap;
  }
  .product-primary {
    gap: 10px;
  }
  .product-category-swatch {
    width: 7px;
    height: 38px;
    border-radius: 2px;
  }
  .product-primary strong,
  .product-primary span,
  .category-primary strong,
  .category-primary small,
  .subtext {
    display: block;
  }
  .product-primary span,
  .subtext {
    margin-top: 4px;
    color: var(--color-text-3);
    font-size: 11px;
  }
  .endpoint-cell {
    gap: 8px;
  }
  .endpoint-cell > span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .drawer-toolbar {
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 14px;
  }
  .drawer-toolbar p {
    margin: 0;
    color: var(--color-text-3);
  }
  .category-primary {
    gap: 10px;
  }
  .category-primary > span {
    display: grid;
    width: 34px;
    height: 34px;
    place-items: center;
    border-radius: 4px;
  }
  .category-primary small {
    margin-top: 3px;
    color: var(--color-text-3);
  }
  .color-control {
    gap: 8px;
  }
  .color-control input[type='color'] {
    width: 38px;
    height: 32px;
    padding: 1px;
    background: var(--color-bg-popup);
    border: 1px solid var(--color-border-1);
    cursor: pointer;
  }
  @media (max-width: 760px) {
    .page-header,
    .product-admin-filters {
      align-items: stretch;
      flex-direction: column;
    }
    .header-actions > * {
      flex: 1;
    }
    .product-admin-filters :deep(.product-filter-search),
    .product-admin-filters :deep(.product-filter-select) {
      flex: 0 0 auto;
      width: 100%;
    }
    .product-admin-filters > span {
      text-align: left;
    }
    .category-form :deep(.arco-grid) {
      display: block;
    }
    .category-form :deep(.arco-grid-item) {
      width: 100%;
    }
  }
</style>
