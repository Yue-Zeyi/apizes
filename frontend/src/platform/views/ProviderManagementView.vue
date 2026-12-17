<template>
  <section>
    <header class="page-header">
      <div>
        <span class="page-kicker">供应渠道管理</span>
        <h2>供应渠道</h2>
        <p>集中维护上游服务、加密访问凭证与 API 商品路由优先级。</p>
      </div>
      <div class="header-actions">
        <a-button :loading="loading" @click="loadRows(page)"
          ><icon-refresh />刷新</a-button
        >
        <a-button type="primary" @click="openCreate"
          ><icon-plus />{{ createLabel }}</a-button
        >
      </div>
    </header>

    <div class="resource-tabs">
      <a-radio-group
        v-model="activeTab"
        type="button"
        @change="handleTabChange"
      >
        <a-radio value="providers">供应商</a-radio>
        <a-radio value="credentials">访问凭证</a-radio>
        <a-radio value="routes">商品路由</a-radio>
      </a-radio-group>
      <a-tag v-if="activeTab === 'routes' && scopedProduct" color="arcoblue">
        当前商品：{{ scopedProduct.name }} · {{ scopedProduct.code }}
      </a-tag>
    </div>

    <section class="content-band">
      <header class="band-header">
        <div>
          <h3>{{ tableTitle }}</h3>
          <span>{{ tableDescription }}</span>
        </div>
      </header>

      <a-table
        v-if="activeTab === 'providers'"
        :data="providerRows"
        :loading="loading"
        :pagination="false"
        :scroll="{ x: 1120 }"
        row-key="id"
      >
        <template #columns>
          <a-table-column title="供应商" :width="220">
            <template #cell="{ record }">
              <div class="primary-cell">
                <strong>{{ record.name }}</strong>
                <span class="mono">{{ record.code }}</span>
              </div>
            </template>
          </a-table-column>
          <a-table-column title="基础 URL" data-index="base_url" :width="300">
            <template #cell="{ record }"
              ><span class="mono url-text">{{
                record.base_url || '未配置'
              }}</span></template
            >
          </a-table-column>
          <a-table-column title="协议默认值" :width="260">
            <template #cell="{ record }">
              <div class="primary-cell">
                <strong>{{ adapterLabel(record.adapter) }}</strong>
                <span class="mono">
                  {{ record.default_content_type || 'application/json' }} ·
                  {{ record.timeout_ms || 5000 }} ms
                </span>
              </div>
            </template>
          </a-table-column>
          <a-table-column title="服务状态" :width="110">
            <template #cell="{ record }"
              ><a-tag :color="statusColor(record.status)">{{
                statusLabel(record.status)
              }}</a-tag></template
            >
          </a-table-column>
          <a-table-column title="健康状态" :width="120">
            <template #cell="{ record }">
              <span class="health-state"
                ><i :class="`health--${record.health_status}`"></i
                >{{ healthLabel(record.health_status) }}</span
              >
            </template>
          </a-table-column>
          <a-table-column
            title="更新时间"
            data-index="updated_at"
            :width="180"
          />
          <a-table-column title="操作" :width="90" fixed="right">
            <template #cell="{ record }"
              ><a-button type="text" @click="openProvider(record)"
                ><icon-edit />编辑</a-button
              ></template
            >
          </a-table-column>
        </template>
        <template #empty
          ><div class="empty-wrap"><a-empty description="暂无供应商" /></div
        ></template>
      </a-table>

      <a-table
        v-else-if="activeTab === 'credentials'"
        :data="credentialRows"
        :loading="loading"
        :pagination="false"
        :scroll="{ x: 880 }"
        row-key="id"
      >
        <template #columns>
          <a-table-column title="凭证名称" :width="210">
            <template #cell="{ record }"
              ><div class="primary-cell"
                ><strong>{{ record.name }}</strong
                ><span class="mono">ID {{ record.id }}</span></div
              ></template
            >
          </a-table-column>
          <a-table-column title="所属供应商" :width="190">
            <template #cell="{ record }">{{
              providerName(record.provider_id)
            }}</template>
          </a-table-column>
          <a-table-column title="已保存密钥" :width="270">
            <template #cell="{ record }">
              <div class="key-tags"
                ><a-tag
                  v-for="keyName in record.credential_keys"
                  :key="keyName"
                  >{{ keyName }}</a-tag
                ></div
              >
            </template>
          </a-table-column>
          <a-table-column title="状态" :width="100">
            <template #cell="{ record }"
              ><a-tag :color="statusColor(record.status)">{{
                statusLabel(record.status)
              }}</a-tag></template
            >
          </a-table-column>
          <a-table-column title="最近检查" :width="180">
            <template #cell="{ record }">{{
              record.last_checked_at || '尚未检查'
            }}</template>
          </a-table-column>
          <a-table-column title="操作" :width="150" fixed="right">
            <template #cell="{ record }">
              <a-button type="text" @click="openCredential(record)"
                ><icon-edit />编辑</a-button
              >
              <a-popconfirm
                content="删除后，关联路由将解除此凭证。确认删除？"
                :ok-button-props="{ status: 'danger' }"
                @ok="deleteCredential(record)"
              >
                <a-button type="text" status="danger"
                  ><icon-delete />删除</a-button
                >
              </a-popconfirm>
            </template>
          </a-table-column>
        </template>
        <template #empty
          ><div class="empty-wrap"><a-empty description="暂无访问凭证" /></div
        ></template>
      </a-table>

      <a-table
        v-else
        :data="routeRows"
        :loading="loading"
        :pagination="false"
        :scroll="{ x: 1320 }"
        row-key="id"
      >
        <template #columns>
          <a-table-column title="API 商品" :width="220">
            <template #cell="{ record }"
              ><div class="primary-cell"
                ><strong>{{ record.product?.name }}</strong
                ><span class="mono">{{ record.product?.code }}</span></div
              ></template
            >
          </a-table-column>
          <a-table-column title="供应商" :width="190">
            <template #cell="{ record }">{{ record.provider?.name }}</template>
          </a-table-column>
          <a-table-column title="凭证" :width="180">
            <template #cell="{ record }">{{
              record.credential?.name || '无需凭证'
            }}</template>
          </a-table-column>
          <a-table-column title="上游协议" :width="260">
            <template #cell="{ record }">
              <div class="primary-cell">
                <strong>{{ routeProtocol(record).method }}</strong>
                <span class="mono url-text">{{
                  routeProtocol(record).path
                }}</span>
              </div>
            </template>
          </a-table-column>
          <a-table-column title="优先级" data-index="priority" :width="90" />
          <a-table-column title="采购成本" :width="130">
            <template #cell="{ record }">{{
              formatMoney(record.cost_price)
            }}</template>
          </a-table-column>
          <a-table-column title="超时 / 重试" :width="150">
            <template #cell="{ record }"
              >{{ record.timeout_ms }} ms /
              {{ record.retry_limit }} 次</template
            >
          </a-table-column>
          <a-table-column title="状态" :width="100">
            <template #cell="{ record }"
              ><a-tag :color="statusColor(record.status)">{{
                statusLabel(record.status)
              }}</a-tag></template
            >
          </a-table-column>
          <a-table-column title="操作" :width="90" fixed="right">
            <template #cell="{ record }"
              ><a-button type="text" @click="openRoute(record)"
                ><icon-edit />编辑</a-button
              ></template
            >
          </a-table-column>
        </template>
        <template #empty
          ><div class="empty-wrap"><a-empty description="暂无商品路由" /></div
        ></template>
      </a-table>

      <footer class="pagination-bar">
        <a-pagination
          :current="page"
          :page-size="20"
          :total="total"
          show-total
          @change="loadRows"
        />
      </footer>
    </section>

    <a-drawer
      v-model:visible="providerVisible"
      width="min(720px, 100vw)"
      :footer="false"
      unmount-on-close
    >
      <template #title>{{
        providerEditingId ? '编辑供应商通道' : '新建供应商通道'
      }}</template>
      <div class="drawer-workspace">
        <header class="drawer-intro">
          <span>供应商协议</span>
          <h3>上游基础连接</h3>
          <p
            >这里只维护非敏感协议参数；AppKey、Token
            等密钥请在访问凭证中加密保存。</p
          >
        </header>
        <a-form :model="providerForm" layout="vertical">
          <div class="form-grid form-grid--2">
            <a-form-item label="供应商编码" required>
              <a-input
                v-model="providerForm.code"
                :disabled="Boolean(providerEditingId)"
                placeholder="juhe_data"
              />
            </a-form-item>
            <a-form-item label="供应商名称" required>
              <a-input v-model="providerForm.name" placeholder="聚合数据" />
            </a-form-item>
          </div>
          <a-form-item label="通道说明">
            <a-textarea
              v-model="providerForm.description"
              :max-length="2000"
              show-word-limit
              :auto-size="{ minRows: 3, maxRows: 6 }"
              placeholder="说明该供应商的数据范围、环境或适用业务"
            />
          </a-form-item>
          <div class="form-grid form-grid--2">
            <a-form-item label="适配器" required>
              <a-select v-model="providerForm.adapter">
                <a-option value="generic_http">配置型 HTTP</a-option>
                <a-option value="mock">本地 Mock</a-option>
              </a-select>
            </a-form-item>
            <a-form-item label="服务状态" required>
              <a-select v-model="providerForm.status">
                <a-option value="active">启用</a-option>
                <a-option value="inactive">停用</a-option>
              </a-select>
            </a-form-item>
          </div>
          <a-form-item
            label="BaseURL"
            :required="providerForm.adapter === 'generic_http'"
          >
            <a-input
              v-model="providerForm.base_url"
              placeholder="https://api.example.com"
            />
          </a-form-item>
          <div class="form-grid form-grid--2">
            <a-form-item label="默认 Content-Type" required>
              <a-select v-model="providerForm.default_content_type">
                <a-option value="application/json">application/json</a-option>
                <a-option value="application/x-www-form-urlencoded">
                  application/x-www-form-urlencoded
                </a-option>
                <a-option value="multipart/form-data"
                  >multipart/form-data</a-option
                >
                <a-option value="query">Query 参数</a-option>
              </a-select>
            </a-form-item>
            <a-form-item label="默认超时（毫秒）" required>
              <a-input-number
                v-model="providerForm.timeout_ms"
                :min="100"
                :max="60000"
                long
              />
            </a-form-item>
          </div>
        </a-form>

        <section class="row-editor">
          <header>
            <div>
              <strong>默认普通请求头</strong>
              <span
                >随该供应商全部请求携带；鉴权 Header 不允许在这里保存。</span
              >
            </div>
            <a-button size="small" @click="addProviderHeader">
              <icon-plus />添加请求头
            </a-button>
          </header>
          <div class="row-editor__labels row-editor__labels--headers">
            <span>请求头名称</span><span>请求头值</span><span>操作</span>
          </div>
          <div
            v-for="(header, index) in providerForm.headers"
            :key="header.rowId"
            class="mapping-row mapping-row--headers"
          >
            <a-input v-model="header.name" placeholder="X-Client-Version" />
            <a-input v-model="header.value" placeholder="2026-08" />
            <a-tooltip content="删除请求头">
              <a-button
                shape="circle"
                status="danger"
                aria-label="删除请求头"
                @click="removeProviderHeader(index)"
              >
                <icon-delete />
              </a-button>
            </a-tooltip>
          </div>
          <button
            v-if="!providerForm.headers.length"
            type="button"
            class="empty-add-row"
            @click="addProviderHeader"
          >
            <icon-plus /> 添加第一条普通请求头
          </button>
        </section>
        <div class="drawer-actions">
          <a-button @click="providerVisible = false">取消</a-button>
          <a-button type="primary" :loading="saving" @click="saveProvider">
            <icon-save />保存供应商
          </a-button>
        </div>
      </div>
    </a-drawer>

    <a-modal
      v-model:visible="credentialVisible"
      :footer="false"
      width="min(600px, calc(100vw - 32px))"
      unmount-on-close
    >
      <template #title>{{
        credentialEditingId ? '编辑访问凭证' : '新建访问凭证'
      }}</template>
      <a-form :model="credentialForm" layout="vertical" autocomplete="off">
        <a-form-item label="所属供应商" required>
          <a-select
            v-model="credentialForm.provider_id"
            :disabled="Boolean(credentialEditingId)"
            placeholder="选择供应商"
          >
            <a-option
              v-for="provider in options.providers"
              :key="provider.id"
              :value="provider.id"
              >{{ provider.name }} · {{ provider.code }}</a-option
            >
          </a-select>
        </a-form-item>
        <a-form-item label="凭证名称" required
          ><a-input v-model="credentialForm.name" placeholder="生产环境主账号"
        /></a-form-item>
        <a-form-item label="状态" required>
          <a-select v-model="credentialForm.status"
            ><a-option value="active">启用</a-option
            ><a-option value="inactive">停用</a-option></a-select
          >
        </a-form-item>
        <section v-if="credentialEditingId" class="secret-control">
          <div
            ><strong>替换全部密钥</strong
            ><span>关闭时仅更新名称和状态，原密钥保持不变。</span></div
          >
          <a-switch
            v-model="credentialForm.replaceSecrets"
            @change="prepareSecretRows"
          />
        </section>
        <section v-if="credentialForm.replaceSecrets" class="secret-editor">
          <header
            ><div
              ><strong>密钥键值</strong
              ><span>保存后只显示键名，密钥值无法再次读取。</span></div
            ><a-button size="small" @click="addSecretRow"
              ><icon-plus />添加</a-button
            ></header
          >
          <div
            v-for="(secret, index) in credentialForm.secrets"
            :key="secret.rowId"
            class="secret-row"
          >
            <a-input
              v-model="secret.key"
              :name="`credential-key-${secret.rowId}`"
              autocomplete="off"
              placeholder="app_key"
            />
            <a-input-password
              v-model="secret.value"
              :name="`credential-secret-${secret.rowId}`"
              autocomplete="new-password"
              placeholder="密钥值"
            />
            <a-tooltip content="删除此项"
              ><a-button
                shape="circle"
                status="danger"
                aria-label="删除密钥项"
                @click="removeSecretRow(index)"
                ><icon-delete /></a-button
            ></a-tooltip>
          </div>
        </section>
      </a-form>
      <div class="modal-actions"
        ><a-button @click="credentialVisible = false">取消</a-button
        ><a-button type="primary" :loading="saving" @click="saveCredential"
          ><icon-save />保存</a-button
        ></div
      >
    </a-modal>

    <a-drawer
      v-model:visible="routeVisible"
      width="min(980px, 100vw)"
      :footer="false"
      unmount-on-close
    >
      <template #title>{{
        routeEditingId ? '编辑商品供应商路由' : '新建商品供应商路由'
      }}</template>
      <div class="drawer-workspace route-workspace">
        <header class="drawer-intro">
          <span>路由映射</span>
          <h3>上游通道与字段映射</h3>
          <p
            >把平台统一字段转换为供应商协议，并定义成功、计费及统一响应规则。</p
          >
        </header>

        <section class="config-section">
          <header>
            <div
              ><strong>绑定与调度</strong
              ><span>确定商品、供应商、凭证和流量顺序。</span></div
            >
          </header>
          <a-form :model="routeForm" layout="vertical">
            <div class="form-grid form-grid--2">
              <a-form-item label="API 商品" required>
                <a-select
                  v-model="routeForm.product_id"
                  :disabled="Boolean(routeEditingId)"
                  allow-search
                  placeholder="选择商品"
                >
                  <a-option
                    v-for="product in options.products"
                    :key="product.id"
                    :value="product.id"
                  >
                    {{ product.name }} · {{ product.code }}
                  </a-option>
                </a-select>
              </a-form-item>
              <a-form-item label="供应商" required>
                <a-select
                  v-model="routeForm.provider_id"
                  :disabled="Boolean(routeEditingId)"
                  allow-search
                  placeholder="选择供应商"
                  @change="handleRouteProviderChange"
                >
                  <a-option
                    v-for="provider in options.providers"
                    :key="provider.id"
                    :value="provider.id"
                  >
                    {{ provider.name }} · {{ provider.code }}
                  </a-option>
                </a-select>
              </a-form-item>
            </div>
            <a-form-item label="加密访问凭证">
              <a-select
                v-model="routeForm.credential_id"
                allow-clear
                placeholder="无需凭证"
              >
                <a-option
                  v-for="credential in filteredCredentials"
                  :key="credential.id"
                  :value="credential.id"
                >
                  {{ credential.name }} ·
                  {{ credential.credential_keys.join(', ') }}
                </a-option>
              </a-select>
            </a-form-item>
            <div class="form-grid form-grid--4">
              <a-form-item label="优先级" required>
                <a-input-number v-model="routeForm.priority" :min="1" long />
              </a-form-item>
              <a-form-item label="采购成本" required>
                <a-input v-model="routeForm.cost_price" long>
                  <template #prefix>¥</template>
                </a-input>
              </a-form-item>
              <a-form-item label="超时（毫秒）" required>
                <a-input-number
                  v-model="routeForm.timeout_ms"
                  :min="100"
                  :max="60000"
                  long
                />
              </a-form-item>
              <a-form-item label="失败重试">
                <a-input-number
                  v-model="routeForm.retry_limit"
                  :min="0"
                  :max="3"
                  long
                />
              </a-form-item>
            </div>
            <div class="binary-setting route-status-setting">
              <div
                ><strong>启用路由</strong
                ><span>停用后网关不会选择该上游通道。</span></div
              >
              <a-switch
                :model-value="routeForm.status === 'active'"
                @change="routeForm.status = $event ? 'active' : 'inactive'"
              />
            </div>
          </a-form>
        </section>

        <section class="config-section">
          <header>
            <div
              ><strong>上游请求协议</strong
              ><span
                >路径会拼接供应商 BaseURL，预览不会发起真实调用。</span
              ></div
            >
            <span class="route-url-preview mono">{{ upstreamUrlPreview }}</span>
          </header>
          <a-form :model="routeForm.config" layout="vertical">
            <div class="form-grid route-protocol-grid">
              <a-form-item label="请求方法" required>
                <a-radio-group
                  v-model="routeForm.config.upstreamMethod"
                  type="button"
                >
                  <a-radio value="POST">POST</a-radio>
                  <a-radio value="GET">GET</a-radio>
                  <a-radio value="PUT">PUT</a-radio>
                  <a-radio value="PATCH">PATCH</a-radio>
                  <a-radio value="DELETE">DELETE</a-radio>
                </a-radio-group>
              </a-form-item>
              <a-form-item label="上游路径" required>
                <a-input
                  v-model="routeForm.config.upstreamPath"
                  placeholder="/v2/logistics/query"
                />
              </a-form-item>
              <a-form-item label="请求 Content-Type" required>
                <a-select v-model="routeForm.config.contentType">
                  <a-option value="">跟随供应商默认</a-option>
                  <a-option value="application/json"
                    >application/json（JSON）</a-option
                  >
                  <a-option value="application/x-www-form-urlencoded">
                    application/x-www-form-urlencoded（表单）
                  </a-option>
                  <a-option value="multipart/form-data">
                    multipart/form-data（文件/多段表单）
                  </a-option>
                  <a-option value="query">Query 参数</a-option>
                </a-select>
              </a-form-item>
              <a-form-item label="响应模式" required>
                <a-radio-group
                  v-model="routeForm.config.responseMode"
                  type="button"
                >
                  <a-radio value="mapped">字段映射</a-radio>
                  <a-radio value="raw">原样返回</a-radio>
                </a-radio-group>
              </a-form-item>
            </div>
          </a-form>
        </section>

        <section class="row-editor config-section">
          <header>
            <div
              ><strong>请求参数映射</strong
              ><span
                >只配置平台请求字段到上游字段的转换；供应商密钥请在下方单独注入。</span
              ></div
            >
            <a-button size="small" @click="addRequestMapping"
              ><icon-plus />新增映射</a-button
            >
          </header>
          <div class="row-editor__labels row-editor__labels--request">
            <span>平台来源字段</span><span>上游目标字段</span><span>位置</span
            ><span>默认值</span><span>操作</span>
          </div>
          <div
            v-for="(mapping, index) in routeForm.config.requestMappings"
            :key="`request-${index}`"
            class="mapping-row mapping-row--request"
          >
            <a-input
              v-model="mapping.source"
              placeholder="mobile / credential.api_key"
            />
            <a-input v-model="mapping.target" placeholder="phone" />
            <a-select v-model="mapping.location">
              <a-option value="query">Query</a-option>
              <a-option value="body">Body</a-option>
              <a-option value="header">Header</a-option>
            </a-select>
            <a-input v-model="mapping.default_value" placeholder="可选" />
            <a-tooltip content="删除映射">
              <a-button
                shape="circle"
                status="danger"
                aria-label="删除请求映射"
                @click="removeRequestMapping(index)"
              >
                <icon-delete />
              </a-button>
            </a-tooltip>
          </div>
          <button
            v-if="!routeForm.config.requestMappings.length"
            type="button"
            class="empty-add-row"
            @click="addRequestMapping"
            ><icon-plus /> 添加第一条请求参数映射</button
          >
        </section>

        <section class="row-editor config-section credential-injection-section">
          <header>
            <div>
              <strong>供应商凭证注入</strong>
              <span
                >把已加密保存的凭证放入上游 Query、Header 或
                Body。平台不会在页面回显密钥值。</span
              >
            </div>
            <a-button size="small" @click="addCredentialMapping">
              <icon-plus />新增凭证参数
            </a-button>
          </header>
          <a-alert v-if="!routeForm.credential_id" type="warning" show-icon>
            请先选择加密访问凭证，再配置需要注入的凭证字段。
          </a-alert>
          <div v-else class="credential-key-hint">
            当前凭证可用字段：
            <a-tag
              v-for="key in selectedCredentialKeys"
              :key="key"
              color="arcoblue"
              >{{ key }}</a-tag
            >
          </div>
          <div class="row-editor__labels row-editor__labels--credential">
            <span>凭证字段</span><span>上游目标字段</span><span>注入位置</span
            ><span>操作</span>
          </div>
          <div
            v-for="(mapping, index) in routeForm.config.credentialMappings ||
            []"
            :key="`credential-${index}`"
            class="mapping-row mapping-row--credential"
          >
            <a-select
              v-model="mapping.credential_key"
              allow-search
              allow-create
              placeholder="例如 api_key"
            >
              <a-option
                v-for="key in selectedCredentialKeys"
                :key="key"
                :value="key"
                >{{ key }}</a-option
              >
            </a-select>
            <a-input
              v-model="mapping.target"
              placeholder="例如 key / Authorization"
            />
            <a-select v-model="mapping.location">
              <a-option value="query">Query 参数</a-option>
              <a-option value="header">请求头 Header</a-option>
              <a-option value="body">JSON / 表单 Body</a-option>
            </a-select>
            <a-tooltip content="删除凭证注入">
              <a-button
                shape="circle"
                status="danger"
                aria-label="删除凭证注入"
                @click="removeCredentialMapping(index)"
              >
                <icon-delete />
              </a-button>
            </a-tooltip>
          </div>
          <button
            v-if="!(routeForm.config.credentialMappings || []).length"
            type="button"
            class="empty-add-row"
            @click="addCredentialMapping"
          >
            <icon-plus /> 添加第一条凭证注入
          </button>
        </section>

        <section class="row-editor config-section">
          <header>
            <div
              ><strong>响应字段映射</strong
              ><span>从上游 JSON 路径提取字段到平台统一 data。</span></div
            >
            <a-button size="small" @click="addResponseMapping"
              ><icon-plus />新增映射</a-button
            >
          </header>
          <div class="row-editor__labels row-editor__labels--response">
            <span>上游返回路径</span><span>平台输出字段</span><span>操作</span>
          </div>
          <div
            v-for="(mapping, index) in routeForm.config.responseMappings"
            :key="`response-${index}`"
            class="mapping-row mapping-row--response"
          >
            <a-input v-model="mapping.source_path" placeholder="data.result" />
            <a-input v-model="mapping.target" placeholder="result" />
            <a-tooltip content="删除映射">
              <a-button
                shape="circle"
                status="danger"
                aria-label="删除响应映射"
                @click="removeResponseMapping(index)"
              >
                <icon-delete />
              </a-button>
            </a-tooltip>
          </div>
          <button
            v-if="!routeForm.config.responseMappings.length"
            type="button"
            class="empty-add-row"
            @click="addResponseMapping"
            ><icon-plus /> 添加第一条响应字段映射</button
          >
        </section>

        <section class="config-section">
          <header
            ><div
              ><strong>响应判定与追踪</strong
              ><span
                >点路径示例：data.orderNo；等式规则示例：code=200。</span
              ></div
            ></header
          >
          <a-form :model="routeForm.config" layout="vertical">
            <div class="form-grid form-grid--2">
              <a-form-item label="成功判定" required>
                <a-input
                  v-model="routeForm.config.successRule"
                  placeholder="code=200"
                />
              </a-form-item>
              <a-form-item label="可计费判定">
                <a-input
                  v-model="routeForm.config.billableRule"
                  placeholder="留空表示成功即计费"
                />
              </a-form-item>
              <a-form-item label="上游单号路径">
                <a-input
                  v-model="routeForm.config.providerOrderPath"
                  placeholder="data.orderNo"
                />
              </a-form-item>
              <a-form-item label="业务码路径">
                <a-input
                  v-model="routeForm.config.businessCodePath"
                  placeholder="code"
                />
              </a-form-item>
              <a-form-item label="消息路径">
                <a-input
                  v-model="routeForm.config.messagePath"
                  placeholder="message"
                />
              </a-form-item>
            </div>
          </a-form>
        </section>

        <section class="config-section preview-input-grid">
          <JsonCodeEditor
            v-model="routeForm.sampleRequest"
            label="样例平台请求"
            :min-rows="6"
            :max-rows="12"
            placeholder='{"mobile":"13800138000"}'
          />
          <JsonCodeEditor
            v-model="routeForm.config.extraConfig"
            label="高级扩展配置"
            :min-rows="6"
            :max-rows="12"
            placeholder='{"custom_flag":true}'
          />
        </section>

        <div class="drawer-actions drawer-actions--sticky">
          <a-button @click="routeVisible = false">取消</a-button>
          <a-button :loading="previewing" @click="validateRoutePreview">
            <icon-eye />验证并预览
          </a-button>
          <a-button type="primary" :loading="saving" @click="saveRoute">
            <icon-save />保存路由
          </a-button>
        </div>
      </div>
    </a-drawer>

    <a-drawer
      v-model:visible="previewVisible"
      width="min(560px, 100vw)"
      :footer="false"
      unmount-on-close
    >
      <template #title>脱敏请求预览</template>
      <div class="preview-drawer">
        <a-alert type="success" show-icon>
          配置校验已通过。本预览只生成请求，不会调用上游接口。
        </a-alert>
        <a-descriptions v-if="routePreview" :column="1" bordered>
          <a-descriptions-item label="请求方法">{{
            routePreview.method
          }}</a-descriptions-item>
          <a-descriptions-item label="请求 URL"
            ><span class="mono preview-url">{{
              routePreview.url
            }}</span></a-descriptions-item
          >
          <a-descriptions-item label="Content-Type">{{
            routePreview.content_type
          }}</a-descriptions-item>
        </a-descriptions>
        <section v-if="routePreview" class="preview-code-section">
          <header
            ><strong>Headers / Query / Body</strong
            ><a-tag color="green">敏感字段已脱敏</a-tag></header
          >
          <pre>{{ routePreviewText }}</pre>
        </section>
      </div>
    </a-drawer>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue';
  import { useRoute, useRouter } from 'vue-router';
  import { Message } from '@arco-design/web-vue';
  import { request } from '../api/client';
  import JsonCodeEditor from '../components/JsonCodeEditor.vue';
  import type {
    CredentialOption,
    PageData,
    ProviderOption,
    ProviderOptionsData,
    RouteRow,
  } from '../types';
  import {
    apiErrorMessage,
    credentialsForProvider,
  } from '../utils/admin-forms';
  import { formatMoney } from '../utils/billing';
  import {
    buildRoutePayload,
    providerHeaderRowsToRecord,
    providerHeadersToRows,
    routeConfigToForm,
    validateRouteVisualConfig,
  } from '../utils/provider-config';
  import type {
    CredentialMappingForm,
    ProviderHeaderRow,
    RouteVisualConfigForm,
  } from '../utils/provider-config';

  type ProviderTab = 'providers' | 'credentials' | 'routes';
  interface SecretRow {
    rowId: number;
    key: string;
    value: string;
  }
  interface RoutePreview {
    method: string;
    url: string;
    content_type: string | null;
    headers: Record<string, unknown>;
    query: Record<string, unknown>;
    body: Record<string, unknown>;
  }
  interface RoutePreviewResponse {
    valid: boolean;
    normalized_config: Record<string, unknown>;
    preview: RoutePreview;
  }

  const currentRoute = useRoute();
  const router = useRouter();
  const initialTab = String(currentRoute.query.tab || 'providers');
  const activeTab = ref<ProviderTab>(
    ['providers', 'credentials', 'routes'].includes(initialTab)
      ? (initialTab as ProviderTab)
      : 'providers'
  );
  const scopedProductId = computed<number | undefined>(() => {
    const productId = Number(currentRoute.query.product_id);
    return Number.isSafeInteger(productId) && productId > 0
      ? productId
      : undefined;
  });
  const loading = ref(false);
  const saving = ref(false);
  const previewing = ref(false);
  const page = ref(1);
  const total = ref(0);
  const providerRows = ref<ProviderOption[]>([]);
  const credentialRows = ref<CredentialOption[]>([]);
  const routeRows = ref<RouteRow[]>([]);
  const options = reactive<ProviderOptionsData>({
    products: [],
    providers: [],
    credentials: [],
  });

  const providerVisible = ref(false);
  const providerEditingId = ref<number>();
  const providerForm = reactive<{
    code: string;
    name: string;
    description: string;
    adapter: string;
    base_url: string;
    default_content_type: string;
    timeout_ms: number;
    status: string;
    headers: ProviderHeaderRow[];
  }>({
    code: '',
    name: '',
    description: '',
    adapter: 'generic_http',
    base_url: '',
    default_content_type: 'application/json',
    timeout_ms: 5000,
    status: 'active',
    headers: [],
  });
  const credentialVisible = ref(false);
  const credentialEditingId = ref<number>();
  const editingCredentialKeys = ref<string[]>([]);
  const credentialForm = reactive<{
    provider_id?: number;
    name: string;
    status: string;
    replaceSecrets: boolean;
    secrets: SecretRow[];
  }>({
    provider_id: undefined,
    name: '',
    status: 'active',
    replaceSecrets: true,
    secrets: [],
  });
  const routeVisible = ref(false);
  const routeEditingId = ref<number>();
  const previewVisible = ref(false);
  const routePreview = ref<RoutePreview>();
  const routeForm = reactive<{
    product_id?: number;
    provider_id?: number;
    credential_id?: number;
    priority: number;
    cost_price: string;
    timeout_ms: number;
    retry_limit: number;
    status: string;
    sampleRequest: Record<string, unknown>;
    config: RouteVisualConfigForm;
  }>({
    priority: 100,
    cost_price: '0',
    timeout_ms: 5000,
    retry_limit: 0,
    status: 'active',
    sampleRequest: {},
    config: routeConfigToForm({}),
  });
  let secretSequence = 0;
  let headerSequence = 0;

  const createLabel = computed(
    () =>
      ({ providers: '新建供应商', credentials: '新建凭证', routes: '新建路由' }[
        activeTab.value
      ])
  );
  const tableTitle = computed(
    () =>
      ({
        providers: '供应商目录',
        credentials: '加密访问凭证',
        routes: '商品供应商路由',
      }[activeTab.value])
  );
  const tableDescription = computed(
    () =>
      ({
        providers: '维护上游主体与服务健康状态',
        credentials: '密钥值加密保存且不会通过接口回显',
        routes: '数值越小优先级越高，同一商品按优先级选择上游',
      }[activeTab.value])
  );
  const filteredCredentials = computed(() =>
    credentialsForProvider(options.credentials, routeForm.provider_id)
  );
  const scopedProduct = computed(() =>
    options.products.find((item) => item.id === scopedProductId.value)
  );
  const selectedRouteProvider = computed(() =>
    options.providers.find((item) => item.id === routeForm.provider_id)
  );
  const selectedCredentialKeys = computed(
    () =>
      filteredCredentials.value.find(
        (item) => item.id === routeForm.credential_id
      )?.credential_keys || []
  );
  const upstreamUrlPreview = computed(() => {
    const baseUrl =
      selectedRouteProvider.value?.base_url || 'https://supplier.example.com';
    return `${baseUrl.replace(/\/$/, '')}${
      routeForm.config.upstreamPath || '/path'
    }`;
  });
  const routePreviewText = computed(() =>
    JSON.stringify(
      routePreview.value
        ? {
            headers: routePreview.value.headers,
            query: routePreview.value.query,
            body: routePreview.value.body,
          }
        : {},
      null,
      2
    )
  );

  const statusLabel = (status: string): string =>
    ({ active: '启用', inactive: '停用' }[status] || '状态未知');
  const statusColor = (status: string): string =>
    status === 'active' ? 'green' : 'gray';
  const healthLabel = (status: string): string =>
    ({ healthy: '健康', unhealthy: '异常', unknown: '未知' }[status] ||
    '健康状态未知');
  const adapterLabel = (adapter?: string): string =>
    ({ generic_http: '配置型 HTTP', mock: '本地模拟' }[adapter || ''] ||
    '其他适配方式');
  const routeProtocol = (
    routeRow: RouteRow
  ): { method: string; path: string } => {
    const config = routeConfigToForm(routeRow.config);
    return {
      method: config.upstreamMethod,
      path: config.upstreamPath || '未配置上游路径',
    };
  };
  const providerName = (providerId: number): string =>
    options.providers.find((item) => item.id === providerId)?.name ||
    `供应商 ${providerId}`;

  const loadOptions = async (): Promise<void> => {
    try {
      Object.assign(
        options,
        await request<ProviderOptionsData>({
          url: '/admin/v1/provider-options',
        })
      );
    } catch (error) {
      Message.error(apiErrorMessage(error, '供应商表单选项加载失败'));
    }
  };
  const loadRows = async (nextPage = 1): Promise<void> => {
    loading.value = true;
    try {
      if (activeTab.value === 'providers') {
        const response = await request<PageData<ProviderOption>>({
          url: '/admin/v1/providers',
          params: { page: nextPage },
        });
        providerRows.value = response.data;
        total.value = response.total || 0;
        page.value = response.current_page || nextPage;
      } else if (activeTab.value === 'credentials') {
        const response = await request<PageData<CredentialOption>>({
          url: '/admin/v1/provider-credentials',
          params: { page: nextPage },
        });
        credentialRows.value = response.data;
        total.value = response.total || 0;
        page.value = response.current_page || nextPage;
      } else {
        const response = await request<PageData<RouteRow>>({
          url: '/admin/v1/routes',
          params: {
            page: nextPage,
            ...(scopedProductId.value
              ? { product_id: scopedProductId.value }
              : {}),
          },
        });
        routeRows.value = response.data;
        total.value = response.total || 0;
        page.value = response.current_page || nextPage;
      }
    } catch (error) {
      Message.error(apiErrorMessage(error, '供应商配置加载失败'));
    } finally {
      loading.value = false;
    }
  };
  const handleTabChange = (): void => {
    router.replace({
      query: {
        ...(activeTab.value === 'routes' && scopedProductId.value
          ? { product_id: String(scopedProductId.value) }
          : {}),
        tab: activeTab.value,
      },
    });
    loadRows(1);
  };

  const newProviderHeader = (name = '', value = ''): ProviderHeaderRow => {
    headerSequence += 1;
    return { rowId: headerSequence, name, value };
  };
  const addProviderHeader = (): void => {
    providerForm.headers.push(newProviderHeader());
  };
  const removeProviderHeader = (index: number): void => {
    providerForm.headers.splice(index, 1);
  };
  const openProvider = (row?: ProviderOption): void => {
    providerEditingId.value = row?.id;
    Object.assign(providerForm, {
      code: row?.code || '',
      name: row?.name || '',
      description: row?.description || '',
      adapter: row?.adapter || 'generic_http',
      base_url: row?.base_url || '',
      default_content_type: row?.default_content_type || 'application/json',
      timeout_ms: row?.timeout_ms || 5000,
      status: row?.status || 'active',
      headers: providerHeadersToRows(row?.default_headers).map((header) =>
        newProviderHeader(header.name, header.value)
      ),
    });
    providerVisible.value = true;
  };
  const saveProvider = async (): Promise<void> => {
    if (!providerForm.code.trim() || !providerForm.name.trim()) {
      Message.warning('请填写供应商编码和名称');
      return;
    }
    if (
      providerForm.adapter === 'generic_http' &&
      !providerForm.base_url.trim()
    ) {
      Message.warning('配置型 HTTP 供应商必须填写 BaseURL');
      return;
    }
    let defaultHeaders: Record<string, string>;
    try {
      defaultHeaders = providerHeaderRowsToRecord(providerForm.headers);
    } catch (error) {
      Message.warning(
        error instanceof Error ? error.message : '请求头配置不完整'
      );
      return;
    }
    saving.value = true;
    try {
      const data: Record<string, unknown> = {
        name: providerForm.name.trim(),
        description: providerForm.description.trim() || null,
        adapter: providerForm.adapter,
        base_url: providerForm.base_url.trim() || null,
        default_content_type: providerForm.default_content_type,
        default_headers: defaultHeaders,
        timeout_ms: providerForm.timeout_ms,
        status: providerForm.status,
      };
      if (!providerEditingId.value) data.code = providerForm.code.trim();
      await request({
        url: providerEditingId.value
          ? `/admin/v1/providers/${providerEditingId.value}`
          : '/admin/v1/providers',
        method: providerEditingId.value ? 'put' : 'post',
        data,
      });
      Message.success('供应商已保存');
      providerVisible.value = false;
      await Promise.all([loadOptions(), loadRows(page.value)]);
    } catch (error) {
      Message.error(apiErrorMessage(error, '供应商保存失败'));
    } finally {
      saving.value = false;
    }
  };

  const newSecretRow = (key = ''): SecretRow => {
    secretSequence += 1;
    return { rowId: secretSequence, key, value: '' };
  };
  const openCredential = (row?: CredentialOption): void => {
    credentialEditingId.value = row?.id;
    editingCredentialKeys.value = row?.credential_keys || [];
    Object.assign(credentialForm, {
      provider_id: row?.provider_id,
      name: row?.name || '',
      status: row?.status || 'active',
      replaceSecrets: !row,
      secrets: row
        ? row.credential_keys.map((key) => newSecretRow(key))
        : [newSecretRow()],
    });
    credentialVisible.value = true;
  };
  const prepareSecretRows = (): void => {
    if (credentialForm.replaceSecrets && !credentialForm.secrets.length) {
      credentialForm.secrets = editingCredentialKeys.value.length
        ? editingCredentialKeys.value.map((key) => newSecretRow(key))
        : [newSecretRow()];
    }
  };
  const addSecretRow = (): void => {
    credentialForm.secrets.push(newSecretRow());
  };
  const removeSecretRow = (index: number): void => {
    credentialForm.secrets.splice(index, 1);
  };
  const secretPayload = (): Record<string, string> | null => {
    if (!credentialForm.replaceSecrets) return null;
    const entries = credentialForm.secrets.map(
      (item) => [item.key.trim(), item.value] as const
    );
    if (!entries.length || entries.some(([key, value]) => !key || !value)) {
      throw new Error('请完整填写至少一组密钥键值');
    }
    if (new Set(entries.map(([key]) => key)).size !== entries.length) {
      throw new Error('密钥名称不能重复');
    }
    return Object.fromEntries(entries);
  };
  const saveCredential = async (): Promise<void> => {
    if (!credentialForm.provider_id || !credentialForm.name.trim()) {
      Message.warning('请选择供应商并填写凭证名称');
      return;
    }
    let credentials: Record<string, string> | null;
    try {
      credentials = secretPayload();
    } catch (error) {
      Message.warning(
        error instanceof Error ? error.message : '密钥填写不完整'
      );
      return;
    }
    saving.value = true;
    try {
      const data: Record<string, unknown> = {
        name: credentialForm.name.trim(),
        status: credentialForm.status,
      };
      if (!credentialEditingId.value)
        data.provider_id = credentialForm.provider_id;
      if (credentials) data.credentials = credentials;
      await request({
        url: credentialEditingId.value
          ? `/admin/v1/provider-credentials/${credentialEditingId.value}`
          : '/admin/v1/provider-credentials',
        method: credentialEditingId.value ? 'put' : 'post',
        data,
      });
      Message.success('访问凭证已保存');
      credentialVisible.value = false;
      await Promise.all([loadOptions(), loadRows(page.value)]);
    } catch (error) {
      Message.error(apiErrorMessage(error, '访问凭证保存失败'));
    } finally {
      saving.value = false;
    }
  };
  const deleteCredential = async (row: CredentialOption): Promise<void> => {
    try {
      await request({
        url: `/admin/v1/provider-credentials/${row.id}`,
        method: 'delete',
      });
      Message.success('访问凭证已删除');
      await Promise.all([loadOptions(), loadRows(page.value)]);
    } catch (error) {
      Message.error(apiErrorMessage(error, '访问凭证删除失败'));
    }
  };

  const openRoute = (row?: RouteRow): void => {
    routeEditingId.value = row?.id;
    routePreview.value = undefined;
    Object.assign(routeForm, {
      product_id: row?.product_id || scopedProductId.value,
      provider_id: row?.provider_id,
      credential_id: row?.credential_id || undefined,
      priority: row?.priority || 100,
      cost_price: String(row?.cost_price || '0'),
      timeout_ms: row?.timeout_ms || 5000,
      retry_limit: row?.retry_limit || 0,
      status: row?.status || 'active',
      sampleRequest: {},
      config: routeConfigToForm(row?.config),
    });
    routeVisible.value = true;
  };
  const openCreate = (): void => {
    if (activeTab.value === 'providers') openProvider();
    else if (activeTab.value === 'credentials') openCredential();
    else openRoute();
  };
  const handleRouteProviderChange = (): void => {
    if (
      !filteredCredentials.value.some(
        (item) => item.id === routeForm.credential_id
      )
    ) {
      routeForm.credential_id = undefined;
    }
    if (!routeEditingId.value && selectedRouteProvider.value?.timeout_ms) {
      routeForm.timeout_ms = selectedRouteProvider.value.timeout_ms;
    }
  };
  const addRequestMapping = (): void => {
    routeForm.config.requestMappings.push({
      source: '',
      target: '',
      location: 'body',
      default_value: '',
    });
  };
  const addCredentialMapping = (): void => {
    if (!routeForm.config.credentialMappings)
      routeForm.config.credentialMappings = [];
    routeForm.config.credentialMappings.push({
      credential_key: selectedCredentialKeys.value[0] || '',
      target: '',
      location: 'query',
    } satisfies CredentialMappingForm);
  };
  const removeCredentialMapping = (index: number): void => {
    routeForm.config.credentialMappings?.splice(index, 1);
  };
  const removeRequestMapping = (index: number): void => {
    routeForm.config.requestMappings.splice(index, 1);
  };
  const addResponseMapping = (): void => {
    routeForm.config.responseMappings.push({ source_path: '', target: '' });
  };
  const removeResponseMapping = (index: number): void => {
    routeForm.config.responseMappings.splice(index, 1);
  };
  const routePayload = (): Record<string, unknown> | null => {
    if (!routeForm.product_id || !routeForm.provider_id) {
      Message.warning('请选择 API 商品和供应商');
      return null;
    }
    const configErrors = validateRouteVisualConfig(routeForm.config);
    if (configErrors.length) {
      Message.warning(configErrors[0]);
      return null;
    }
    return buildRoutePayload({
      productId: routeForm.product_id,
      providerId: routeForm.provider_id,
      credentialId: routeForm.credential_id,
      priority: routeForm.priority,
      costPrice: routeForm.cost_price,
      timeoutMs: routeForm.timeout_ms,
      retryLimit: routeForm.retry_limit,
      status: routeForm.status,
      sampleRequest: routeForm.sampleRequest,
      config: routeForm.config,
    });
  };
  const validateRoutePreview = async (): Promise<void> => {
    const data = routePayload();
    if (!data) return;
    previewing.value = true;
    try {
      const response = await request<RoutePreviewResponse>({
        url: '/admin/v1/routes/validate',
        method: 'post',
        data,
      });
      routePreview.value = response.preview;
      routeForm.config = routeConfigToForm(response.normalized_config);
      previewVisible.value = true;
    } catch (error) {
      Message.error(apiErrorMessage(error, '路由配置校验失败'));
    } finally {
      previewing.value = false;
    }
  };
  const saveRoute = async (): Promise<void> => {
    const data = routePayload();
    if (!data) return;
    delete data.sample_request;
    if (routeEditingId.value) {
      delete data.product_id;
      delete data.provider_id;
    }
    saving.value = true;
    try {
      await request({
        url: routeEditingId.value
          ? `/admin/v1/routes/${routeEditingId.value}`
          : '/admin/v1/routes',
        method: routeEditingId.value ? 'put' : 'post',
        data,
      });
      Message.success('商品路由已保存');
      routeVisible.value = false;
      await loadRows(page.value);
    } catch (error) {
      Message.error(apiErrorMessage(error, '商品路由保存失败'));
    } finally {
      saving.value = false;
    }
  };

  onMounted(async () => {
    await Promise.all([loadOptions(), loadRows()]);
  });
