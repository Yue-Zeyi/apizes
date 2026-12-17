<template>
  <section class="developer-docs-page">
    <header class="page-header docs-page-header">
      <div>
        <span class="page-kicker">对接中心</span>
        <h2>对接说明</h2>
        <p
          >跟着下面的步骤操作：创建密钥、购买套餐，然后复制示例代码调用接口。</p
        >
      </div>
      <a-space>
        <a-button @click="router.push('/market')">
          <icon-apps />先去接口市场
        </a-button>
        <a-button type="primary" @click="router.push('/api-keys')">
          <icon-lock />密钥管理
        </a-button>
      </a-space>
    </header>

    <section class="docs-workspace">
      <aside class="docs-sidebar">
        <header>
          <strong>新手接入</strong>
          <span>按步骤完成第一次调用</span>
        </header>
        <nav aria-label="对接说明目录">
          <button
            v-for="section in sections"
            :key="section.key"
            type="button"
            :class="{ active: activeSection === section.key }"
            :aria-current="
              activeSection === section.key ? 'location' : undefined
            "
            @click="scrollToSection(section.key)"
          >
            <component :is="section.icon" />
            <span>{{ section.label }}</span>
          </button>
        </nav>
        <div class="gateway-summary">
          <span>统一调用地址</span>
          <code>{{ gatewayBaseUrl }}</code>
        </div>
      </aside>

      <main class="docs-content">
        <section id="quick-start" class="docs-section docs-intro">
          <div class="section-heading">
            <span>01</span>
            <div>
              <h3>先准备好这四样</h3>
              <p>不用先看复杂的技术资料，按下面四步就能开始。</p>
            </div>
          </div>
          <ol class="quick-steps">
            <li v-for="(step, index) in quickSteps" :key="step.title">
              <span>{{ index + 1 }}</span>
              <div>
                <strong>{{ step.title }}</strong>
                <p>{{ step.description }}</p>
                <a-button
                  v-if="step.path"
                  type="text"
                  size="small"
                  @click="router.push(step.path)"
                >
                  {{ step.action }}<icon-right />
                </a-button>
                <a-button
                  v-else-if="step.section"
                  type="text"
                  size="small"
                  @click="scrollToSection(step.section)"
                >
                  {{ step.action }}<icon-right />
                </a-button>
              </div>
            </li>
          </ol>
          <a-alert type="info" class="docs-alert">
            不会写代码也没关系，可以先在接口详情里在线调试。调试会发送真实请求，可能会扣除套餐次数或余额。
          </a-alert>
        </section>

        <section id="authentication" class="docs-section">
          <div class="section-heading">
            <span>02</span>
            <div>
              <h3>密钥怎么用</h3>
              <p
                >调用接口时要带上“调用密钥”。它和你登录控制台的密码是两回事。</p
              >
            </div>
          </div>
          <div class="endpoint-strip">
            <span>Authorization</span>
            <code>Bearer YOUR_CALL_SECRET</code>
            <a-button size="small" @click="copyText('Bearer YOUR_CALL_SECRET')">
              <icon-copy />复制
            </a-button>
          </div>
          <div class="docs-copy">
            <p>
              调用密钥通常以
              <code>ak_</code>
              开头。完整密钥只在创建成功后显示一次，忘记后无法找回，只能重新创建。
            </p>
            <p>
              密钥要处于启用状态且没有过期。如果限制了接口范围，只能调用勾选的接口，否则会提示没有权限（错误码
              <code>AUTH_FORBIDDEN</code>）。
            </p>
          </div>
          <a-alert type="warning" class="docs-alert">
            调用密钥只能放在自己的服务端。不要写进网页、APP、公开代码仓库或截图里。
          </a-alert>
        </section>

        <section id="request-contract" class="docs-section">
          <div class="section-heading">
            <span>03</span>
            <div>
              <h3>怎么发送请求</h3>
              <p
                >每个接口的地址、请求方式和参数都不一样，请以接口详情页显示的内容为准。</p
              >
            </div>
          </div>
          <div class="request-address">
            <span>请求地址</span>
            <code>{{ gatewayBaseUrl }}/&#123;接口路径&#125;</code>
          </div>
          <a-table
            :data="requestHeaders"
            :pagination="false"
            :bordered="{ cell: true }"
            :scroll="{ x: 760 }"
            row-key="name"
          >
            <template #columns>
              <a-table-column title="请求头" data-index="name" :width="190">
                <template #cell="{ record }">
                  <code>{{ record.name }}</code>
                </template>
              </a-table-column>
              <a-table-column title="必填" :width="84">
                <template #cell="{ record }">
                  <a-tag :color="record.required ? 'red' : 'gray'">
                    {{ record.required ? '是' : '否' }}
                  </a-tag>
                </template>
              </a-table-column>
              <a-table-column title="示例值" data-index="example" :width="220">
                <template #cell="{ record }">
                  <code>{{ record.example }}</code>
                </template>
              </a-table-column>
              <a-table-column title="说明" data-index="description" />
            </template>
          </a-table>
          <div class="contract-notes">
            <div>
              <icon-check-circle />
              <p
                ><strong>每次业务请求用一个新编号</strong
                >这个编号叫幂等键，用来防止网络重试时重复扣费。</p
              >
            </div>
            <div>
              <icon-refresh />
              <p
                ><strong>超时就用原编号重试</strong
                >如果没有收到结果，不要马上换编号；保持参数不变，用原幂等键再试一次。</p
              >
            </div>
            <div>
              <icon-code />
              <p
                ><strong>照着接口详情填写</strong
                >有的接口参数放在地址后面，有的放在请求内容里，页面会告诉你该怎么填。</p
              >
            </div>
          </div>
        </section>

        <section id="response-contract" class="docs-section">
          <div class="section-heading">
            <span>04</span>
            <div>
              <h3>返回结果怎么看</h3>
              <p
                >先看请求有没有成功，再看 data 里的业务结果。每个接口的 data
                内容可能不同。</p
              >
            </div>
          </div>
          <div class="response-layout">
            <dl>
              <div v-for="field in responseFields" :key="field.name">
                <dt
                  ><code>{{ field.name }}</code></dt
                >
                <dd>{{ field.description }}</dd>
              </div>
            </dl>
            <div class="response-example">
              <header>
                <span>成功响应示例</span>
                <a-button
                  type="text"
                  size="small"
                  @click="copyText(responseExample)"
                >
                  <icon-copy />复制
                </a-button>
              </header>
              <pre><code>{{ responseExample }}</code></pre>
            </div>
          </div>
          <a-alert type="info" class="docs-alert">
            请记住返回结果里的
            <code>request_id</code
            >。如果遇到问题，把这个编号告诉客服或到“调用记录”里查找。
          </a-alert>
        </section>

        <section id="errors" class="docs-section">
          <div class="section-heading">
            <span>05</span>
            <div>
              <h3>出错了怎么办</h3>
              <p
                >先看下面的提示，按建议修改；只有网络超时或服务暂时不可用时才重试。</p
              >
            </div>
          </div>
          <a-table
            :data="errorRows"
            :pagination="false"
            :bordered="{ cell: true }"
            :scroll="{ x: 900 }"
            row-key="code"
          >
            <template #columns>
              <a-table-column
                title="HTTP"
                data-index="httpStatus"
                :width="76"
              />
              <a-table-column title="错误码" data-index="code" :width="230">
                <template #cell="{ record }">
                  <code>{{ record.code }}</code>
                </template>
              </a-table-column>
              <a-table-column title="含义" data-index="meaning" :width="180" />
              <a-table-column title="处理建议" data-index="action" />
              <a-table-column title="自动重试" :width="100">
                <template #cell="{ record }">
                  <a-tag :color="record.retryable ? 'green' : 'gray'">
                    {{ record.retryable ? '可以' : '不建议' }}
                  </a-tag>
                </template>
              </a-table-column>
            </template>
          </a-table>
        </section>

        <section id="code-samples" class="docs-section">
          <div class="section-heading">
            <span>06</span>
            <div>
              <h3>复制代码示例</h3>
              <p>选择一个接口，平台会自动生成可以复制的示例代码。</p>
            </div>
          </div>
          <div
            v-if="productsLoading && products.length === 0"
            class="sample-state"
          >
            <a-spin dot tip="正在加载接口商品..." />
          </div>
          <a-result
            v-else-if="productsError"
            status="error"
            title="接口商品加载失败"
            :subtitle="productsError"
            class="sample-state"
          >
            <template #extra>
              <a-button
                type="primary"
                :loading="productsLoading"
                @click="loadProducts"
              >
                <icon-refresh />重新加载
              </a-button>
            </template>
          </a-result>
          <a-empty
            v-else-if="products.length === 0"
            description="暂无已上架接口，暂时无法生成调用示例"
            class="sample-state"
          >
            <a-button @click="router.push('/market')">前往接口市场</a-button>
          </a-empty>
          <template v-else>
            <div class="sample-toolbar">
              <div class="sample-product-select">
                <label for="docs-product-select">示例接口</label>
                <a-select
                  id="docs-product-select"
                  v-model="selectedProductId"
                  :loading="productsLoading || detailLoading"
                  placeholder="选择接口商品"
                  @change="handleProductChange"
                >
                  <a-option
                    v-for="product in products"
                    :key="product.id"
                    :value="product.id"
                  >
                    {{ product.name }} · {{ product.http_method }}
                  </a-option>
                </a-select>
              </div>
              <a-radio-group v-model="sampleLanguage" type="button">
                <a-radio
                  v-for="language in sampleLanguages"
                  :key="language.key"
                  :value="language.key"
                >
                  {{ language.label }}
                </a-radio>
              </a-radio-group>
              <a-button
                :disabled="!sampleProduct || detailLoading"
                @click="copyText(activeCodeSample)"
              >
                <icon-copy />复制代码
              </a-button>
            </div>
            <div
              v-if="detailLoading"
              class="sample-state sample-state--compact"
            >
              <a-spin dot tip="正在读取接口参数..." />
            </div>
            <a-result
              v-else-if="detailError"
              status="error"
              title="接口详情加载失败"
              :subtitle="detailError"
              class="sample-state sample-state--compact"
            >
              <template #extra>
                <a-button
                  type="primary"
                  :loading="detailLoading"
                  @click="retryProductDetail"
                >
                  <icon-refresh />重新加载
                </a-button>
              </template>
            </a-result>
            <div v-else-if="sampleProduct" class="sample-endpoint">
              <a-tag :color="methodColor(sampleProduct?.http_method)">
                {{ sampleProduct?.http_method || 'POST' }}
              </a-tag>
              <code>{{ sampleProduct?.endpoint }}</code>
              <a-link
                v-if="sampleProduct"
                @click="openProductTab(sampleProduct.id, 'documentation')"
              >
                查看参数文档<icon-right />
              </a-link>
            </div>
            <pre
              v-if="sampleProduct"
              class="code-sample"
            ><code>{{ activeCodeSample }}</code></pre>
          </template>
        </section>

        <section id="best-practices" class="docs-section">
          <div class="section-heading">
            <span>07</span>
            <div>
              <h3>上线前检查</h3>
              <p
                >正式使用前，确认密钥安全、套餐次数充足，并保留请求编号方便排查。</p
              >
            </div>
          </div>
          <ul class="practice-list">
            <li v-for="practice in practices" :key="practice.title">
              <component :is="practice.icon" />
              <div>
                <strong>{{ practice.title }}</strong>
                <p>{{ practice.description }}</p>
              </div>
            </li>
          </ul>
        </section>

        <section id="product-docs" class="docs-section product-docs-section">
          <div class="section-heading">
            <span>08</span>
            <div>
              <h3>每个接口的详细说明</h3>
              <p
                >在这里可以查看接口地址、参数、返回内容，也可以直接在线调试。</p
              >
            </div>
          </div>
          <a-table
            :data="products"
            :loading="productsLoading"
            :pagination="false"
            :scroll="{ x: 860 }"
            row-key="id"
          >
            <template #columns>
              <a-table-column title="接口商品" :width="230">
                <template #cell="{ record }">
                  <div class="product-name-cell">
                    <strong>{{ record.name }}</strong>
                    <span>{{
                      record.short_description || record.description
                    }}</span>
                  </div>
                </template>
              </a-table-column>
              <a-table-column title="请求方法" :width="100">
                <template #cell="{ record }">
                  <a-tag :color="methodColor(record.http_method)">
                    {{ record.http_method }}
                  </a-tag>
                </template>
              </a-table-column>
              <a-table-column title="调用路径" :width="300">
                <template #cell="{ record }">
                  <code>{{ record.endpoint }}</code>
                </template>
              </a-table-column>
              <a-table-column title="操作" :width="210" fixed="right">
                <template #cell="{ record }">
                  <a-space>
                    <a-button
                      type="text"
                      @click="openProductTab(record.id, 'documentation')"
                    >
                      参数文档
                    </a-button>
                    <a-button
                      type="text"
                      @click="openProductTab(record.id, 'debug')"
                    >
                      在线调试
                    </a-button>
                  </a-space>
                </template>
              </a-table-column>
            </template>
            <template #empty>
              <a-empty :description="productsError || '暂无已上架接口'">
                <a-button
                  v-if="productsError"
                  :loading="productsLoading"
                  @click="loadProducts"
                >
                  <icon-refresh />重新加载
                </a-button>
              </a-empty>
            </template>
          </a-table>
        </section>
      </main>

      <aside class="docs-outline">
        <strong>本页目录</strong>
        <button
          v-for="section in sections"
          :key="section.key"
          type="button"
          :class="{ active: activeSection === section.key }"
          :aria-current="activeSection === section.key ? 'location' : undefined"
          @click="scrollToSection(section.key)"
        >
          {{ section.label }}
        </button>
        <div class="outline-help">
          <icon-question-circle />
          <p
            >调用失败时，请先记录 <code>request_id</code>，再到调用记录核对。</p
          >
        </div>
      </aside>
    </section>
  </section>
