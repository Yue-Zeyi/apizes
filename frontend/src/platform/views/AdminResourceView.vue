<template>
  <section>
    <header class="page-header"
      ><div
        ><span class="page-kicker">后台管理</span><h2>{{ config.title }}</h2
        ><p>{{ config.description }}</p></div
      ><a-button v-if="canCreateCurrent" type="primary" @click="openCreate"
        ><icon-plus />新建{{ activeSingular }}</a-button
      ></header
    >
    <div v-if="resource === 'providers'" class="resource-tabs"
      ><a-radio-group v-model="providerTab" type="button"
        ><a-radio value="providers">供应商</a-radio
        ><a-radio value="credentials">访问凭证</a-radio
        ><a-radio value="routes">商品路由</a-radio></a-radio-group
      ></div
    >
    <div v-if="resource === 'packages'" class="resource-tabs"
      ><a-radio-group v-model="packageTab" type="button"
        ><a-radio value="packages">套餐定义</a-radio
        ><a-radio value="package-orders">套餐订单</a-radio
        ><a-radio value="user-packages">用户套餐</a-radio
        ><a-radio value="quota-ledger">额度流水</a-radio></a-radio-group
      ></div
    >
    <div v-if="resource === 'payouts'" class="resource-tabs"
      ><a-radio-group v-model="financeTab" type="button"
        ><a-radio value="payouts">提现审核</a-radio
        ><a-radio value="commissions">佣金流水</a-radio
        ><a-radio value="recharges">充值订单</a-radio></a-radio-group
      ></div
    >
    <div class="content-band"
      ><header class="band-header"
        ><h3>{{ activeTitle }}</h3
        ><a-button @click="load()"><icon-refresh />刷新</a-button></header
      >
      <a-table
        :loading="loading"
        :data="rows"
        :pagination="false"
        :scroll="{ x: 980 }"
        row-key="id"
      >
        <template #columns>
          <a-table-column
            v-for="column in activeColumns"
            :key="column.key"
            :title="column.title"
            :width="column.width"
          >
            <template #cell="{ record }">
              <a-tag
                v-if="column.tag"
                :color="tagColor(String(record[column.key] || ''))"
                >{{ display(record, column.key) }}</a-tag
              >
              <span v-else-if="column.money">{{
                formatMoney(String(record[column.key] || 0))
              }}</span>
              <span v-else :class="{ mono: column.mono }">{{
                display(record, column.key)
              }}</span>
            </template>
          </a-table-column>
          <a-table-column
            v-if="hasActions"
            title="操作"
            :width="150"
            fixed="right"
            ><template #cell="{ record }">
              <a-button
                v-if="resource === 'users'"
                type="text"
                @click="toggleUser(record)"
                >{{ record.status === 'active' ? '冻结' : '启用' }}</a-button
              >
              <a-popconfirm
                v-else-if="
                  resource === 'payouts' &&
                  financeTab === 'payouts' &&
                  record.status !== 'paid'
                "
                content="确认已完成线下打款？"
                @ok="markPaid(record)"
                ><a-button type="text">标记已打款</a-button></a-popconfirm
              >
              <template
                v-else-if="
                  resource === 'packages' && packageTab === 'package-orders'
                "
              >
                <a-button
                  v-if="record.status === 'pending'"
                  type="text"
                  @click="openOperation('confirm', record)"
                  >确认支付</a-button
                >
                <a-button
                  v-else-if="record.status === 'paid'"
                  type="text"
                  status="danger"
                  @click="openOperation('refund', record)"
                  >整单退款</a-button
                >
              </template>
              <a-button
                v-else-if="
                  resource === 'packages' &&
                  packageTab === 'user-packages' &&
                  record.status === 'active'
                "
                type="text"
                @click="openOperation('adjust', record)"
                >调整额度</a-button
              >
              <a-button
                v-else-if="resource === 'calls' && record.status === 'success'"
                type="text"
                status="danger"
                @click="openOperation('call-refund', record)"
                >退款</a-button
              >
              <a-button
                v-else-if="
                  resource === 'payouts' &&
                  financeTab === 'recharges' &&
                  record.status === 'paid'
                "
                type="text"
                status="danger"
                @click="openOperation('recharge-refund', record)"
                >退款</a-button
              >
              <template
                v-else-if="
                  resource === 'providers' && providerTab === 'credentials'
                "
              >
                <a-button type="text" @click="openEdit(record)"
                  ><icon-edit />编辑</a-button
                >
                <a-popconfirm
                  content="删除后，关联路由将自动解除此凭证。确认删除？"
                  :ok-button-props="{ status: 'danger' }"
                  @ok="deleteCredential(record)"
                  ><a-button type="text" status="danger"
                    ><icon-delete />删除</a-button
                  ></a-popconfirm
                >
              </template>
              <a-button
                v-else-if="canCreateCurrent"
                type="text"
                @click="openEdit(record)"
                ><icon-edit />编辑</a-button
              >
            </template></a-table-column
          >
        </template>
        <template #empty
          ><div class="empty-wrap"><a-empty description="暂无数据" /></div
        ></template>
      </a-table>
      <div v-if="total > rows.length" class="pagination-bar"
        ><a-pagination
          :total="total"
          :page-size="20"
          simple
          @change="changePage"
      /></div>
    </div>

    <a-modal
      v-model:visible="editVisible"
      :title="`${editingId ? '编辑' : '新建'}${activeSingular}`"
      :ok-loading="saving"
      @ok="save"
    >
      <a-form :model="form" layout="vertical">
        <template v-if="resource === 'products'">
          <a-form-item label="商品编码" required
            ><a-input
              v-model="form.code"
              :disabled="Boolean(editingId)"
              placeholder="logistics.query" /></a-form-item
          ><a-form-item label="商品名称" required
            ><a-input v-model="form.name"
          /></a-form-item>
          <a-grid :cols="2" :col-gap="12"
            ><a-grid-item
              ><a-form-item label="版本"
                ><a-input v-model="form.version" /></a-form-item></a-grid-item
            ><a-grid-item
              ><a-form-item label="单价"
                ><a-input
                  v-model="form.default_retail_price"
                  placeholder="0.000000"
                  long /></a-form-item></a-grid-item
          ></a-grid>
          <a-form-item label="对外路径"
            ><a-input
              v-model="form.endpoint"
              placeholder="/api/v1/..." /></a-form-item
          ><a-form-item label="计费模式"
            ><a-select v-model="form.billing_mode"
              ><a-option value="balance_only">仅余额</a-option
              ><a-option value="package_first">套餐优先</a-option
              ><a-option value="package_only">仅套餐</a-option></a-select
            ></a-form-item
          ><a-form-item label="状态"
            ><a-select v-model="form.status"
              ><a-option value="draft">草稿</a-option
              ><a-option value="active">启用</a-option
              ><a-option value="inactive">停用</a-option></a-select
            ></a-form-item
          >
        </template>
        <template
          v-else-if="resource === 'packages' && packageTab === 'packages'"
        >
          <a-form-item label="套餐编码"
            ><a-input
              v-model="form.code"
              :disabled="Boolean(editingId)" /></a-form-item
          ><a-form-item label="套餐名称"
            ><a-input v-model="form.name" /></a-form-item
          ><a-form-item label="绑定商品" required
            ><a-select v-model="form.product_id" placeholder="选择商品">
              <a-option
                v-for="product in productOptions"
                :key="product.id"
                :value="product.id"
                >{{ product.name }} · {{ product.code }}</a-option
              >
            </a-select>
          </a-form-item>
          <a-grid :cols="3" :col-gap="10"
            ><a-grid-item
              ><a-form-item label="售价"
                ><a-input
                  v-model="form.sale_price"
                  placeholder="0.000000" /></a-form-item></a-grid-item
            ><a-grid-item
              ><a-form-item label="次数"
                ><a-input-number
                  v-model="form.total_units"
                  :min="1" /></a-form-item></a-grid-item
            ><a-grid-item
              ><a-form-item label="有效天数"
                ><a-input-number
                  v-model="form.validity_days"
                  :min="1" /></a-form-item></a-grid-item></a-grid
          ><a-form-item label="状态"
            ><a-select v-model="form.status"
              ><a-option value="draft">草稿</a-option
              ><a-option value="active">启用</a-option
              ><a-option value="inactive">停用</a-option></a-select
            ></a-form-item
          >
        </template>
        <template
          v-else-if="resource === 'providers' && providerTab === 'providers'"
        >
          <a-form-item label="供应商编码"
            ><a-input
              v-model="form.code"
              :disabled="Boolean(editingId)" /></a-form-item
          ><a-form-item label="供应商名称"
            ><a-input v-model="form.name" /></a-form-item
          ><a-form-item label="基础 URL"
            ><a-input v-model="form.base_url" /></a-form-item
          ><a-form-item label="状态"
            ><a-select v-model="form.status"
              ><a-option value="active">启用</a-option
              ><a-option value="inactive">停用</a-option></a-select
            ></a-form-item
          >
        </template>
        <template
          v-else-if="resource === 'providers' && providerTab === 'credentials'"
        >
          <a-form-item label="供应商 ID" required
            ><a-input-number v-model="form.provider_id" :min="1" long
          /></a-form-item>
          <a-form-item label="凭证名称" required
            ><a-input v-model="form.name" placeholder="生产环境主账号"
          /></a-form-item>
          <a-form-item label="密钥配置" :required="!editingId">
            <a-textarea
              v-model="form.credentialsText"
              :auto-size="{ minRows: 4, maxRows: 8 }"
              placeholder="app_key=...&#10;app_secret=..."
            />
          </a-form-item>
          <a-form-item label="状态"
            ><a-select v-model="form.status"
              ><a-option value="active">启用</a-option
              ><a-option value="inactive">停用</a-option></a-select
            ></a-form-item
          >
        </template>
        <template
          v-else-if="resource === 'providers' && providerTab === 'routes'"
        >
          <a-form-item label="商品 ID"
            ><a-input-number
              v-model="form.product_id"
              :min="1"
              long /></a-form-item
          ><a-form-item label="供应商 ID"
            ><a-input-number
              v-model="form.provider_id"
              :min="1"
              long /></a-form-item
          ><a-grid :cols="2" :col-gap="12"
            ><a-grid-item
              ><a-form-item label="优先级"
                ><a-input-number
                  v-model="form.priority"
                  :min="1" /></a-form-item></a-grid-item
            ><a-grid-item
              ><a-form-item label="成本价"
                ><a-input
                  v-model="form.cost_price"
                  placeholder="0.000000" /></a-form-item></a-grid-item></a-grid
          ><a-form-item label="超时毫秒"
            ><a-input-number
              v-model="form.timeout_ms"
              :min="100"
              :max="60000"
              long /></a-form-item
          ><a-form-item label="状态"
            ><a-select v-model="form.status"
              ><a-option value="active">启用</a-option
              ><a-option value="inactive">停用</a-option></a-select
            ></a-form-item
          >
        </template>
      </a-form>
    </a-modal>

    <a-modal
      v-model:visible="operationVisible"
      :title="operationTitle"
      :ok-loading="saving"
      :ok-button-props="{
        status:
          operationType === 'refund' ||
          operationType === 'call-refund' ||
          operationType === 'recharge-refund' ||
          (operationType === 'adjust' && Number(operationForm.units) < 0)
            ? 'danger'
            : 'normal',
      }"
      @ok="submitOperation"
    >
      <a-form :model="operationForm" layout="vertical">
        <template v-if="operationType === 'confirm'">
          <a-form-item label="第三方交易号" required
            ><a-input
              v-model="operationForm.external_trade_no"
              placeholder="支付渠道唯一交易号"
          /></a-form-item>
          <a-form-item label="支付手续费"
            ><a-input
              v-model="operationForm.payment_fee"
              placeholder="0.000000"
              long
          /></a-form-item>
        </template>
        <template
          v-else-if="
            operationType === 'refund' ||
            operationType === 'call-refund' ||
            operationType === 'recharge-refund'
          "
        >
          <a-alert type="warning">{{ refundNotice }}</a-alert>
          <a-form-item label="退款原因" required class="operation-reason"
            ><a-textarea
              v-model="operationForm.reason"
              :max-length="500"
              show-word-limit
          /></a-form-item>
        </template>
        <template v-else>
          <a-form-item label="调整次数" required
            ><a-input-number v-model="operationForm.units" long
          /></a-form-item>
          <a-form-item label="调整原因" required
            ><a-textarea
              v-model="operationForm.reason"
              :max-length="500"
              show-word-limit
          /></a-form-item>
        </template>
      </a-form>
    </a-modal>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref, watch } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { useRoute } from 'vue-router';
  import { request } from '../api/client';
  import type { PageData } from '../types';
  import { formatMoney, toMoney6 } from '../utils/billing';
  import { fieldLabel } from '../utils/labels';
  import {
    operationEndpoint,
    type AdminOperationType,
  } from '../utils/admin-operations';

  interface Column {
    key: string;
    title: string;
    width?: number;
    money?: boolean;
    mono?: boolean;
    tag?: boolean;
  }
  interface ResourceConfig {
    title: string;
    singular: string;
    description: string;
    canCreate: boolean;
    columns: Column[];
  }
  type Row = Record<string, unknown> & { id: number; status?: string };
  interface AdminForm {
    code?: string;
    name?: string;
    version?: string;
    endpoint?: string;
    default_retail_price?: string;
    billing_mode?: string;
    status?: string;
    product_id?: number;
    sale_price?: string;
    total_units?: number;
    validity_days?: number;
    base_url?: string;
    provider_id?: number;
    priority?: number;
    cost_price?: string;
    timeout_ms?: number;
    credentialsText?: string;
  }
  type ProviderTab = 'providers' | 'credentials' | 'routes';
  type PackageTab =
    | 'packages'
    | 'package-orders'
    | 'user-packages'
    | 'quota-ledger';
  type FinanceTab = 'payouts' | 'commissions' | 'recharges';
  interface OperationForm {
    external_trade_no?: string;
    payment_fee?: string;
    units?: number;
    reason?: string;
  }
  const route = useRoute();
  const resource = computed(() => String(route.meta.resource));
  const providerTab = ref<ProviderTab>('providers');
  const packageTab = ref<PackageTab>('packages');
  const financeTab = ref<FinanceTab>('payouts');
  const rows = ref<Row[]>([]);
  const total = ref(0);
  const loading = ref(false);
  const saving = ref(false);
  const editVisible = ref(false);
  const editingId = ref<number | null>(null);
  const form = reactive<AdminForm>({});
  const operationVisible = ref(false);
  const operationType = ref<AdminOperationType>('confirm');
  const operationRow = ref<Row | null>(null);
  const operationForm = reactive<OperationForm>({});
  const productOptions = ref<{ id: number; name: string; code: string }[]>([]);
  const configs: Record<string, ResourceConfig> = {
    products: {
      title: 'API 商品管理',
      singular: '商品',
      description: '维护对外路径、零售价和三种计费模式。',
      canCreate: true,
      columns: [
        { key: 'id', title: 'ID', width: 70 },
        { key: 'name', title: '商品', width: 150 },
        { key: 'code', title: '编码', mono: true, width: 180 },
        { key: 'endpoint', title: '路径', mono: true, width: 230 },
        { key: 'billing_mode', title: '计费模式', tag: true, width: 120 },
        { key: 'default_retail_price', title: '单价', money: true, width: 110 },
        { key: 'status', title: '状态', tag: true, width: 90 },
      ],
    },
    packages: {
      title: 'API 套餐管理',
      singular: '套餐',
      description: '每个次数包只绑定一个 API 商品。',
      canCreate: true,
      columns: [
        { key: 'id', title: 'ID', width: 70 },
        { key: 'name', title: '套餐', width: 190 },
        { key: 'code', title: '编码', mono: true, width: 180 },
        { key: 'product_id', title: '商品 ID' },
        { key: 'sale_price', title: '售价', money: true },
        { key: 'total_units', title: '次数' },
        { key: 'validity_days', title: '有效天数' },
        { key: 'status', title: '状态', tag: true },
      ],
    },
    providers: {
      title: '供应商与路由',
      singular: '供应商',
      description: '配置上游状态、采购成本、优先级与调用超时。',
      canCreate: true,
      columns: [
        { key: 'id', title: 'ID', width: 70 },
        { key: 'name', title: '供应商' },
        { key: 'code', title: '编码', mono: true },
        { key: 'base_url', title: '基础 URL', mono: true },
        { key: 'health_status', title: '健康', tag: true },
        { key: 'status', title: '状态', tag: true },
      ],
    },
    users: {
      title: '用户与权限',
      singular: '用户',
      description: '统一用户表通过多角色关联获得权限。',
      canCreate: false,
      columns: [
        { key: 'id', title: 'ID', width: 70 },
        { key: 'username', title: '用户名' },
        { key: 'email', title: '邮箱' },
        { key: 'roles', title: '角色' },
        { key: 'referral_code', title: '推广码', mono: true },
        { key: 'status', title: '状态', tag: true },
        { key: 'created_at', title: '注册时间' },
      ],
    },
    calls: {
      title: '调用监控',
      singular: '调用',
      description: '默认只查询最近七天，避免明细表无边界扫描。',
      canCreate: false,
      columns: [
        { key: 'request_id', title: '请求 ID', mono: true, width: 220 },
        { key: 'user_id', title: '用户' },
        { key: 'billing_source', title: '计费', tag: true },
        { key: 'result_code', title: '结果', tag: true },
        { key: 'selling_amount', title: '销售额', money: true },
        { key: 'provider_cost', title: '成本', money: true },
        { key: 'platform_profit', title: '毛利', money: true },
        { key: 'created_at', title: '时间', width: 190 },
      ],
    },
    payouts: {
      title: '财务与提现',
      singular: '提现',
      description: '审核推广佣金提现，确认打款后完成结算。',
      canCreate: false,
      columns: [
        { key: 'request_no', title: '申请单', mono: true },
        { key: 'user_id', title: '用户' },
        { key: 'amount', title: '金额', money: true },
        { key: 'payout_method', title: '方式' },
        { key: 'payout_account_masked', title: '账户' },
        { key: 'status', title: '状态', tag: true },
        { key: 'created_at', title: '申请时间' },
      ],
    },
  };
  const config = computed(() => configs[resource.value]);
  const routeColumns: Column[] = [
    { key: 'id', title: 'ID', width: 70 },
    { key: 'product_id', title: '商品 ID' },
    { key: 'provider_id', title: '供应商 ID' },
    { key: 'priority', title: '优先级' },
    { key: 'cost_price', title: '成本', money: true },
    { key: 'timeout_ms', title: '超时 ms' },
    { key: 'status', title: '状态', tag: true },
  ];
  const credentialColumns: Column[] = [
    { key: 'id', title: 'ID', width: 70 },
    { key: 'provider_id', title: '供应商 ID', width: 110 },
    { key: 'name', title: '凭证名称', width: 180 },
    { key: 'credential_keys', title: '配置字段', mono: true, width: 260 },
    { key: 'status', title: '状态', tag: true, width: 90 },
    { key: 'updated_at', title: '更新时间', width: 190 },
  ];
  const packageOrderColumns: Column[] = [
    { key: 'order_no', title: '订单号', mono: true, width: 210 },
    { key: 'user_id', title: '用户', width: 80 },
    { key: 'package_name_snapshot', title: '套餐', width: 180 },
    { key: 'total_units', title: '次数', width: 90 },
    { key: 'total_amount', title: '实付', money: true, width: 110 },
    { key: 'payment_method', title: '支付方式', width: 100 },
    { key: 'status', title: '状态', tag: true, width: 90 },
    { key: 'created_at', title: '下单时间', width: 190 },
  ];
  const userPackageColumns: Column[] = [
    { key: 'entitlement_no', title: '套餐实例', mono: true, width: 210 },
    { key: 'user_id', title: '用户', width: 80 },
    { key: 'package_name_snapshot', title: '套餐', width: 180 },
    { key: 'total_units', title: '总次数', width: 90 },
    { key: 'available_units', title: '可用', width: 90 },
    { key: 'reserved_units', title: '预占', width: 90 },
    { key: 'consumed_units', title: '已用', width: 90 },
    { key: 'expires_at', title: '到期时间', width: 190 },
    { key: 'status', title: '状态', tag: true, width: 90 },
  ];
  const quotaLedgerColumns: Column[] = [
    { key: 'id', title: '流水 ID', width: 90 },
    { key: 'user_package_id', title: '套餐实例 ID', width: 120 },
    { key: 'entry_type', title: '类型', tag: true, width: 100 },
    { key: 'units', title: '变动次数', width: 100 },
    { key: 'available_before', title: '操作前可用', width: 110 },
    { key: 'available_after', title: '操作后可用', width: 110 },
    { key: 'reason', title: '原因', width: 220 },
    { key: 'created_at', title: '时间', width: 190 },
  ];
  const commissionColumns: Column[] = [
    { key: 'id', title: '流水 ID', width: 90 },
    { key: 'beneficiary_user_id', title: '推广用户', width: 100 },
    { key: 'source_user_id', title: '消费用户', width: 100 },
    { key: 'source_call_id', title: '调用 ID', width: 100 },
    { key: 'level', title: '层级', width: 80 },
    { key: 'base_amount', title: '计佣基数', money: true, width: 120 },
    { key: 'rate', title: '比例', width: 90 },
    { key: 'amount', title: '佣金', money: true, width: 110 },
    { key: 'status', title: '状态', tag: true, width: 90 },
    { key: 'created_at', title: '时间', width: 190 },
  ];
  const rechargeColumns: Column[] = [
    { key: 'order_no', title: '充值订单', mono: true, width: 210 },
    { key: 'user_id', title: '用户', width: 80 },
    { key: 'amount', title: '金额', money: true, width: 120 },
    { key: 'payment_method', title: '支付方式', width: 100 },
    { key: 'external_trade_no', title: '交易号', mono: true, width: 210 },
    { key: 'status', title: '状态', tag: true, width: 90 },
    { key: 'paid_at', title: '支付时间', width: 190 },
  ];
  const activeColumns = computed(() => {
    if (resource.value === 'providers') {
      if (providerTab.value === 'routes') return routeColumns;
      if (providerTab.value === 'credentials') return credentialColumns;
    }
    if (resource.value === 'packages') {
      if (packageTab.value === 'package-orders') return packageOrderColumns;
      if (packageTab.value === 'user-packages') return userPackageColumns;
      if (packageTab.value === 'quota-ledger') return quotaLedgerColumns;
    }
    if (resource.value === 'payouts' && financeTab.value === 'commissions')
      return commissionColumns;
    if (resource.value === 'payouts' && financeTab.value === 'recharges')
      return rechargeColumns;
    return config.value.columns;
  });
  const canCreateCurrent = computed(() => {
    if (!config.value.canCreate) return false;
    if (resource.value === 'packages') return packageTab.value === 'packages';
    return true;
  });
  const activeSingular = computed(() => {
    if (resource.value === 'providers' && providerTab.value === 'routes')
      return '路由';
    if (resource.value === 'providers' && providerTab.value === 'credentials')
      return '凭证';
    return config.value.singular;
  });
  const activeTitle = computed(() => {
    const titles: Record<string, string> = {
      'routes': '商品供应商路由',
      'credentials': '供应商访问凭证',
      'package-orders': '套餐订单',
      'user-packages': '用户套餐实例',
      'quota-ledger': '套餐额度流水',
      'commissions': '推广佣金流水',
      'recharges': '余额充值订单',
    };
    if (resource.value === 'providers')
      return titles[providerTab.value] || config.value.title;
    if (resource.value === 'packages')
      return titles[packageTab.value] || config.value.title;
    if (resource.value === 'payouts')
      return titles[financeTab.value] || config.value.title;
    return config.value.title;
  });
  const hasActions = computed(
    () =>
      canCreateCurrent.value ||
      resource.value === 'users' ||
      (resource.value === 'payouts' && financeTab.value === 'payouts') ||
      (resource.value === 'payouts' && financeTab.value === 'recharges') ||
      (resource.value === 'packages' &&
        ['package-orders', 'user-packages'].includes(packageTab.value)) ||
      resource.value === 'calls'
  );
  const endpoint = computed(() => {
    if (resource.value === 'providers') {
      if (providerTab.value === 'routes') return 'routes';
      if (providerTab.value === 'credentials') return 'provider-credentials';
    }
    if (resource.value === 'packages') return packageTab.value;
    if (resource.value === 'payouts')
      return financeTab.value === 'recharges'
        ? 'recharge-orders'
        : financeTab.value;
    return resource.value;
  });
  const display = (row: Row, key: string) => {
    const value = row[key];
    if (key === 'roles' && Array.isArray(value))
      return value
        .map((item) =>
          typeof item === 'object' && item && 'name' in item
            ? String((item as { name: string }).name)
            : '已配置角色'
        )
        .join('、');
    if (Array.isArray(value))
      return value
        .map((item) =>
          typeof item === 'object' && item && 'code' in item
            ? String((item as { code: string }).code)
            : String(item)
        )
        .join(', ');
    if (
      [
        'status',
        'result_code',
        'billing_source',
        'payment_method',
        'payout_method',
        'entry_type',
        'health_status',
        'details_status',
        'customer_type',
        'target_type',
        'action',
        'billing_mode',
        'adapter',
      ].includes(key)
    )
      return fieldLabel(key, value);
    return value === null || value === undefined || value === ''
      ? '-'
      : String(value);
  };
  const tagColor = (value: string) => {
    if (['active', 'success', 'healthy', 'paid'].includes(value))
      return 'green';
    if (['pending', 'frozen', 'package_first'].includes(value)) return 'orange';
    if (['failed', 'inactive'].includes(value)) return 'red';
    return 'arcoblue';
  };
  const load = async (page = 1) => {
    loading.value = true;
    try {
      const result = await request<PageData<Row>>({
        url: `/admin/v1/${endpoint.value}`,
        params: { page, page_size: 20 },
      });
      rows.value = result.data;
      total.value = result.total || result.data.length;
    } catch {
      Message.error('管理数据加载失败');
    } finally {
      loading.value = false;
    }
  };
  const loadProductOptions = async () => {
    if (resource.value !== 'packages') return;
    try {
      const result = await request<{
        products: { id: number; name: string; code: string }[];
      }>({ url: '/admin/v1/product-options' });
      productOptions.value = result.products;
    } catch {
      Message.error('商品选项加载失败');
    }
  };
  const resetForm = () => {
    Object.keys(form).forEach((key) => delete form[key as keyof AdminForm]);
    if (resource.value === 'products') {
      Object.assign(form, {
        code: '',
        name: '',
        version: 'v1',
        endpoint: '',
        default_retail_price: '0',
        billing_mode: 'balance_only',
        status: 'draft',
      });
      return;
    }
    if (resource.value === 'packages') {
      Object.assign(form, {
        code: '',
        name: '',
        product_id: 1,
        sale_price: '0',
        total_units: 100,
        validity_days: 30,
        status: 'draft',
      });
      return;
    }
    if (providerTab.value === 'routes') {
      Object.assign(form, {
        product_id: 1,
        provider_id: 1,
        priority: 100,
        cost_price: '0',
        timeout_ms: 5000,
        status: 'active',
      });
      return;
    }
    if (providerTab.value === 'credentials') {
      Object.assign(form, {
        provider_id: 1,
        name: '',
        credentialsText: '',
        status: 'active',
      });
      return;
    }
    Object.assign(form, { code: '', name: '', base_url: '', status: 'active' });
  };
  const openCreate = () => {
    editingId.value = null;
    resetForm();
    editVisible.value = true;
  };
  const openEdit = (row: Row) => {
    editingId.value = row.id;
    resetForm();
    Object.keys(form).forEach((key) => {
      const value = row[key];
      if (typeof value === 'string' || typeof value === 'number')
        Object.assign(form, { [key]: value });
    });
    editVisible.value = true;
  };
  const save = async () => {
    saving.value = true;
    try {
      const data: Record<string, unknown> = { ...form };
      ['default_retail_price', 'sale_price', 'cost_price'].forEach((field) => {
        if (field in data && data[field] !== undefined && data[field] !== '') {
          data[field] = toMoney6(String(data[field]));
        }
      });
      if (providerTab.value === 'credentials') {
        delete data.credentialsText;
        if (form.credentialsText?.trim()) {
          data.credentials = Object.fromEntries(
            form.credentialsText
              .split('\n')
              .map((line) => line.trim())
              .filter(Boolean)
              .map((line) => {
                const separator = line.indexOf('=');
                if (separator < 1) throw new Error('INVALID_CREDENTIAL_LINE');
                return [
                  line.slice(0, separator).trim(),
                  line.slice(separator + 1).trim(),
                ];
              })
          );
        }
      }
      await request({
        url: `/admin/v1/${endpoint.value}${
          editingId.value ? `/${editingId.value}` : ''
        }`,
        method: editingId.value ? 'put' : 'post',
        data,
      });
      Message.success('保存成功');
      editVisible.value = false;
      await load();
    } catch {
      Message.error('保存失败，请检查字段');
    } finally {
      saving.value = false;
    }
  };
  const toggleUser = async (row: Row) => {
    try {
      await request({
        url: `/admin/v1/users/${row.id}`,
        method: 'put',
        data: { status: row.status === 'active' ? 'frozen' : 'active' },
      });
      Message.success('用户状态已更新');
      await load();
    } catch {
      Message.error('用户状态更新失败');
    }
  };
  const markPaid = async (row: Row) => {
    try {
      await request({
        url: `/admin/v1/payouts/${row.id}/review`,
        method: 'put',
        data: {
          action: 'paid',
          external_trade_no: `LOCAL_${Date.now()}`,
          remark: '控制台确认打款',
        },
      });
      Message.success('提现已结算');
      await load();
    } catch {
      Message.error('提现结算失败，请检查状态');
    }
  };
  const deleteCredential = async (row: Row) => {
    try {
      await request({
        url: `/admin/v1/provider-credentials/${row.id}`,
        method: 'delete',
      });
      Message.success('凭证已删除');
      await load();
    } catch {
      Message.error('凭证删除失败');
    }
  };
  const operationTitle = computed(() => {
    const titles: Record<AdminOperationType, string> = {
      'confirm': '确认第三方支付',
      'refund': '未用套餐整单退款',
      'adjust': '人工调整套餐额度',
      'call-refund': '无效调用退款',
      'recharge-refund': '充值订单退款',
    };
    return titles[operationType.value];
  });
  const refundNotice = computed(() => {
    if (operationType.value === 'call-refund') {
      return '退款将返还钱包金额或套餐次数，并冲正尚未结算的推广佣金。';
    }
    if (operationType.value === 'recharge-refund') {
      return '退款将从用户余额扣回对应充值金额，并保留完整财务审计记录。';
    }
    return '仅从未预占、消费、过期或人工调整的套餐可整单退款。';
  });
  const openOperation = (type: AdminOperationType, row: Row) => {
    operationType.value = type;
    operationRow.value = row;
    Object.keys(operationForm).forEach(
      (key) => delete operationForm[key as keyof OperationForm]
    );
    if (type === 'confirm') {
      Object.assign(operationForm, {
        external_trade_no: '',
        payment_fee: '0',
      });
    } else if (type === 'adjust') {
      Object.assign(operationForm, { units: 1, reason: '' });
    } else {
      Object.assign(operationForm, { reason: '' });
    }
    operationVisible.value = true;
  };
  const submitOperation = async () => {
    if (!operationRow.value) return;
    saving.value = true;
    try {
      if (operationForm.payment_fee !== undefined) {
        operationForm.payment_fee = toMoney6(operationForm.payment_fee);
      }
      await request({
        url: operationEndpoint(operationType.value, operationRow.value.id),
        method: 'post',
        headers: { 'Idempotency-Key': `admin_${Date.now()}` },
        data: operationForm,
      });
      Message.success('操作成功');
      operationVisible.value = false;
      await load();
    } catch {
      Message.error('操作失败，请检查订单状态和输入内容');
    } finally {
      saving.value = false;
    }
  };
  const changePage = (page: number) => load(page);
  watch(providerTab, () => load());
  watch(packageTab, () => load());
  watch(financeTab, () => load());
  onMounted(async () => {
    await Promise.all([load(), loadProductOptions()]);
  });
</script>

<style scoped lang="less">
  .resource-tabs {
    margin-bottom: 12px;
  }
  .pagination-bar {
    display: flex;
    justify-content: flex-end;
    padding: 14px 16px;
    border-top: 1px solid var(--line);
  }
</style>