</script>

<style scoped lang="less">
  .header-actions,
  .modal-actions {
    display: flex;
    gap: 8px;
  }
  .resource-tabs {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 12px;
  }
  .band-header > div {
    display: flex;
    align-items: baseline;
    gap: 10px;
  }
  .band-header span,
  .primary-cell span,
  .secret-control span,
  .secret-editor header span {
    color: var(--color-text-3);
    font-size: 11px;
  }
  .primary-cell strong,
  .primary-cell span,
  .secret-control strong,
  .secret-control span,
  .secret-editor header strong,
  .secret-editor header span {
    display: block;
  }
  .primary-cell span {
    margin-top: 3px;
  }
  .url-text {
    display: block;
    max-width: 280px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .health-state {
    display: inline-flex;
    align-items: center;
    gap: 7px;
  }
  .health-state i {
    width: 7px;
    height: 7px;
    background: var(--color-text-4);
    border-radius: 50%;
  }
  .health-state .health--healthy {
    background: rgb(var(--success-6));
  }
  .health-state .health--unhealthy {
    background: rgb(var(--danger-6));
  }
  .key-tags {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
  }
  .pagination-bar {
    display: flex;
    justify-content: flex-end;
    padding: 14px 16px;
    border-top: 1px solid var(--color-border-1);
  }
  .modal-actions {
    justify-content: flex-end;
    padding-top: 16px;
    background: var(--color-bg-popup);
    border-top: 1px solid var(--color-border-2);
  }
  .secret-control,
  .secret-editor header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
  }
  .secret-control {
    margin-bottom: 16px;
    padding: 13px 14px;
    background: var(--color-fill-1);
    border: 1px solid var(--color-border-2);
    border-radius: 6px;
  }
  .secret-editor {
    margin-bottom: 18px;
    padding: 14px;
    background: var(--color-bg-popup);
    border: 1px solid var(--color-border-2);
    border-radius: 6px;
  }
  .secret-editor header {
    margin-bottom: 12px;
  }
  .secret-row {
    display: grid;
    grid-template-columns: minmax(120px, 0.8fr) minmax(180px, 1.2fr) 32px;
    gap: 8px;
    margin-top: 8px;
  }
  .drawer-workspace {
    min-height: 100%;
    color: var(--color-text-1);
    background: var(--color-bg-popup);
  }
  .drawer-intro {
    padding-bottom: 18px;
    border-bottom: 1px solid var(--color-border-1);
  }
  .drawer-intro > span {
    color: rgb(var(--primary-6));
    font-size: 9px;
    font-weight: 700;
  }
  .drawer-intro h3 {
    margin: 5px 0 4px;
    font-size: 20px;
  }
  .drawer-intro p,
  .config-section > header span,
  .row-editor > header span {
    margin: 0;
    color: var(--color-text-3);
    font-size: 12px;
  }
  .drawer-workspace > .arco-form {
    margin-top: 20px;
  }
  .form-grid {
    display: grid;
    gap: 0 14px;
  }
  .form-grid--2 {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .form-grid--4 {
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }
  .row-editor,
  .config-section {
    margin-top: 18px;
    padding-top: 18px;
    border-top: 1px solid var(--color-border-2);
  }
  .row-editor > header,
  .config-section > header,
  .preview-code-section > header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin-bottom: 12px;
  }
  .row-editor > header strong,
  .row-editor > header span,
  .config-section > header strong,
  .config-section > header span {
    display: block;
  }
  .row-editor__labels,
  .mapping-row {
    display: grid;
    align-items: center;
    gap: 8px;
  }
  .row-editor__labels {
    padding: 8px 10px;
    color: var(--color-text-3);
    background: var(--color-fill-1);
    border: 1px solid var(--color-border-1);
    border-bottom: 0;
    font-size: 11px;
    font-weight: 600;
  }
  .row-editor__labels--headers,
  .mapping-row--headers {
    grid-template-columns: minmax(150px, 0.8fr) minmax(200px, 1.2fr) 34px;
  }
  .row-editor__labels--request,
  .mapping-row--request {
    grid-template-columns:
      minmax(170px, 1.15fr) minmax(150px, 1fr) 110px minmax(120px, 0.8fr)
      34px;
  }
  .row-editor__labels--response,
  .mapping-row--response {
    grid-template-columns: minmax(220px, 1fr) minmax(220px, 1fr) 34px;
  }
  .row-editor__labels--credential,
  .mapping-row--credential {
    grid-template-columns: minmax(160px, 0.9fr) minmax(190px, 1.1fr) 170px 34px;
  }
  .credential-key-hint {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 10px;
    color: var(--color-text-3);
    font-size: 12px;
  }
  .mapping-row {
    padding: 9px;
    background: var(--color-bg-popup);
    border: 1px solid var(--color-border-1);
    border-bottom: 0;
  }
  .mapping-row:last-of-type {
    border-bottom: 1px solid var(--color-border-1);
  }
  .empty-add-row {
    width: 100%;
    min-height: 48px;
    color: var(--color-text-3);
    background: var(--color-bg-popup);
    border: 1px dashed var(--color-border-3);
    cursor: pointer;
  }
  .empty-add-row:hover {
    color: rgb(var(--primary-6));
    background: var(--color-primary-light-1);
    border-color: rgb(var(--primary-6));
  }
  .drawer-actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 22px;
    padding-top: 16px;
    border-top: 1px solid var(--color-border-2);
  }
  .drawer-actions--sticky {
    position: sticky;
    bottom: -16px;
    z-index: 2;
    margin: 24px -16px -16px;
    padding: 14px 16px;
    background: var(--color-bg-popup);
  }
  .route-protocol-grid {
    grid-template-columns: minmax(312px, 0.8fr) minmax(260px, 1.2fr) 220px;
  }
  .route-url-preview {
    max-width: 52%;
    overflow: hidden;
    color: rgb(var(--primary-6)) !important;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .route-status-setting {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 12px 14px;
    background: var(--color-fill-1);
    border: 1px solid var(--color-border-1);
    border-radius: 6px;
  }
  .route-status-setting strong,
  .route-status-setting span {
    display: block;
  }
  .route-status-setting span {
    margin-top: 3px;
    color: var(--color-text-3);
    font-size: 11px;
  }
  .preview-input-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
  }
  .preview-drawer .arco-alert {
    margin-bottom: 16px;
  }
  .preview-drawer {
    color: var(--color-text-1);
    background: var(--color-bg-popup);
  }
  .preview-url {
    overflow-wrap: anywhere;
  }
  .preview-code-section {
    margin-top: 18px;
  }
  .preview-code-section pre {
    max-height: 56vh;
    margin: 0;
    padding: 16px;
    overflow: auto;
    color: var(--brand-blue-soft);
    background: var(--surface-strong);
    border: 1px solid var(--surface-strong-line);
    border-radius: 5px;
    font-family: 'SFMono-Regular', Consolas, monospace;
    font-size: 12px;
    line-height: 1.65;
    white-space: pre-wrap;
    word-break: break-word;
  }
  :deep(.arco-drawer) {
    max-width: 100vw;
  }
  @media (max-width: 860px) {
    .route-protocol-grid {
      grid-template-columns: minmax(312px, 0.85fr) minmax(220px, 1.15fr);
    }
  }
  @media (max-width: 620px) {
    .header-actions {
      width: 100%;
    }
    .header-actions .arco-btn {
      flex: 1;
    }
    .band-header > div {
      align-items: flex-start;
      flex-direction: column;
      gap: 3px;
    }
    .resource-tabs {
      align-items: flex-start;
      flex-direction: column;
    }
    .form-grid--2,
    .form-grid--4,
    .route-protocol-grid,
    .preview-input-grid {
      grid-template-columns: 1fr;
    }
    .row-editor__labels {
      display: none;
    }
    .mapping-row--headers,
    .mapping-row--request,
    .mapping-row--response,
    .mapping-row--credential {
      grid-template-columns: 1fr 34px;
    }
    .mapping-row--headers > :nth-child(2),
    .mapping-row--request > :nth-child(2),
    .mapping-row--request > :nth-child(3),
    .mapping-row--request > :nth-child(4),
    .mapping-row--response > :nth-child(2) {
      grid-column: 1 / -1;
    }
    .mapping-row--credential > :nth-child(2),
    .mapping-row--credential > :nth-child(3) {
      grid-column: 1 / -1;
    }
    .mapping-row > :last-child {
      grid-column: 2;
      grid-row: 1;
    }
    .route-url-preview {
      max-width: 100%;
    }
    .drawer-actions--sticky {
      flex-wrap: wrap;
    }
    .secret-row {
      grid-template-columns: 1fr 32px;
    }
    .secret-row > :nth-child(2) {
      grid-column: 1 / -1;
      grid-row: 2;
    }
    .secret-row > :last-child {
      grid-column: 2;
      grid-row: 1;
    }
  }
</style>