</template>

<script setup lang="ts">
  import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { useRouter } from 'vue-router';
  import { request } from '../api/client';
  import type { ApiProduct, PageData } from '../types';
  import {
    buildCodeSamples,
    buildDebugPayload,
    type CodeSamples,
    type DebugSchemaDocument,
  } from '../utils/debug-console';
  import { collectMarketPages } from '../utils/market';

  type ProductTab = 'documentation' | 'debug';
  type SampleLanguage = keyof CodeSamples;

  interface RequestHeaderRow {
    name: string;
    required: boolean;
    example: string;
    description: string;
  }

  interface ErrorRow {
    httpStatus: string;
    code: string;
    meaning: string;
    action: string;
    retryable: boolean;
  }

  const router = useRouter();
  const products = ref<ApiProduct[]>([]);
  const selectedProduct = ref<ApiProduct | null>(null);
  const selectedProductId = ref<number>();
  const productsLoading = ref(false);
  const productsError = ref('');
  const detailLoading = ref(false);
  const detailError = ref('');
  const sampleLanguage = ref<SampleLanguage>('curl');
  const activeSection = ref('quick-start');
  let sectionObserver: IntersectionObserver | undefined;
  let detailRequestSerial = 0;

  const sections = [
    { key: 'quick-start', label: '先准备', icon: 'icon-play-arrow' },
    { key: 'authentication', label: '密钥怎么用', icon: 'icon-lock' },
    { key: 'request-contract', label: '怎么发送请求', icon: 'icon-export' },
    { key: 'response-contract', label: '怎么看结果', icon: 'icon-code' },
    { key: 'errors', label: '出错怎么办', icon: 'icon-exclamation-circle' },
    { key: 'code-samples', label: '复制代码', icon: 'icon-brackets' },
    { key: 'best-practices', label: '上线前检查', icon: 'icon-safe' },
    { key: 'product-docs', label: '接口详细说明', icon: 'icon-book' },
  ];

  const quickSteps = [
    {
      title: '创建一个调用密钥',
      description:
        '在密钥管理里点“创建密钥”，按需要设置名称、接口范围和有效期。',
      action: '进入密钥管理',
      path: '/api-keys',
    },
    {
      title: '选一个要用的接口',
      description: '打开接口市场，先看价格和套餐，再进入接口详情。',
      action: '浏览接口市场',
      path: '/market',
    },
    {
      title: '先在线试一次',
      description: '在接口详情里填示例参数，点“在线调试”确认密钥和套餐都能用。',
      action: '打开接口市场',
      path: '/market',
    },
    {
      title: '复制代码到你的服务',
      description:
        '选择熟悉的语言，复制代码到自己的后端，并保存每次返回的请求编号。',
      action: '跳到代码示例',
      path: undefined,
      section: 'code-samples',
    },
  ];

  const requestHeaders: RequestHeaderRow[] = [
    {
      name: 'Authorization',
      required: true,
      example: 'Bearer ak_xxx',
      description:
        '在密钥管理里创建的调用密钥，按下面的 Bearer 格式放进请求头。',
    },
    {
      name: 'Idempotency-Key',
      required: true,
      example: 'order_query_20260905_001',
      description: '给每次业务请求一个唯一编号；同一次请求重试时不要更换。',
    },
    {
      name: 'Content-Type',
      required: false,
      example: '以商品详情为准',
      description:
        '接口详情会告诉你参数放在地址后面还是请求内容里，以及应使用哪种格式。',
    },
    {
      name: 'X-Request-Id',
      required: false,
      example: 'trace_20260905_001',
      description: '可选的自定义追踪编号，方便你在自己的系统里查找这次请求。',
    },
  ];

  const responseFields = [
    {
      name: 'request_id',
      description: '平台给这次请求的编号，遇到问题时用它查调用记录。',
    },
    { name: 'code', description: '平台处理状态；OK 通常表示请求已正常处理。' },
    { name: 'message', description: '给人看的结果说明。' },
    { name: 'data', description: '接口真正返回的数据，字段以接口详情为准。' },
    { name: 'meta', description: '扣费来源、金额和是否为重试等辅助信息。' },
  ];

  const responseExample = JSON.stringify(
    {
      request_id: 'req_01EXAMPLE',
      code: 'OK',
      message: 'success',
      data: { result: '接口业务数据' },
      meta: {
        billing_source: 'balance',
        customer_type: 'retail',
        selling_amount: '0.020000',
        idempotent_replay: false,
      },
    },
    null,
    2
  );

  const errorRows: ErrorRow[] = [
    {
      httpStatus: '401',
      code: 'AUTH_INVALID_KEY',
      meaning: '密钥不对或已过期',
      action: '回到密钥管理，重新复制密钥并检查是否已启用。',
      retryable: false,
    },
    {
      httpStatus: '403',
      code: 'AUTH_FORBIDDEN',
      meaning: '这个密钥不能用该接口',
      action: '在密钥管理里勾选该接口，或换一个有权限的密钥。',
      retryable: false,
    },
    {
      httpStatus: '402',
      code: 'INSUFFICIENT_BALANCE',
      meaning: '余额不够',
      action: '先充值，再用原来的参数重新调用。',
      retryable: false,
    },
    {
      httpStatus: '402',
      code: 'PACKAGE_QUOTA_INSUFFICIENT',
      meaning: '套餐次数用完了',
      action: '购买这个接口的套餐后再调用。',
      retryable: false,
    },
    {
      httpStatus: '404',
      code: 'PRODUCT_NOT_FOUND',
      meaning: '接口不存在或已下架',
      action: '回到接口市场，重新打开并复制接口地址。',
      retryable: false,
    },
    {
      httpStatus: '405 / 422',
      code: 'REQUEST_INVALID',
      meaning: '填写的内容不对',
      action: '对照接口详情检查请求方式、参数名称和值。',
      retryable: false,
    },
    {
      httpStatus: '409',
      code: 'REQUEST_DUPLICATED',
      meaning: '请求编号重复',
      action: '新业务换一个编号；原请求重试时继续使用原编号。',
      retryable: false,
    },
    {
      httpStatus: '429',
      code: 'RATE_LIMITED',
      meaning: '请求太快了',
      action: '等几秒再试，并减少同时发送的请求数量。',
      retryable: true,
    },
    {
      httpStatus: '503',
      code: 'UPSTREAM_UNAVAILABLE',
      meaning: '服务暂时不可用',
      action: '稍等片刻，用同一个请求编号再试一次。',
      retryable: true,
    },
    {
      httpStatus: '504',
      code: 'UPSTREAM_TIMEOUT',
      meaning: '暂时没有拿到结果',
      action: '不要换参数，用同一个请求编号再次查询结果。',
      retryable: true,
    },
  ];

  const sampleLanguages: Array<{ key: SampleLanguage; label: string }> = [
    { key: 'curl', label: 'cURL' },
    { key: 'javascript', label: 'JavaScript' },
    { key: 'php', label: 'PHP' },
    { key: 'python', label: 'Python' },
  ];

  const practices = [
    {
      icon: 'icon-lock',
      title: '密钥不要公开',
      description:
        '测试和正式环境可以分别创建密钥，只给每个密钥开需要的接口权限。',
    },
    {
      icon: 'icon-refresh',
      title: '超时不要重复扣费',
      description:
        '同一件事重试时，参数和请求编号都保持不变，避免重复创建请求。',
    },
    {
      icon: 'icon-clock-circle',
      title: '给请求留一点时间',
      description:
        '建议至少等待 15 秒；超时后先用原请求编号确认，不要马上新建请求。',
    },
    {
      icon: 'icon-list',
      title: '记住请求编号',
      description:
        '保存 request_id、请求编号和接口地址，但不要把完整密钥写进日志。',
    },
    {
      icon: 'icon-storage',
      title: '留意套餐次数',
      description:
        '正式使用前确认套餐次数或余额充足，定期查看调用记录和扣费情况。',
    },
  ];

  const publicOrigin = computed(
    () => import.meta.env.VITE_API_PUBLIC_ORIGIN || window.location.origin
  );
  const gatewayBaseUrl = computed(
    () => `${publicOrigin.value.replace(/\/$/, '')}/api/v1`
  );
  const sampleProduct = computed(() => selectedProduct.value);
  const samplePayload = computed(() =>
    sampleProduct.value
      ? buildDebugPayload(
          sampleProduct.value.request_schema as DebugSchemaDocument | undefined,
          sampleProduct.value.request_example as
            | Record<string, unknown>
            | undefined
        )
      : {}
  );
  const codeSamples = computed<CodeSamples | null>(() =>
    sampleProduct.value
      ? buildCodeSamples({
          method: sampleProduct.value.http_method || 'POST',
          endpoint: sampleProduct.value.endpoint,
          payload: samplePayload.value,
          origin: publicOrigin.value,
          contentType:
            sampleProduct.value.request_content_type || 'application/json',
        })
      : null
  );
  const activeCodeSample = computed(
    () => codeSamples.value?.[sampleLanguage.value] || ''
  );

  const loadProductDetail = async (productId: number): Promise<void> => {
    detailRequestSerial += 1;
    const serial = detailRequestSerial;
    detailLoading.value = true;
    detailError.value = '';
    try {
      const detail = await request<ApiProduct>({
        url: `/console/v1/products/${productId}`,
      });
      if (serial === detailRequestSerial) selectedProduct.value = detail;
    } catch {
      if (serial === detailRequestSerial) {
        selectedProduct.value = null;
        detailError.value = '请检查网络连接后重新读取该接口文档。';
        Message.error('示例接口详情加载失败');
      }
    } finally {
      if (serial === detailRequestSerial) detailLoading.value = false;
    }
  };

  const loadProducts = async (): Promise<void> => {
    productsLoading.value = true;
    productsError.value = '';
    try {
      products.value = await collectMarketPages<ApiProduct>((page, pageSize) =>
        request<PageData<ApiProduct>>({
          url: '/console/v1/products',
          params: { page, page_size: pageSize },
        })
      );
      const selectedStillExists = products.value.some(
        (product) => product.id === selectedProductId.value
      );
      selectedProductId.value = selectedStillExists
        ? selectedProductId.value
        : products.value[0]?.id;
      if (selectedProductId.value) {
        await loadProductDetail(selectedProductId.value);
      } else {
        selectedProduct.value = null;
        detailError.value = '';
      }
    } catch {
      products.value = [];
      selectedProduct.value = null;
      selectedProductId.value = undefined;
      detailError.value = '';
      productsError.value = '请检查网络连接后重新加载。';
      Message.error('接口商品加载失败');
    } finally {
      productsLoading.value = false;
    }
  };

  const handleProductChange = (value: unknown): void => {
    const productId = Number(value);
    selectedProduct.value = null;
    if (Number.isInteger(productId) && productId > 0) {
      selectedProductId.value = productId;
      loadProductDetail(productId);
    }
  };

  const retryProductDetail = (): void => {
    if (selectedProductId.value) loadProductDetail(selectedProductId.value);
  };

  const openProductTab = (productId: number, tab: ProductTab): void => {
    router.push({
      path: `/market/products/${productId}`,
      query: { tab },
    });
  };

  const methodColor = (method: string | undefined): string =>
    ({
      GET: 'green',
      POST: 'arcoblue',
      PUT: 'orange',
      PATCH: 'purple',
      DELETE: 'red',
    }[String(method || 'POST').toUpperCase()] || 'gray');

  const copyText = async (value: string): Promise<void> => {
    try {
      await navigator.clipboard.writeText(value);
      Message.success('已复制');
    } catch {
      Message.error('复制失败，请手动复制');
    }
  };

  const scrollToSection = (key: string): void => {
    activeSection.value = key;
    document.getElementById(key)?.scrollIntoView({
      behavior: 'smooth',
      block: 'start',
    });
  };

  const observeSections = (): void => {
    sectionObserver = new IntersectionObserver(
      (entries) => {
        const visible = entries
          .filter((entry) => entry.isIntersecting)
          .sort(
            (left, right) => right.intersectionRatio - left.intersectionRatio
          )[0];
        if (visible?.target.id) activeSection.value = visible.target.id;
      },
      { rootMargin: '-110px 0px -65% 0px', threshold: [0.05, 0.25, 0.5] }
    );
    sections.forEach((section) => {
      const element = document.getElementById(section.key);
      if (element) sectionObserver?.observe(element);
    });
  };

  onMounted(async () => {
    await nextTick();
    observeSections();
    await loadProducts();
  });
  onBeforeUnmount(() => sectionObserver?.disconnect());
</script>

<style scoped lang="less">
  .developer-docs-page {
    min-height: calc(100vh - 72px);
  }

  .docs-page-header {
    align-items: center;
  }

  .docs-workspace {
    display: grid;
    grid-template-columns: 214px minmax(620px, 1fr) 196px;
    width: 100%;
    min-width: 0;
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 6px;
  }

  .docs-sidebar,
  .docs-outline {
    position: sticky;
    top: 96px;
    align-self: start;
    max-height: calc(100vh - 120px);
    overflow-y: auto;
  }

  .docs-sidebar {
    border-right: 1px solid var(--line);
  }

  .docs-sidebar > header {
    padding: 22px 20px 16px;
    border-bottom: 1px solid var(--line);
  }

  .docs-sidebar > header strong,
  .docs-sidebar > header span {
    display: block;
  }

  .docs-sidebar > header strong {
    font-size: 15px;
  }

  .docs-sidebar > header span {
    margin-top: 5px;
    color: var(--muted);
    font-size: 11px;
  }

  .docs-sidebar nav {
    display: grid;
    gap: 2px;
    padding: 10px;
  }

  .docs-sidebar nav button,
  .docs-outline > button {
    font-family: inherit;
    border: 0;
    cursor: pointer;
  }

  .docs-sidebar nav button {
    display: flex;
    align-items: center;
    gap: 9px;
    min-height: 38px;
    padding: 0 11px;
    color: var(--color-text-2);
    font-size: 12px;
    text-align: left;
    background: transparent;
    border-radius: 4px;
  }

  .docs-sidebar nav button:hover {
    color: var(--brand-blue-deep);
    background: var(--brand-blue-soft);
  }

  .docs-sidebar nav button:focus-visible,
  .docs-outline > button:focus-visible {
    outline: 2px solid var(--brand-blue);
    outline-offset: 2px;
  }

  .docs-sidebar nav button.active {
    color: #fff;
    background: var(--brand-blue);
  }

  .docs-sidebar nav button svg {
    flex: 0 0 16px;
  }

  .gateway-summary {
    margin: 8px 14px 18px;
    padding: 12px;
    background: var(--color-fill-1);
    border-left: 3px solid var(--brand-blue);
  }

  .gateway-summary span,
  .gateway-summary code {
    display: block;
  }

  .gateway-summary span {
    color: var(--muted);
    font-size: 10px;
  }

  .gateway-summary code {
    margin-top: 6px;
    overflow-wrap: anywhere;
    color: var(--brand-blue-deep);
    font-size: 11px;
  }

  .docs-content {
    min-width: 0;
  }

  .docs-section {
    min-width: 0;
    padding: 36px 42px;
    scroll-margin-top: 92px;
    border-bottom: 1px solid var(--line);
  }

  .docs-section:last-child {
    border-bottom: 0;
  }

  .section-heading {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    margin-bottom: 24px;
  }

  .section-heading > span {
    display: inline-grid;
    width: 34px;
    height: 26px;
    place-items: center;
    color: var(--brand-blue-deep);
    font-family: 'SFMono-Regular', Consolas, monospace;
    font-size: 11px;
    font-weight: 700;
    background: var(--brand-blue-soft);
    border-radius: 4px;
  }

  .section-heading h3 {
    margin: 0;
    font-size: 19px;
  }

  .section-heading p {
    margin: 6px 0 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.65;
  }

  .quick-steps {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    margin: 0;
    padding: 0;
    list-style: none;
    border-top: 1px solid var(--line);
    border-left: 1px solid var(--line);
  }

  .quick-steps li {
    display: grid;
    grid-template-columns: 28px minmax(0, 1fr);
    gap: 12px;
    min-height: 140px;
    padding: 20px;
    border-right: 1px solid var(--line);
    border-bottom: 1px solid var(--line);
  }

  .quick-steps li > span {
    display: grid;
    width: 28px;
    height: 28px;
    place-items: center;
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    background: var(--brand-blue);
    border-radius: 4px;
  }

  .quick-steps strong {
    display: block;
    font-size: 14px;
  }

  .quick-steps p {
    min-height: 42px;
    margin: 7px 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
  }

  .quick-steps :deep(.arco-btn) {
    margin-left: -12px;
  }

  .docs-alert {
    margin-top: 20px;
  }

  .endpoint-strip,
  .request-address,
  .sample-endpoint,
  .sample-toolbar {
    display: flex;
    align-items: center;
  }

  .endpoint-strip {
    gap: 12px;
    min-height: 54px;
    padding: 10px 12px 10px 16px;
    background: var(--brand-blue-soft);
    border-left: 4px solid var(--brand-blue);
  }

  .endpoint-strip > span {
    color: var(--brand-blue-deep);
    font-size: 11px;
    font-weight: 700;
  }

  .endpoint-strip code {
    flex: 1;
    min-width: 0;
    overflow-wrap: anywhere;
    font-size: 13px;
  }

  .docs-copy {
    padding: 16px 0 0;
    color: var(--color-text-2);
    font-size: 13px;
    line-height: 1.8;
  }

  .docs-copy p {
    margin: 0 0 9px;
  }

  .docs-copy code,
  .docs-alert code,
  .outline-help code {
    color: var(--brand-blue-deep);
    font-family: 'SFMono-Regular', Consolas, monospace;
  }

  .request-address {
    gap: 12px;
    margin-bottom: 16px;
    padding: 13px 16px;
    background: var(--color-fill-1);
    border: 1px solid var(--line);
  }

  .request-address span {
    color: var(--muted);
    font-size: 11px;
  }

  .request-address code {
    overflow-wrap: anywhere;
    color: var(--brand-blue-deep);
    font-size: 12px;
  }

  .docs-section :deep(.arco-table) {
    font-size: 12px;
  }

  .docs-section :deep(.arco-table-th) {
    background: var(--color-fill-1);
  }

  .contract-notes {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-top: 20px;
  }

  .contract-notes > div {
    display: flex;
    align-items: flex-start;
    gap: 9px;
  }

  .contract-notes svg {
    flex: 0 0 17px;
    margin-top: 2px;
    color: var(--brand-blue);
  }

  .contract-notes p {
    margin: 0;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.65;
  }

  .contract-notes strong {
    display: block;
    margin-bottom: 4px;
    color: var(--ink);
    font-size: 12px;
  }

  .response-layout {
    display: grid;
    grid-template-columns: minmax(260px, 0.72fr) minmax(360px, 1fr);
    border: 1px solid var(--line);
  }

  .response-layout dl {
    margin: 0;
    padding: 12px 20px;
  }

  .response-layout dl > div {
    display: grid;
    grid-template-columns: 100px minmax(0, 1fr);
    gap: 10px;
    padding: 12px 0;
    border-bottom: 1px solid var(--line);
  }

  .response-layout dl > div:last-child {
    border-bottom: 0;
  }

  .response-layout dt code {
    color: var(--brand-blue-deep);
    font-weight: 700;
  }

  .response-layout dd {
    margin: 0;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.6;
  }

  .response-example {
    min-width: 0;
    color: var(--brand-blue-soft);
    background: var(--surface-strong);
    border-left: 1px solid var(--surface-strong-line);
  }

  .response-example header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-height: 48px;
    padding: 0 16px;
    color: var(--brand-blue-soft);
    font-size: 11px;
    background: var(--surface-strong-raised);
    border-bottom: 1px solid var(--surface-strong-line);
  }

  .response-example :deep(.arco-btn) {
    color: var(--brand-blue-soft);
  }

  .response-example pre,
  .code-sample {
    margin: 0;
    overflow: auto;
    font-family: 'SFMono-Regular', Consolas, monospace;
    white-space: pre;
  }

  .sample-state {
    display: grid;
    min-height: 260px;
    place-items: center;
    border: 1px solid var(--line);
  }

  .sample-state--compact {
    min-height: 220px;
  }

  .response-example pre {
    max-height: 380px;
    padding: 20px;
    font-size: 11px;
    line-height: 1.75;
  }

  .sample-toolbar {
    flex-wrap: wrap;
    gap: 12px;
    padding: 14px;
    background: var(--color-fill-1);
    border: 1px solid var(--line);
    border-bottom: 0;
  }

  .sample-product-select {
    display: grid;
    grid-template-columns: auto minmax(220px, 310px);
    align-items: center;
    gap: 9px;
    margin-right: auto;
  }

  .sample-product-select label {
    color: var(--muted);
    font-size: 11px;
  }

  .sample-endpoint {
    gap: 10px;
    min-height: 48px;
    padding: 8px 14px;
    background: var(--surface);
    border: 1px solid var(--line);
  }

  .sample-endpoint code {
    flex: 1;
    min-width: 0;
    overflow-wrap: anywhere;
    color: var(--color-text-2);
    font-size: 11px;
  }

  .code-sample {
    min-height: 300px;
    max-height: 520px;
    padding: 22px;
    color: var(--brand-blue-soft);
    font-size: 12px;
    line-height: 1.75;
    background: var(--surface-strong);
    border: 1px solid var(--surface-strong-line);
    border-top: 0;
  }

  .practice-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    margin: 0;
    padding: 0;
    list-style: none;
    border-top: 1px solid var(--line);
  }

  .practice-list li {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 18px 16px;
    border-bottom: 1px solid var(--line);
  }

  .practice-list li:nth-child(odd) {
    border-right: 1px solid var(--line);
  }

  .practice-list svg {
    flex: 0 0 18px;
    color: var(--brand-blue);
  }

  .practice-list strong {
    display: block;
    font-size: 13px;
  }

  .practice-list p {
    margin: 5px 0 0;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.65;
  }

  .product-name-cell strong,
  .product-name-cell span {
    display: block;
  }

  .product-name-cell span {
    max-width: 210px;
    margin-top: 4px;
    overflow: hidden;
    color: var(--muted);
    font-size: 10px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .docs-outline {
    padding: 24px 18px;
    border-left: 1px solid var(--line);
  }

  .docs-outline > strong {
    display: block;
    margin-bottom: 12px;
    font-size: 12px;
  }

  .docs-outline > button {
    display: block;
    width: 100%;
    padding: 7px 0;
    padding-left: 12px;
    color: var(--muted);
    font-size: 11px;
    text-align: left;
    background: transparent;
    border-left: 2px solid var(--line);
  }

  .docs-outline > button:hover,
  .docs-outline > button.active {
    color: var(--brand-blue-deep);
    border-left-color: var(--brand-blue);
  }

  .outline-help {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin-top: 22px;
    padding-top: 16px;
    color: var(--muted);
    border-top: 1px solid var(--line);
  }

  .outline-help svg {
    flex: 0 0 16px;
    color: var(--brand-blue);
  }

  .outline-help p {
    margin: 0;
    font-size: 10px;
    line-height: 1.65;
  }

  @media (max-width: 1280px) {
    .docs-workspace {
      grid-template-columns: 204px minmax(0, 1fr);
    }

    .docs-outline {
      display: none;
    }
  }

  @media (max-width: 1120px) {
    .response-layout {
      grid-template-columns: 1fr;
    }

    .response-example {
      border-top: 1px solid var(--surface-strong-line);
      border-left: 0;
    }
  }

  @media (max-width: 899px) {
    .docs-workspace {
      display: block;
    }

    .docs-sidebar {
      position: sticky;
      top: 72px;
      z-index: 5;
      max-height: none;
      overflow-x: auto;
      background: var(--surface);
      border-right: 0;
      border-bottom: 1px solid var(--line);
    }

    .docs-sidebar > header,
    .gateway-summary {
      display: none;
    }

    .docs-sidebar nav {
      display: flex;
      width: max-content;
      min-width: 100%;
      padding: 8px;
    }

    .docs-sidebar nav button {
      white-space: nowrap;
    }

    .docs-section {
      padding: 28px 22px;
    }
  }

  @media (max-width: 680px) {
    .docs-page-header :deep(.arco-space) {
      width: 100%;
    }

    .quick-steps,
    .contract-notes,
    .practice-list {
      grid-template-columns: 1fr;
    }

    .practice-list li:nth-child(odd) {
      border-right: 0;
    }

    .sample-toolbar {
      align-items: stretch;
      flex-direction: column;
    }

    .sample-product-select {
      grid-template-columns: 1fr;
      margin-right: 0;
    }

    .sample-toolbar :deep(.arco-radio-group),
    .sample-toolbar :deep(.arco-btn) {
      width: 100%;
    }

    .sample-endpoint :deep(.arco-link) {
      display: none;
    }
  }
</style>
