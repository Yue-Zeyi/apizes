<template>
  <section class="settings-page">
    <header class="settings-hero">
      <div class="settings-hero-copy">
        <div class="hero-eyebrow"><span></span>系统治理 · 运行参数</div>
        <h2>{{ settingsPageTitle }}</h2>
        <p>{{
          isSettingsIndex
            ? '按业务分区维护运行参数，敏感凭证与支付产品权限分开管理。'
            : activeGroupDescription
        }}</p>
      </div>
      <div class="settings-hero-actions">
        <a-button
          v-if="!isSettingsIndex"
          type="text"
          @click="
            router.push(
              isPaymentChannelPage
                ? '/admin/settings/payment'
                : '/admin/settings'
            )
          "
          ><icon-left />返回配置中心</a-button
        >
        <span v-if="!canEdit" class="readonly-pill"><icon-lock />只读模式</span>
        <a-tag class="priority-tag" color="arcoblue"
          ><icon-info-circle />数据库配置优先</a-tag
        >
        <a-button :loading="loading" @click="load"
          ><icon-refresh />刷新</a-button
        >
        <a-button
          v-if="hasChanges && canEdit"
          type="primary"
          :loading="savingAll"
          @click="saveAll"
          ><icon-save />保存全部
          <span class="action-count">{{ changedCount }}</span></a-button
        >
      </div>
    </header>

    <section v-if="isSettingsIndex" class="settings-overview content-band">
      <div class="overview-heading">
        <span>配置概览</span>
        <small>数据库存储 · 修改后即时生效</small>
      </div>
      <div class="overview-stats">
        <div class="overview-stat">
          <span class="stat-icon stat-icon--brand"><icon-settings /></span>
          <div
            ><strong>{{ totalItems }}</strong
            ><small>配置项</small></div
          >
        </div>
        <div class="overview-stat">
          <span class="stat-icon stat-icon--green"><icon-check-circle /></span>
          <div
            ><strong>{{ configuredCount }}</strong
            ><small>已完成配置</small></div
          >
        </div>
        <div
          class="overview-stat"
          :class="{ 'overview-stat--alert': changedCount }"
        >
          <span class="stat-icon stat-icon--orange"><icon-edit /></span>
          <div
            ><strong>{{ changedCount }}</strong
            ><small>待保存修改</small></div
          >
        </div>
        <div class="overview-stat">
          <span class="stat-icon stat-icon--slate"><icon-lock /></span>
          <div
            ><strong>{{ sensitiveCount }}</strong
            ><small>敏感配置</small></div
          >
        </div>
      </div>
    </section>

    <a-alert
      v-if="isSettingsIndex"
      class="settings-notice"
      type="info"
      show-icon
    >
      <template #icon><icon-safe /></template>
      <div class="notice-copy">
        <strong>配置安全提示</strong>
        <span
          >敏感密钥采用加密存储，仅显示配置状态；应用密钥、数据库密码、Redis
          密码和文件根目录仍由部署环境管理。</span
        >
      </div>
    </a-alert>

    <nav
      v-if="groups.length"
      class="settings-topnav content-band"
      aria-label="系统配置分组"
    >
      <div class="settings-topnav-heading">
        <span class="panel-kicker">配置模块</span>
        <strong>选择配置分组</strong>
        <small>{{ groups.length }} 个模块独立维护</small>
      </div>
      <div class="settings-topnav-tabs" role="tablist">
        <button
          v-for="group in groups"
          :key="group.group"
          type="button"
          role="tab"
          :aria-selected="!isSettingsIndex && activeGroup === group.group"
          class="settings-topnav-tab"
          :class="{ active: !isSettingsIndex && activeGroup === group.group }"
          @click="navigateSettingGroup(group.group)"
        >
          <span class="settings-topnav-tab-icon">
            <component :is="groupIcon(group.group)" />
          </span>
          <span class="settings-topnav-tab-copy">
            <strong>{{ group.group }}</strong>
            <small
              >{{ groupStats(group).configured }}/{{
                groupStats(group).total
              }}
              已配置</small
            >
          </span>
          <span
            v-if="groupStats(group).changed"
            class="settings-topnav-dirty"
            >{{ groupStats(group).changed }}</span
          >
        </button>
      </div>
    </nav>

    <section
      v-if="isSettingsIndex && groups.length"
      class="settings-index content-band"
    >
      <header class="settings-index-header">
        <div>
          <span class="panel-kicker">配置导航</span>
          <h3>选择要维护的系统模块</h3>
          <p
            >每个模块独立保存、独立校验，支付和存储配置不会再与基础参数混排。</p
          >
        </div>
        <a-tag color="arcoblue">{{ groups.length }} 个模块</a-tag>
      </header>
      <div class="settings-index-grid">
        <button
          v-for="group in groups"
          :key="group.group"
          type="button"
          class="settings-index-card"
          @click="navigateSettingGroup(group.group)"
        >
          <span class="settings-index-icon"
            ><component :is="groupIcon(group.group)"
          /></span>
          <span class="settings-index-copy">
            <strong>{{ group.group }}</strong>
            <small>{{
              groupDescriptions[group.group] || '维护该模块的系统运行参数。'
            }}</small>
            <span class="settings-index-meta">
              <span
                >{{ groupStats(group).configured }}/{{
                  groupStats(group).total
                }}
                项已配置</span
              >
              <span>{{ groupStats(group).completion }}%</span>
            </span>
            <a-progress
              :percent="groupStats(group).completion"
              :show-text="false"
              size="small"
            />
          </span>
          <icon-right class="settings-index-arrow" />
        </button>
      </div>
    </section>

    <a-empty
      v-if="isSettingsIndex && !groups.length && !loading"
      class="settings-empty-state content-band"
      :description="loadError || '暂无可用配置模块'"
    >
      <template #extra>
        <a-button type="primary" @click="load">重新加载</a-button>
      </template>
    </a-empty>

    <template v-else>
      <div class="settings-layout">
        <main class="settings-content">
          <a-spin :loading="loading">
            <section
              v-if="activeItems.length"
              class="content-band settings-panel"
              :class="{
                'settings-panel--payment-overview': isPaymentOverviewPage,
              }"
            >
              <header class="settings-panel-header">
                <div class="panel-title">
                  <span class="panel-kicker">当前配置分组</span>
                  <h3>{{ activeGroup }}</h3>
                  <p>{{ activeGroupDescription }}</p>
                </div>
                <div class="panel-header-actions">
                  <span class="panel-count"
                    >{{ displayItems.length }} 项 · 已配置
                    {{ displayConfiguredCount }}</span
                  >
                  <a-button
                    v-if="canEdit && hasGroupChanges"
                    type="outline"
                    :loading="savingGroup"
                    @click="saveGroup"
                    ><icon-save />保存本组
                    <span class="action-count">{{
                      groupStats(activeGroupData).changed
                    }}</span></a-button
                  >
                </div>
              </header>

              <div v-if="!isPaymentOverviewPage" class="settings-toolbar">
                <a-input-search
                  v-model="settingSearch"
                  allow-clear
                  :placeholder="
                    activeGroup === '支付设置'
                      ? '搜索支付凭证、配置键或说明'
                      : activeGroup === '短信设置'
                      ? '搜索短信配置、模板或请求参数'
                      : '搜索配置名称、配置键或说明'
                  "
                  class="settings-search"
                />
                <a-checkbox v-model="onlyIncomplete">只看未完成</a-checkbox>
                <span class="settings-toolbar-hint"
                  >显示 {{ visibleItems.length }} /
                  {{ displayItems.length }} 项{{
                    activeGroup === '支付设置'
                      ? '（当前凭证分组）'
                      : activeGroup === '短信设置'
                      ? '（按服务商显示）'
                      : ''
                  }}</span
                >
              </div>

              <div
                v-if="activeGroup === '存储设置'"
                class="configuration-guide"
              >
                <span class="configuration-guide-icon">
                  <icon-cloud />
                </span>
                <div class="configuration-guide-copy">
                  <strong v-if="activeGroup === '存储设置'"
                    >对象存储使用 S3 兼容协议</strong
                  >
                  <p v-if="activeGroup === '存储设置'">
                    先选择默认磁盘为对象存储，再填写下方服务商、Endpoint、Bucket
                    和密钥；COS、OSS、MinIO 均可使用对应的 S3 兼容地址。
                  </p>
                </div>
                <div class="configuration-guide-actions">
                  <a-button
                    v-if="activeGroup === '存储设置'"
                    type="outline"
                    size="small"
                    :disabled="hasGroupChanges"
                    :loading="testingTarget === 'storage'"
                    @click="testStorage"
                    ><icon-cloud />测试当前存储</a-button
                  >
                </div>
              </div>

              <div
                v-if="activeGroup === '短信设置'"
                class="configuration-guide configuration-guide--sms"
              >
                <span class="configuration-guide-icon">
                  <icon-phone />
                </span>
                <div class="configuration-guide-copy">
                  <strong>短信验证码服务</strong>
                  <p>
                    在这里选择短信服务商并维护签名、模板和请求参数。敏感凭证会加密保存，验证配置只做连通性检查，不会默认发送真实短信。
                  </p>
                </div>
                <div class="configuration-guide-actions">
                  <a-button
                    type="outline"
                    size="small"
                    :disabled="hasGroupChanges"
                    :loading="testingTarget === 'sms'"
                    @click="testSms"
                  >
                    <icon-check-circle />验证短信配置
                  </a-button>
                </div>
              </div>

              <div
                v-if="integrationCheckVisible"
                class="integration-check-result"
                :class="`integration-check-result--${integrationCheck.status}`"
              >
                <span class="integration-result-icon">
                  <icon-check-circle
                    v-if="integrationCheck.status === 'success'"
                  />
                  <icon-exclamation-circle v-else />
                </span>
                <div class="integration-result-copy">
                  <strong>{{ integrationCheck.message }}</strong>
                  <p>{{ integrationCheckDetail }}</p>
                </div>
                <a-tag
                  v-if="integrationCheck.status === 'success'"
                  color="green"
                  size="small"
                  >已验证</a-tag
                >
              </div>

              <div v-if="activeGroup === '短信设置'" class="sms-console">
                <div class="sms-console-header">
                  <div>
                    <span class="panel-kicker">短信能力</span>
                    <h4>验证码发送渠道</h4>
                    <p>
                      先启用短信服务，再选择服务商。阿里云、腾讯云适合标准短信
                      API，自定义 HTTP 适合已有网关或内部短信服务。
                    </p>
                  </div>
                  <a-tag :color="smsReadiness.color">{{
                    smsReadiness.label
                  }}</a-tag>
                </div>
                <div class="sms-global-controls">
                  <div class="sms-global-control">
                    <div>
                      <strong>启用短信验证码</strong>
                      <small>关闭后手机号注册会提示改用邮箱注册</small>
                    </div>
                    <a-switch
                      v-model="drafts['sms.enabled']"
                      :disabled="
                        !canEdit || !settingByKey('sms.enabled')?.editable
                      "
                      checked-text="已启用"
                      unchecked-text="已停用"
                    />
                  </div>
                  <div class="sms-global-control sms-global-control--select">
                    <div>
                      <strong>短信服务商</strong>
                      <small>{{ smsProviderDescription }}</small>
                    </div>
                    <a-select
                      v-model="drafts['sms.provider']"
                      :disabled="
                        !canEdit || !settingByKey('sms.provider')?.editable
                      "
                      class="editor-control editor-control--compact"
                    >
                      <a-option
                        v-for="option in settingByKey('sms.provider')
                          ?.options || smsProviderOptions"
                        :key="option"
                        :value="option"
                        >{{ smsProviderLabel(option) }}</a-option
                      >
                    </a-select>
                  </div>
                </div>
                <div
                  class="sms-readiness"
                  :class="{ 'sms-readiness--ready': smsReadiness.ready }"
                >
                  <icon-check-circle v-if="smsReadiness.ready" />
                  <icon-exclamation-circle v-else />
                  <span>{{ smsReadiness.text }}</span>
                </div>
                <a-alert
                  v-if="smsProvider === 'custom_http'"
                  class="sms-custom-help"
                  type="info"
                  show-icon
                >
                  自定义 HTTP 请求支持
                  <code>${phone}</code>、<code>${code}</code>、
                  <code>${expires_in}</code
                  >、<code>${purpose}</code>变量；请求头、查询参数和请求体中的敏感值会在保存后隐藏。
                </a-alert>
                <div class="sms-provider-hints">
                  <article
                    v-for="option in smsProviderOptions"
                    :key="option"
                    class="sms-provider-hint"
                    :class="{ active: smsProvider === option }"
                  >
                    <span class="sms-provider-hint-icon"><icon-phone /></span>
                    <div>
                      <strong>{{ smsProviderLabel(option) }}</strong>
                      <small>{{ smsProviderDescriptions[option] }}</small>
                    </div>
                  </article>
                </div>
              </div>

              <div v-if="activeGroup === '支付设置'" class="payment-console">
                <div
                  v-if="isPaymentChannelPage && !isPaymentCommonPage"
                  class="payment-channel-breadcrumb"
                >
                  <span class="panel-kicker">支付渠道</span>
                  <strong>{{ paymentChannelPage?.name }}</strong>
                  <span>仅展示该渠道的产品授权和商户凭证</span>
                </div>
                <div class="payment-console-header">
                  <div>
                    <span class="panel-kicker">支付能力</span>
                    <h4>{{
                      isPaymentCommonPage ? '支付通用参数' : '支付产品授权矩阵'
                    }}</h4>
                    <p>{{
                      isPaymentCommonPage
                        ? '维护在线支付总开关、默认渠道、回调安全和支付完成跳转地址。'
                        : '先启用在线支付，再启用渠道，最后按实际开通的商户产品授权。每个产品独立控制，不会自动授予其他支付方式。'
                    }}</p>
                  </div>
                  <a-tag color="arcoblue">{{
                    isPaymentCommonPage ? '通用配置' : '按商户产品权限启用'
                  }}</a-tag>
                </div>
                <nav class="payment-subnav" aria-label="支付配置页面">
                  <button
                    type="button"
                    :class="{ active: isPaymentCommonPage }"
                    @click="navigatePaymentChannel('common')"
                  >
                    <icon-settings />通用设置
                  </button>
                  <button
                    type="button"
                    :class="{ active: paymentChannelPage?.code === 'alipay' }"
                    @click="navigatePaymentChannel('alipay')"
                  >
                    <icon-alipay-circle />支付宝配置
                  </button>
                  <button
                    type="button"
                    :class="{ active: paymentChannelPage?.code === 'wechat' }"
                    @click="navigatePaymentChannel('wechat')"
                  >
                    <icon-wechatpay />微信支付配置
                  </button>
                </nav>
                <div
                  v-if="!isPaymentChannelPage || isPaymentCommonPage"
                  class="payment-global-controls"
                >
                  <div class="payment-global-control">
                    <div
                      ><strong>在线支付总开关</strong
                      ><small>关闭后所有在线支付产品均不可下单</small></div
                    >
                    <a-switch
                      v-model="drafts['payment.enabled']"
                      :disabled="
                        !canEdit || !settingByKey('payment.enabled')?.editable
                      "
                      checked-text="已开启"
                      unchecked-text="已关闭"
                    />
                  </div>
                  <div
                    class="payment-global-control payment-global-control--select"
                  >
                    <div
                      ><strong>默认支付渠道</strong
                      ><small>未明确指定渠道的订单使用此配置</small></div
                    >
                    <a-select
                      v-model="drafts['payment.channel']"
                      :disabled="
                        !canEdit || !settingByKey('payment.channel')?.editable
                      "
                      class="editor-control editor-control--compact"
                    >
                      <a-option
                        v-for="option in settingByKey('payment.channel')
                          ?.options || []"
                        :key="option"
                        :value="option"
                        >{{ optionLabel(option) }}</a-option
                      >
                    </a-select>
                  </div>
                </div>
                <a-alert
                  v-if="
                    (!isPaymentChannelPage || isPaymentCommonPage) &&
                    !drafts['payment.enabled']
                  "
                  class="payment-disabled-alert"
                  type="warning"
                  show-icon
                  >在线支付总开关已关闭，所有渠道和产品暂不可下单。</a-alert
                >
                <div
                  v-if="!isPaymentCommonPage"
                  class="payment-status-legend"
                  aria-label="支付产品状态说明"
                >
                  <span class="payment-status-legend-title">状态说明</span>
                  <span
                    ><i class="status-dot status-dot--green"></i>可下单</span
                  >
                  <span
                    ><i class="status-dot status-dot--orange"></i>未授权 /
                    凭证待完善</span
                  >
                  <span
                    ><i class="status-dot status-dot--gray"></i>渠道未启用 /
                    暂未接入</span
                  >
                </div>
                <div v-if="!isPaymentCommonPage" class="payment-channel-grid">
                  <article
                    v-for="channel in displayedPaymentChannels"
                    :key="channel.code"
                    class="payment-channel-card"
                  >
                    <header class="payment-channel-card-header">
                      <div class="payment-channel-title">
                        <span
                          class="payment-channel-icon"
                          :class="`payment-channel-icon--${channel.code}`"
                        >
                          <icon-alipay-circle
                            v-if="channel.code === 'alipay'"
                          />
                          <icon-wechatpay v-else />
                        </span>
                        <div
                          ><strong>{{ channel.name }}</strong
                          ><small>{{ channel.description }}</small></div
                        >
                      </div>
                      <div class="payment-channel-header-state">
                        <a-tag
                          size="small"
                          :color="
                            paymentCredentialSummary(channel).ready
                              ? 'green'
                              : 'orange'
                          "
                          >{{
                            paymentCredentialSummary(channel).ready
                              ? '凭证完整'
                              : '凭证待完善'
                          }}</a-tag
                        >
                        <a-switch
                          v-model="drafts[channel.settingKey]"
                          :disabled="
                            !canEdit ||
                            !settingByKey(channel.settingKey)?.editable
                          "
                          checked-text="已启用"
                          unchecked-text="已停用"
                        />
                      </div>
                    </header>
                    <div
                      class="payment-channel-readiness"
                      :class="{
                        'payment-channel-readiness--ready':
                          paymentCredentialSummary(channel).ready,
                      }"
                    >
                      <icon-check-circle
                        v-if="paymentCredentialSummary(channel).ready"
                      />
                      <icon-exclamation-circle v-else />
                      <span>{{ paymentCredentialSummary(channel).text }}</span>
                    </div>
                    <div class="payment-product-list">
                      <div
                        v-for="product in channel.products"
                        :key="product.code"
                        class="payment-product-row"
                        :class="{
                          'payment-product-row--disabled': !product.implemented,
                        }"
                      >
                        <div class="payment-product-info">
                          <strong>{{ product.label }}</strong>
                          <small>{{ product.description }}</small>
                          <code>{{ product.code }}</code>
                        </div>
                        <div class="payment-product-requirements">
                          <span>所需凭证</span>
                          <small>{{
                            productCredentialLabels(product).join('、') ||
                            '无需额外凭证'
                          }}</small>
                        </div>
                        <div class="payment-product-state">
                          <a-tag
                            size="small"
                            :color="paymentProductState(channel, product).color"
                          >
                            {{ paymentProductState(channel, product).label }}
                          </a-tag>
                          <a-switch
                            v-if="product.implemented"
                            v-model="drafts[product.settingKey]"
                            size="small"
                            :disabled="
                              !canEdit ||
                              !settingByKey(product.settingKey)?.editable
                            "
                          />
                        </div>
                      </div>
                    </div>
                    <footer class="payment-channel-footer">
                      <span
                        >{{
                          channel.products.filter(
                            (product) => product.implemented
                          ).length
                        }}
                        个产品已接入 ·
                        {{
                          channel.products.filter(
                            (product) =>
                              paymentProductState(channel, product).color ===
                              'green'
                          ).length
                        }}
                        个可下单</span
                      >
                      <a-button
                        type="outline"
                        size="small"
                        :disabled="hasGroupChanges"
                        :loading="testingTarget === channel.code"
                        @click="testPayment(channel.code)"
                      >
                        <icon-check-circle />{{
                          channel.code === 'alipay'
                            ? '校验支付宝'
                            : '校验微信支付'
                        }}
                      </a-button>
                      <a-button
                        v-if="!isPaymentChannelPage"
                        type="text"
                        size="small"
                        @click="navigatePaymentChannel(channel.code)"
                      >
                        管理渠道 <icon-right />
                      </a-button>
                    </footer>
                  </article>
                </div>
                <div
                  v-if="!isPaymentOverviewPage"
                  class="payment-credential-heading"
                >
                  <div
                    ><span class="panel-kicker">商户凭证</span
                    ><h4>{{
                      isPaymentCommonPage
                        ? '通用支付配置'
                        : isPaymentChannelPage
                        ? `${paymentChannelPage?.name}凭证`
                        : '渠道参数与回调'
                    }}</h4
                    ><p>敏感密钥只显示配置状态，保存后不会回显原文。</p></div
                  >
                </div>
                <div
                  v-if="!isPaymentChannelPage && !isPaymentOverviewPage"
                  class="payment-credential-tabs"
                  role="tablist"
                  aria-label="支付凭证分组"
                >
                  <button
                    v-for="section in paymentCredentialSections"
                    :key="section.key"
                    type="button"
                    role="tab"
                    :aria-selected="paymentCredentialSection === section.key"
                    :class="{
                      active: paymentCredentialSection === section.key,
                    }"
                    @click="paymentCredentialSection = section.key"
                  >
                    <span>{{ section.label }}</span>
                    <small>{{ section.count }} 项</small>
                  </button>
                </div>
              </div>

              <div
                v-if="activeGroup !== '支付设置' && !isPaymentOverviewPage"
                class="settings-list-head"
                ><span>配置项说明</span><span>编辑值与状态</span></div
              >
              <div
                v-if="!isPaymentOverviewPage"
                class="setting-list"
                :class="{ 'setting-list--payment': activeGroup === '支付设置' }"
              >
                <template v-for="item in visibleItems" :key="item.key">
                  <div
                    v-if="sectionLabel(item)"
                    class="setting-section-heading"
                  >
                    <span class="section-heading-icon">
                      <icon-cloud v-if="item.key.startsWith('storage.s3_')" />
                      <icon-alipay-circle
                        v-else-if="item.key.startsWith('payment.alipay.')"
                      />
                      <icon-wechatpay
                        v-else-if="item.key.startsWith('payment.wechat.')"
                      />
                      <icon-phone v-else-if="item.key.startsWith('sms.')" />
                      <icon-settings v-else />
                    </span>
                    <div>
                      <strong>{{ sectionLabel(item) }}</strong>
                      <small>{{ sectionDescription(item) }}</small>
                    </div>
                  </div>
                  <article
                    class="setting-row"
                    :class="{
                      'is-changed': changed(item.key),
                      'is-disabled': !item.editable,
                    }"
                  >
                    <div class="setting-meta">
                      <div class="setting-title">
                        <strong>{{ item.label }}</strong>
                        <a-tag
                          size="small"
                          :color="
                            item.is_sensitive
                              ? 'orange'
                              : item.is_public
                              ? 'green'
                              : 'gray'
                          "
                          >{{
                            item.is_sensitive
                              ? '敏感'
                              : item.is_public
                              ? '公开'
                              : '内部'
                          }}</a-tag
                        >
                        <a-tag size="small" color="gray">{{
                          typeLabel(item.type)
                        }}</a-tag>
                        <a-tag v-if="!item.editable" size="small" color="gray"
                          >部署管理</a-tag
                        >
                      </div>
                      <code class="setting-key">{{ item.key }}</code>
                      <p>{{ item.description || '暂无说明' }}</p>
                    </div>
                    <div
                      class="setting-editor"
                      :class="{ 'setting-editor--wide': item.type === 'json' }"
                    >
                      <a-switch
                        v-if="item.type === 'bool'"
                        v-model="drafts[item.key]"
                        :disabled="!canEdit || !item.editable"
                        checked-text="启用"
                        unchecked-text="停用"
                      />
                      <a-select
                        v-else-if="item.type === 'enum'"
                        v-model="drafts[item.key]"
                        :disabled="!canEdit || !item.editable"
                        class="editor-control editor-control--compact"
                      >
                        <a-option
                          v-for="option in item.options"
                          :key="option"
                          :value="option"
                          >{{ optionLabel(option) }}</a-option
                        >
                      </a-select>
                      <a-input-number
                        v-else-if="
                          item.type === 'int' || item.type === 'decimal'
                        "
                        v-model="drafts[item.key]"
                        :precision="item.type === 'decimal' ? 6 : 0"
                        :min="item.type === 'decimal' ? 0 : 0"
                        :disabled="!canEdit || !item.editable"
                        class="editor-control editor-control--compact"
                      />
                      <a-textarea
                        v-else-if="
                          item.type === 'password' && isMultilineSecret(item)
                        "
                        v-model="drafts[item.key]"
                        :placeholder="placeholderFor(item)"
                        :disabled="!canEdit || !item.editable"
                        :auto-size="{ minRows: 3, maxRows: 8 }"
                        class="editor-control editor-control--secret"
                      />
                      <a-input-password
                        v-else-if="item.type === 'password'"
                        v-model="drafts[item.key]"
                        :placeholder="placeholderFor(item)"
                        :disabled="!canEdit || !item.editable"
                        class="editor-control"
                      />
                      <a-textarea
                        v-else-if="item.type === 'json'"
                        v-model="drafts[item.key]"
                        :disabled="!canEdit || !item.editable"
                        :placeholder="placeholderFor(item)"
                        :auto-size="{ minRows: 2, maxRows: 6 }"
                        class="editor-control editor-control--json"
                      />
                      <a-input
                        v-else
                        v-model="drafts[item.key]"
                        :disabled="!canEdit || !item.editable"
                        type="text"
                        :placeholder="placeholderFor(item)"
                        class="editor-control"
                      />
                      <div class="editor-status">
                        <span
                          v-if="changed(item.key)"
                          class="setting-state setting-state--dirty"
                          ><icon-edit />待保存</span
                        >
                        <span
                          v-else-if="item.is_sensitive && item.configured"
                          class="setting-state setting-state--safe"
                          ><icon-safe />已安全配置</span
                        >
                        <span
                          v-else-if="!item.editable"
                          class="setting-state setting-state--locked"
                          ><icon-lock />部署管理</span
                        >
                        <span v-else class="setting-state setting-state--saved"
                          ><icon-check-circle />已保存</span
                        >
                        <a-button
                          v-if="canEdit && item.editable && changed(item.key)"
                          type="primary"
                          size="small"
                          :loading="savingKey === item.key"
                          @click="saveItem(item)"
                          ><icon-check />保存</a-button
                        >
                      </div>
                    </div>
                  </article>
                </template>
              </div>
              <a-empty
                v-if="!visibleItems.length && !isPaymentOverviewPage"
                class="settings-filter-empty"
                description="没有匹配的配置项"
              />
            </section>
            <a-empty v-else description="暂无配置" />
          </a-spin>
        </main>
      </div>
    </template>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref, watch } from 'vue';
  import { useRoute, useRouter } from 'vue-router';
  import { Message } from '@arco-design/web-vue';
  import { request } from '../api/client';
  import type {
    SystemIntegrationCheckResult,
    SystemSetting,
    SystemSettingGroup,
  } from '../types';
  import { apiErrorMessage } from '../utils/admin-forms';
  import { useAuthStore } from '../store';

  const auth = useAuthStore();
  const route = useRoute();
  const router = useRouter();
  const groups = ref<SystemSettingGroup[]>([]);
  const activeGroup = ref('');
  const loading = ref(false);
  const loadError = ref('');
  const savingAll = ref(false);
  const savingGroup = ref(false);
  const savingKey = ref('');
  const settingSearch = ref('');
  const onlyIncomplete = ref(false);
  type IntegrationTarget = 'storage' | 'alipay' | 'wechat' | 'sms';
  const testingTarget = ref<IntegrationTarget | ''>('');
  type PaymentCredentialSection = 'common' | 'alipay' | 'wechat';
  const paymentCredentialSection = ref<PaymentCredentialSection>('common');
  const integrationCheck = reactive<{
    group: '存储设置' | '支付设置' | '短信设置' | '';
    status: 'idle' | 'success' | 'error';
    message: string;
    result: SystemIntegrationCheckResult | null;
  }>({ group: '', status: 'idle', message: '', result: null });
  type DraftValue = string | number | boolean;
  const drafts = reactive<Record<string, any>>({});
  const originals = reactive<Record<string, any>>({});
  const canEdit = computed(() =>
    Boolean(auth.user?.permissions.includes('system.settings'))
  );
  const activeItems = computed<SystemSetting[]>(
    () =>
      groups.value.find((group) => group.group === activeGroup.value)?.items ||
      []
  );
  const smsSetting = (key: string): SystemSetting | undefined =>
    groups.value
      .flatMap((group) => group.items)
      .find((item) => item.key === key);
  type PaymentChannelCode = 'alipay' | 'wechat';
  type PaymentProduct = {
    code: string;
    label: string;
    description: string;
    settingKey: string;
    implemented: boolean;
    credentialKeys: string[];
  };
  type PaymentChannel = {
    code: PaymentChannelCode;
    name: string;
    description: string;
    settingKey: string;
    products: PaymentProduct[];
  };
  const paymentChannels: PaymentChannel[] = [
    {
      code: 'alipay',
      name: '支付宝',
      description: '开放平台应用与当面付',
      settingKey: 'payment.alipay.enabled',
      products: [
        {
          code: 'alipay.native',
          label: 'Native 当面付',
          description: '电脑端扫码完成充值或套餐购买。',
          settingKey: 'payment.alipay.native.enabled',
          implemented: true,
          credentialKeys: [
            'payment.alipay.app_id',
            'payment.alipay.seller_id',
            'payment.alipay.private_key',
            'payment.alipay.public_key',
            'payment.alipay.gateway_url',
            'payment.alipay.notify_url',
          ],
        },
        {
          code: 'alipay.page',
          label: '支付宝电脑网站支付',
          description: '桌面端跳转支付宝收银台完成支付。',
          settingKey: 'payment.alipay.page.enabled',
          implemented: true,
          credentialKeys: [
            'payment.alipay.app_id',
            'payment.alipay.seller_id',
            'payment.alipay.private_key',
            'payment.alipay.public_key',
            'payment.alipay.gateway_url',
            'payment.alipay.notify_url',
            'payment.return_url',
          ],
        },
        {
          code: 'alipay.wap',
          label: '手机网站支付',
          description: '移动网页内跳转支付宝收银台。',
          settingKey: 'payment.alipay.wap.enabled',
          implemented: false,
          credentialKeys: [],
        },
      ],
    },
    {
      code: 'wechat',
      name: '微信支付',
      description: '商户平台与 API v3 证书',
      settingKey: 'payment.wechat.enabled',
      products: [
        {
          code: 'wechat.native',
          label: 'Native 扫码支付',
          description: '电脑端展示二维码，使用微信扫码完成支付。',
          settingKey: 'payment.wechat.native.enabled',
          implemented: true,
          credentialKeys: [
            'payment.wechat.app_id',
            'payment.wechat.merchant_id',
            'payment.wechat.serial_no',
            'payment.wechat.api_v3_key',
            'payment.wechat.private_key',
            'payment.wechat.platform_serial_no',
            'payment.wechat.platform_certificate',
            'payment.wechat.gateway_url',
            'payment.wechat.notify_url',
          ],
        },
        {
          code: 'wechat.h5',
          label: 'H5 支付',
          description: '手机浏览器内调起微信支付。',
          settingKey: 'payment.wechat.h5.enabled',
          implemented: false,
          credentialKeys: [],
        },
        {
          code: 'wechat.jsapi',
          label: 'JSAPI 支付',
          description: '微信内网页支付，需要公众号授权。',
          settingKey: 'payment.wechat.jsapi.enabled',
          implemented: false,
          credentialKeys: [],
        },
        {
          code: 'wechat.app',
          label: 'APP 支付',
          description: '移动应用内调起微信支付。',
          settingKey: 'payment.wechat.app.enabled',
          implemented: false,
          credentialKeys: [],
        },
      ],
    },
  ];

  const smsProviderOptions = ['aliyun_sms', 'tencent_sms', 'custom_http'];
  const smsProviderLabels: Record<string, string> = {
    aliyun_sms: '阿里云短信',
    tencent_sms: '腾讯云短信',
    custom_http: '自定义 HTTP',
  };
  const smsProviderDescriptions: Record<string, string> = {
    aliyun_sms: '使用阿里云短信服务发送注册验证码。',
    tencent_sms: '使用腾讯云短信服务发送注册验证码。',
    custom_http: '通过自定义 HTTP 网关发送短信，适合已有短信中台。',
  };
  const smsCommonKeys = new Set(['sms.endpoint', 'sms.region', 'sms.timeout']);
  const smsProviderKeys: Record<string, Set<string>> = {
    aliyun_sms: new Set([
      'sms.access_key',
      'sms.secret_key',
      'sms.sign_name',
      'sms.template_code',
      'sms.template_param',
      'sms.phone_param',
    ]),
    tencent_sms: new Set([
      'sms.access_key',
      'sms.secret_key',
      'sms.app_id',
      'sms.sign_name',
      'sms.template_code',
      'sms.template_param',
      'sms.phone_param',
    ]),
    custom_http: new Set([
      'sms.custom_method',
      'sms.custom_headers',
      'sms.custom_query',
      'sms.custom_body',
    ]),
  };
  const smsControlKeys = new Set(['sms.enabled', 'sms.provider']);
  const smsProvider = computed(() => {
    const value = String(drafts['sms.provider'] || 'aliyun_sms');
    return smsProviderOptions.includes(value) ? value : 'aliyun_sms';
  });
  const smsProviderLabel = (provider: string): string =>
    smsProviderLabels[provider] || provider;
  const smsProviderDescription = computed(
    () =>
      smsProviderDescriptions[smsProvider.value] ||
      '选择短信服务商后填写对应的接入参数。'
  );
  const smsSettingPresent = (key: string): boolean => {
    const item = smsSetting(key);
    if (!item) return false;
    if (item.is_sensitive) return item.configured || Boolean(drafts[key]);
    const value = drafts[key];
    return (
      item.configured ||
      (typeof value === 'string' ? value.trim() !== '' : Boolean(value))
    );
  };
  const smsProviderRequiredKeys = computed(() => {
    const provider = smsProvider.value;
    if (provider === 'custom_http') {
      return ['sms.endpoint', 'sms.custom_method'];
    }
    return [
      'sms.region',
      'sms.access_key',
      'sms.secret_key',
      ...(provider === 'tencent_sms' ? ['sms.app_id'] : []),
      'sms.sign_name',
      'sms.template_code',
    ];
  });
  const smsReadiness = computed(() => {
    if (!drafts['sms.enabled']) {
      return {
        ready: false,
        label: '服务已停用',
        color: 'gray' as const,
        text: '短信服务当前未启用，手机号注册不会发送验证码。',
      };
    }
    const missing = smsProviderRequiredKeys.value
      .filter((key) => !smsSettingPresent(key))
      .map((key) => smsSetting(key)?.label || key);
    if (missing.length) {
      return {
        ready: false,
        label: '配置待完善',
        color: 'orange' as const,
        text: `还需配置：${missing.join('、')}`,
      };
    }
    return {
      ready: true,
      label: '配置完整',
      color: 'green' as const,
      text: '短信服务参数已填写，可保存后进行连通性验证。',
    };
  });
  const paymentCredentialRequirements: Record<
    PaymentChannelCode,
    Array<{ key: string; label: string }>
  > = {
    alipay: [
      { key: 'payment.alipay.app_id', label: 'AppID' },
      { key: 'payment.alipay.seller_id', label: '商户 PID' },
      { key: 'payment.alipay.private_key', label: '应用私钥' },
      { key: 'payment.alipay.public_key', label: '支付宝公钥' },
      { key: 'payment.alipay.gateway_url', label: '网关地址' },
      { key: 'payment.alipay.notify_url', label: '异步通知地址' },
    ],
    wechat: [
      { key: 'payment.wechat.app_id', label: 'AppID' },
      { key: 'payment.wechat.merchant_id', label: '商户号' },
      { key: 'payment.wechat.serial_no', label: '证书序列号' },
      { key: 'payment.wechat.api_v3_key', label: 'API v3 密钥' },
      { key: 'payment.wechat.private_key', label: '商户私钥' },
      { key: 'payment.wechat.platform_serial_no', label: '平台证书序列号' },
      { key: 'payment.wechat.platform_certificate', label: '平台证书' },
      { key: 'payment.wechat.gateway_url', label: '网关地址' },
      { key: 'payment.wechat.notify_url', label: '支付通知地址' },
    ],
  };
  const paymentControlKeys = new Set([
    'payment.enabled',
    'payment.channel',
    'payment.alipay.enabled',
    'payment.wechat.enabled',
    ...paymentChannels.flatMap((channel) =>
      channel.products.map((product) => product.settingKey)
    ),
  ]);
  const settingByKey = (key: string): SystemSetting | undefined =>
    activeItems.value.find((item) => item.key === key) ||
    groups.value
      .flatMap((group) => group.items)
      .find((item) => item.key === key);
  const normalizeCredentialKey = (
    channel: PaymentChannel,
    key: string
  ): string => {
    if (key === 'return_url' && channel.code === 'alipay') {
      return 'payment.return_url';
    }
    if (key.startsWith('payment.')) return key;
    return `payment.${channel.code}.${key}`;
  };
  const paymentCredentialSummary = (
    channel: PaymentChannel,
    requiredKeys: string[] = paymentCredentialRequirements[channel.code].map(
      (item) => item.key
    )
  ) => {
    const labels = new Map(
      [
        ...paymentCredentialRequirements[channel.code],
        ...(channel.code === 'alipay'
          ? [{ key: 'payment.return_url', label: '同步跳转地址' }]
          : []),
      ].map((item) => [item.key, item.label])
    );
    const missing = requiredKeys
      .map((key) => normalizeCredentialKey(channel, key))
      .filter((key) => !settingByKey(key)?.configured)
      .map((key) => labels.get(key) || key);
    return {
      ready: missing.length === 0,
      text:
        missing.length === 0
          ? '商户凭证已完整配置，已授权产品可以下单。'
          : `还需配置：${missing.join('、')}`,
    };
  };
  const productCredentialLabels = (product: PaymentProduct): string[] => {
    const channel = product.code.startsWith('alipay') ? 'alipay' : 'wechat';
    const labels = new Map(
      [
        ...paymentCredentialRequirements[channel],
        ...(product.code === 'alipay.page'
          ? [{ key: 'payment.return_url', label: '同步跳转地址' }]
          : []),
      ].map((item) => [item.key, item.label])
    );
    return product.credentialKeys.map((key) => {
      const channelDefinition = paymentChannels.find(
        (item) => item.code === channel
      );
      const normalized = channelDefinition
        ? normalizeCredentialKey(channelDefinition, key)
        : key;
      return labels.get(normalized) || normalized;
    });
  };
  const paymentProductState = (
    channel: PaymentChannel,
    product: PaymentProduct
  ): { label: string; color: 'green' | 'orange' | 'gray' } => {
    if (!product.implemented) return { label: '暂未接入', color: 'gray' };
    if (!drafts['payment.enabled'])
      return { label: '在线支付已关闭', color: 'gray' };
    if (!drafts[channel.settingKey])
      return { label: '渠道未启用', color: 'gray' };
    if (!drafts[product.settingKey])
      return { label: '未授权', color: 'orange' };
    if (!paymentCredentialSummary(channel, product.credentialKeys).ready) {
      return { label: '凭证待完善', color: 'orange' };
    }
    return { label: '可下单', color: 'green' };
  };
  const settingGroupSlugs: Record<string, string> = {
    基础设置: 'basic',
    存储设置: 'storage',
    支付设置: 'payment',
    网关设置: 'gateway',
    推广设置: 'referral',
    邮件设置: 'mail',
    短信设置: 'sms',
  };
  const routeSettingsGroup = computed(() => {
    const section = String(route.params.section || '');
    if (route.params.channel) return '支付设置';
    const queryGroup = String(route.query.group || '');
    return (
      Object.entries(settingGroupSlugs).find(
        ([group, slug]) =>
          slug === section || slug === queryGroup || group === queryGroup
      )?.[0] || ''
    );
  });
  const paymentChannelPage = computed<PaymentChannel | null>(() => {
    const channel = String(route.params.channel || '');
    return paymentChannels.find((item) => item.code === channel) || null;
  });
  const isPaymentCommonPage = computed(() => route.params.channel === 'common');
  const isPaymentChannelPage = computed(
    () => Boolean(paymentChannelPage.value) || isPaymentCommonPage.value
  );
  const isPaymentOverviewPage = computed(
    () => activeGroup.value === '支付设置' && !isPaymentChannelPage.value
  );
  const isSettingsIndex = computed(() => !routeSettingsGroup.value);
  const displayedPaymentChannels = computed(() =>
    !isPaymentCommonPage.value &&
    isPaymentChannelPage.value &&
    paymentChannelPage.value
      ? [paymentChannelPage.value]
      : paymentChannels
  );
  const settingsPageTitle = computed(() => {
    if (isSettingsIndex.value) return '系统配置中心';
    if (isPaymentCommonPage.value) return '支付通用设置';
    if (isPaymentChannelPage.value)
      return `${paymentChannelPage.value?.name}配置`;
    return activeGroup.value;
  });
  const navigatePaymentChannel = (
    channel: PaymentChannelCode | 'common'
  ): void => {
    router.push(`/admin/settings/payment/${channel}`);
  };
  const paymentCredentialItems = computed<SystemSetting[]>(() =>
    activeItems.value.filter((item) => {
      if (paymentControlKeys.has(item.key)) return false;
      if (isPaymentCommonPage.value) {
        return (
          item.key.startsWith('payment.') &&
          !item.key.startsWith('payment.alipay.') &&
          !item.key.startsWith('payment.wechat.')
        );
      }
      if (isPaymentChannelPage.value && paymentChannelPage.value) {
        return (
          item.key.startsWith(`payment.${paymentChannelPage.value.code}.`) ||
          (paymentChannelPage.value.code === 'alipay' &&
            item.key === 'payment.return_url')
        );
      }
      if (paymentCredentialSection.value === 'common') {
        return (
          item.key.startsWith('payment.') &&
          !item.key.startsWith('payment.alipay.') &&
          !item.key.startsWith('payment.wechat.')
        );
      }
      return item.key.startsWith(`payment.${paymentCredentialSection.value}.`);
    })
  );
  const paymentCredentialSections = computed(() => [
    {
      key: 'common' as PaymentCredentialSection,
      label: '通用设置',
      count: paymentCredentialItems.value.length,
    },
    {
      key: 'alipay' as PaymentCredentialSection,
      label: '支付宝凭证',
      count: activeItems.value.filter(
        (item) =>
          item.key.startsWith('payment.alipay.') &&
          !paymentControlKeys.has(item.key)
      ).length,
    },
    {
      key: 'wechat' as PaymentCredentialSection,
      label: '微信支付凭证',
      count: activeItems.value.filter(
        (item) =>
          item.key.startsWith('payment.wechat.') &&
          !paymentControlKeys.has(item.key)
      ).length,
    },
  ]);
  const changed = (key: string): boolean =>
    JSON.stringify(drafts[key]) !== JSON.stringify(originals[key]);
  const displayItems = computed<SystemSetting[]>(() => {
    if (activeGroup.value === '支付设置') return paymentCredentialItems.value;
    if (activeGroup.value !== '短信设置') return activeItems.value;

    const providerKeys =
      smsProviderKeys[smsProvider.value] || new Set<string>();
    const knownSmsKeys = new Set<string>([
      ...smsCommonKeys,
      ...smsControlKeys,
      ...Object.values(smsProviderKeys).flatMap((keys) => [...keys]),
    ]);

    return activeItems.value.filter((item) => {
      if (!item.key.startsWith('sms.')) return true;
      if (smsControlKeys.has(item.key)) return false;
      if (item.key === 'sms.region') return smsProvider.value !== 'custom_http';
      if (smsCommonKeys.has(item.key)) return true;
      if (providerKeys.has(item.key)) return true;
      // Keep newly added SMS options visible until the UI learns their
      // provider-specific grouping.
      return !knownSmsKeys.has(item.key);
    });
  });
  const displayConfiguredCount = computed(
    () => displayItems.value.filter((item) => item.configured).length
  );
  const visibleItems = computed<SystemSetting[]>(() => {
    const keyword = settingSearch.value.trim().toLowerCase();
    return displayItems.value.filter((item) => {
      const matchesKeyword =
        !keyword ||
        [item.label, item.key, item.description]
          .filter(Boolean)
          .some((value) => String(value).toLowerCase().includes(keyword));
      return (
        matchesKeyword &&
        (!onlyIncomplete.value || !item.configured || changed(item.key))
      );
    });
  });
  const activeGroupData = computed<SystemSettingGroup>(
    () =>
      groups.value.find((group) => group.group === activeGroup.value) || {
        group: activeGroup.value,
        items: [],
      }
  );
  const totalItems = computed(() =>
    groups.value.reduce((total, group) => total + group.items.length, 0)
  );
  const configuredCount = computed(() =>
    groups.value.reduce(
      (total, group) =>
        total + group.items.filter((item) => item.configured).length,
      0
    )
  );
  const sensitiveCount = computed(() =>
    groups.value.reduce(
      (total, group) =>
        total + group.items.filter((item) => item.is_sensitive).length,
      0
    )
  );
  const changedCount = computed(() =>
    groups.value.reduce(
      (total, group) =>
        total + group.items.filter((item) => changed(item.key)).length,
      0
    )
  );
  const groupDescriptions: Record<string, string> = {
    基础设置: '站点身份、品牌信息和运行时区域设置。',
    存储设置: '文件存储驱动与公共资源访问配置。',
    推广设置: '分销关系、佣金结算和推广规则。',
    支付设置: '支付渠道、回调地址与交易行为。',
    网关设置: '接口网关限流、超时和安全策略。',
    邮件设置: '邮件服务商、发件人和通知模板配置。',
    短信设置: '短信验证码服务商、模板和请求参数配置。',
  };
  const activeGroupDescription = computed(
    () => groupDescriptions[activeGroup.value] || '维护该分组下的系统运行参数。'
  );
  const groupIcon = (group: string): string =>
    ({
      基础设置: 'icon-settings',
      存储设置: 'icon-storage',
      推广设置: 'icon-share-alt',
      支付设置: 'icon-alipay-circle',
      网关设置: 'icon-cloud',
      邮件设置: 'icon-email',
      短信设置: 'icon-phone',
    }[group] || 'icon-settings');
  const typeLabel = (type: string): string =>
    ({
      string: '文本',
      url: '链接',
      int: '整数',
      decimal: '小数',
      bool: '开关',
      enum: '选项',
      json: 'JSON',
      password: '密钥',
    }[type] || type.toUpperCase());
  const placeholderFor = (item: SystemSetting): string => {
    if (item.type === 'password') {
      return item.configured
        ? '已配置，留空表示不修改'
        : '请输入密钥或证书内容';
    }
    const placeholders: Record<string, string> = {
      'storage.s3_endpoint': '例如 https://cos.ap-guangzhou.myqcloud.com',
      'storage.s3_region': '例如 ap-guangzhou 或 oss-cn-hangzhou',
      'storage.s3_bucket': '例如 example-1250000000',
      'storage.s3_url': '例如 https://cdn.example.com',
      'storage.s3_prefix': '例如 api-archive/',
      'payment.alipay.app_id': '例如 2021000000000000',
      'payment.wechat.app_id': '微信公众平台 AppID',
      'payment.wechat.merchant_id': '例如 1600000000',
      'payment.wechat.serial_no': '微信支付证书序列号',
      'sms.endpoint':
        '原生服务商可留空使用官方网关；自定义 HTTP 必填 HTTPS 地址',
      'sms.region': '例如 cn-hangzhou 或 ap-guangzhou',
      'sms.sign_name': '短信签名，例如 Apizes',
      'sms.template_code': '短信模板编码，例如 SMS_123456789',
      'sms.template_param': '验证码变量名，例如 code',
      'sms.phone_param': '手机号参数名，例如 phone',
      'sms.app_id': '腾讯云短信应用 SDKAppID，例如 1400000000',
      'sms.custom_headers': String.raw`{"Authorization":"Bearer \${token}"}`,
      'sms.custom_query': '{"sign":"..."}',
      'sms.custom_body': String.raw`{"phone":"\${phone}","code":"\${code}"}`,
    };
    return placeholders[item.key] || '';
  };
  const isMultilineSecret = (item: SystemSetting): boolean =>
    item.type === 'password' &&
    [
      'private_key',
      'public_key',
      'api_v3_key',
      'custom_headers',
      'custom_query',
      'custom_body',
    ].some((suffix) => item.key.endsWith(suffix));
  const sectionLabel = (item: SystemSetting): string | null => {
    if (item.key === 'storage.default_disk') return '存储驱动';
    if (item.key === 'storage.object_provider') return '对象存储参数';
    if (item.key === 'payment.alipay.enabled') return '支付宝支付参数';
    if (item.key === 'payment.wechat.enabled') return '微信支付参数';
    if (item.key === 'payment.alipay.app_id') return '支付宝商户凭证与回调';
    if (item.key === 'payment.alipay.gateway_url')
      return '支付宝商户凭证与回调';
    if (item.key === 'payment.wechat.app_id') return '微信商户凭证与回调';
    if (item.key === 'payment.wechat.gateway_url') return '微信商户凭证与回调';
    if (item.key === 'payment.return_url') return '电脑网站支付跳转';
    if (
      item.key === 'sms.endpoint' ||
      item.key === 'sms.region' ||
      item.key === 'sms.timeout'
    ) {
      return '短信网关与连接';
    }
    if (item.key === 'sms.access_key' || item.key === 'sms.secret_key') {
      return '服务商访问凭证';
    }
    if (item.key === 'sms.app_id') return '服务商应用标识';
    if (
      item.key === 'sms.sign_name' ||
      item.key === 'sms.template_code' ||
      item.key === 'sms.template_param' ||
      item.key === 'sms.phone_param'
    ) {
      return '短信签名与模板';
    }
    if (item.key.startsWith('sms.custom_')) return '自定义 HTTP 请求';
    return null;
  };
  const sectionDescription = (item: SystemSetting): string => {
    if (item.key === 'storage.default_disk') {
      return '选择本地磁盘或 S3 兼容对象存储作为归档目标。';
    }
    if (item.key === 'storage.object_provider') {
      return '腾讯云 COS、阿里云 OSS、AWS S3、MinIO 和自定义 S3 均支持。';
    }
    if (item.key === 'payment.alipay.enabled') {
      return '配置开放平台应用信息、密钥和异步通知。';
    }
    if (
      item.key === 'payment.alipay.app_id' ||
      item.key === 'payment.alipay.gateway_url'
    ) {
      return '支付宝 Native 与电脑网站支付共用商户凭证；敏感字段仅显示配置状态。';
    }
    if (item.key === 'payment.wechat.app_id') {
      return 'Native 扫码支付使用以下商户凭证；敏感字段仅显示配置状态。';
    }
    if (item.key === 'payment.return_url')
      return '电脑网站支付完成后，支付宝将浏览器跳转到此地址。';
    if (item.key.startsWith('sms.custom_')) {
      return (
        '自定义 HTTP 模式下，将 $' +
        '{phone} 和 $' +
        '{code} 替换为本次注册请求的手机号和验证码。'
      );
    }
    if (
      item.key === 'sms.endpoint' ||
      item.key === 'sms.region' ||
      item.key === 'sms.timeout'
    ) {
      return '控制短信接口的访问地址、地域和请求超时；超时范围为 1–30 秒。';
    }
    if (item.key === 'sms.access_key' || item.key === 'sms.secret_key') {
      return '阿里云使用 AccessKey，腾讯云使用 SecretId/SecretKey；保存后只显示配置状态。';
    }
    if (item.key === 'sms.app_id') {
      return '腾讯云短信必填的 SDKAppID，在腾讯云短信应用详情页获取。';
    }
    if (item.key.startsWith('sms.')) {
      return '短信服务商签名、模板和参数名称，需与服务商控制台保持一致。';
    }
    return '配置微信支付商户信息、API v3 密钥和证书私钥。';
  };
  const navigateSettingGroup = (group: string): void => {
    const slug = settingGroupSlugs[group];
    if (!slug) return;
    // The SMS group is also available on installations whose router has not
    // yet added the optional /sms child route. Keeping it as a query on the
    // existing settings page makes the configuration reachable during rolling
    // deployments and remains deep-linkable after a refresh.
    if (slug === 'sms') {
      router.push({ path: '/admin/settings', query: { group: slug } });
      return;
    }
    router.push(`/admin/settings/${slug}`);
  };
  const groupStats = (group: SystemSettingGroup) => {
    const total = group.items.length;
    const configured = group.items.filter((item) => item.configured).length;
    const changedItems = group.items.filter((item) => changed(item.key)).length;
    return {
      total,
      configured,
      changed: changedItems,
      completion: total ? Math.round((configured / total) * 100) : 0,
    };
  };
  const hasChanges = computed(() =>
    groups.value.some((group) => group.items.some((item) => changed(item.key)))
  );
  const hasGroupChanges = computed(() =>
    activeItems.value.some((item) => changed(item.key))
  );
  const integrationCheckVisible = computed(
    () =>
      integrationCheck.status !== 'idle' &&
      integrationCheck.group === activeGroup.value
  );
  const providerLabels: Record<string, string> = {
    aws_s3: 'AWS S3',
    tencent_cos: '腾讯云 COS',
    aliyun_oss: '阿里云 OSS',
    minio: 'MinIO',
    custom_s3: '自定义 S3',
    local: '本地磁盘',
    public: '公开磁盘',
  };
  const integrationCheckDetail = computed(() => {
    const { result } = integrationCheck;
    if (!result) return '请根据提示检查并保存配置后重新验证。';
    if (integrationCheck.group === '短信设置') {
      const provider = smsProviderLabel(result.provider || smsProvider.value);
      const endpoint = result.endpoint_host
        ? `网关：${result.endpoint_host}`
        : '短信网关已校验';
      const latency =
        typeof result.latency_ms === 'number'
          ? ` · 耗时：${result.latency_ms} ms`
          : '';
      const mode =
        result.test_mode === 'send'
          ? '本次已发送测试短信'
          : '本次为干运行检查，未发送真实短信';
      const requestId = result.provider_request_id
        ? ` · 供应商请求 ID：${result.provider_request_id}`
        : '';
      return `${provider} · ${endpoint}${latency} · ${mode}${requestId}`;
    }
    if (result.disk) {
      const provider =
        providerLabels[result.provider || result.disk] || result.disk;
      const bucket = result.bucket ? ` · Bucket：${result.bucket}` : '';
      const latency =
        typeof result.latency_ms === 'number'
          ? ` · 耗时：${result.latency_ms} ms`
          : '';
      return `${provider}${bucket}${latency} · 测试文件已清理`;
    }
    const gateway = result.gateway_host
      ? `网关：${result.gateway_host}`
      : '网关地址已校验';
    return `${gateway} · 测试不会创建真实支付订单`;
  });

  const draftValue = (item: SystemSetting): DraftValue => {
    if (item.type === 'json') {
      // Sensitive JSON values are intentionally omitted by the API. Keep the
      // editor blank so operators do not mistake an empty object for the
      // existing secret configuration; saving an untouched field is never
      // included in the batch because its draft remains equal to original.
      if (item.is_sensitive && item.value === null && item.configured)
        return '';
      return JSON.stringify(item.value ?? {}, null, 2);
    }
    if (item.type === 'bool') return Boolean(item.value);
    if (
      typeof item.value === 'number' ||
      typeof item.value === 'boolean' ||
      typeof item.value === 'string'
    )
      return item.value;
    return '';
  };

  const load = async (): Promise<void> => {
    loading.value = true;
    loadError.value = '';
    try {
      groups.value = await request<SystemSettingGroup[]>({
        url: '/admin/v1/settings',
      });
      if (
        routeSettingsGroup.value &&
        groups.value.some((group) => group.group === routeSettingsGroup.value)
      ) {
        activeGroup.value = routeSettingsGroup.value;
      } else if (
        !activeGroup.value ||
        !groups.value.some((group) => group.group === activeGroup.value)
      ) {
        activeGroup.value = groups.value[0]?.group || '';
      }
      groups.value.forEach((group) =>
        group.items.forEach((item) => {
          const value = draftValue(item);
          drafts[item.key] = value;
          originals[item.key] = value;
        })
      );
    } catch (error) {
      loadError.value = apiErrorMessage(error, '系统配置加载失败');
      Message.error(loadError.value);
    } finally {
      loading.value = false;
    }
  };

  const normalizeValue = (
    item: SystemSetting
  ): DraftValue | Record<string, unknown> => {
    const value = drafts[item.key];
    if (item.type === 'json' && typeof value === 'string') {
      try {
        return JSON.parse(value);
      } catch {
        throw new Error('JSON 配置格式无效');
      }
    }
    return value;
  };

  const saveItem = async (item: SystemSetting): Promise<void> => {
    savingKey.value = item.key;
    try {
      const saved = await request<SystemSetting>({
        url: `/admin/v1/settings/${encodeURIComponent(item.key)}`,
        method: 'put',
        data: { value: normalizeValue(item) },
      });
      const value = draftValue(saved);
      drafts[item.key] = value;
      originals[item.key] = value;
      Object.assign(item, saved);
      Message.success(`${item.label}已保存`);
    } catch (error) {
      Message.error(
        error instanceof Error
          ? error.message
          : apiErrorMessage(error, '配置保存失败')
      );
    } finally {
      savingKey.value = '';
    }
  };

  const saveItems = async (items: SystemSetting[]): Promise<number> => {
    const changedItems = items.filter((item) => changed(item.key));
    if (!changedItems.length) return 0;
    const settings = Object.fromEntries(
      changedItems.map((item) => [item.key, normalizeValue(item)])
    );
    const savedItems = await request<SystemSetting[]>({
      url: '/admin/v1/settings',
      method: 'put',
      data: { settings },
    });
    const savedByKey = new Map(savedItems.map((item) => [item.key, item]));
    changedItems.forEach((item) => {
      const saved = savedByKey.get(item.key);
      if (!saved) return;
      const value = draftValue(saved);
      drafts[item.key] = value;
      originals[item.key] = value;
      Object.assign(item, saved);
    });
    return savedItems.length;
  };

  const saveGroup = async (): Promise<void> => {
    savingGroup.value = true;
    try {
      const count = await saveItems(activeItems.value);
      if (count) Message.success(`本组 ${count} 项配置已全部保存`);
    } catch (error) {
      Message.error(apiErrorMessage(error, '本组配置保存失败，未写入任何修改'));
    } finally {
      savingGroup.value = false;
    }
  };
  const saveAll = async (): Promise<void> => {
    savingAll.value = true;
    try {
      const count = await saveItems(
        groups.value.flatMap((group) => group.items)
      );
      if (count) Message.success(`${count} 项系统配置已全部保存`);
    } catch (error) {
      Message.error(apiErrorMessage(error, '系统配置保存失败，未写入任何修改'));
    } finally {
      savingAll.value = false;
    }
  };

  const guardIntegrationCheck = (): boolean => {
    if (!hasGroupChanges.value) return true;
    Message.warning('请先保存本组修改，再使用已保存配置进行验证');
    return false;
  };

  const setIntegrationError = (
    group: '存储设置' | '支付设置' | '短信设置',
    error: unknown,
    fallback: string
  ): void => {
    const message = apiErrorMessage(error, fallback);
    integrationCheck.group = group;
    integrationCheck.status = 'error';
    integrationCheck.message = message;
    integrationCheck.result = null;
    Message.error(message);
  };

  const testStorage = async (): Promise<void> => {
    if (!guardIntegrationCheck()) return;
    testingTarget.value = 'storage';
    try {
      const result = await request<SystemIntegrationCheckResult>({
        url: '/admin/v1/settings/tests/storage',
        method: 'post',
      });
      integrationCheck.group = '存储设置';
      integrationCheck.status = 'success';
      integrationCheck.message = result.status_text;
      integrationCheck.result = result;
      Message.success(result.status_text);
    } catch (error) {
      setIntegrationError('存储设置', error, '存储连接测试失败');
    } finally {
      testingTarget.value = '';
    }
  };

  const testPayment = async (channel: PaymentChannelCode): Promise<void> => {
    if (!guardIntegrationCheck()) return;
    testingTarget.value = channel;
    try {
      const result = await request<SystemIntegrationCheckResult>({
        url: `/admin/v1/settings/tests/payment/${channel}`,
        method: 'post',
      });
      integrationCheck.group = '支付设置';
      integrationCheck.status = 'success';
      integrationCheck.message = result.status_text;
      integrationCheck.result = result;
      Message.success(result.status_text);
    } catch (error) {
      setIntegrationError(
        '支付设置',
        error,
        `${channel === 'alipay' ? '支付宝' : '微信支付'}配置校验失败`
      );
    } finally {
      testingTarget.value = '';
    }
  };
  const testSms = async (): Promise<void> => {
    if (!guardIntegrationCheck()) return;
    testingTarget.value = 'sms';
    try {
      const result = await request<SystemIntegrationCheckResult>({
        url: '/admin/v1/settings/tests/sms',
        method: 'post',
        data: { dry_run: true },
      });
      integrationCheck.group = '短信设置';
      // The SMS probe uses HTTP 200 for a dry-run response even when the
      // saved configuration is incomplete. Reflect the provider status in the
      // UI instead of presenting an invalid configuration as a success.
      const configured =
        result.configured !== false && result.status !== 'incomplete';
      integrationCheck.status = configured ? 'success' : 'error';
      integrationCheck.message = result.status_text;
      integrationCheck.result = result;
      if (configured) Message.success(result.status_text);
      else Message.error(result.status_text || '短信配置不完整');
    } catch (error) {
      setIntegrationError('短信设置', error, '短信配置校验失败');
    } finally {
      testingTarget.value = '';
    }
  };
  const optionLabel = (option: string): string =>
    ({
      alipay: '支付宝',
      wechat: '微信支付',
      manual: '人工处理',
      log: '日志',
      smtp: 'SMTP',
      array: '数组测试',
      sendmail: 'Sendmail',
      local: '本地磁盘',
      public: '公开磁盘',
      s3: '对象存储',
      aws_s3: 'AWS S3',
      tencent_cos: '腾讯云 COS',
      aliyun_oss: '阿里云 OSS',
      minio: 'MinIO',
      custom_s3: '自定义 S3',
      aliyun_sms: '阿里云短信',
      tencent_sms: '腾讯云短信',
      custom_http: '自定义 HTTP',
      POST: 'POST',
      GET: 'GET',
      RSA2: 'RSA2（推荐）',
    }[option] || option);

  onMounted(load);
  watch(routeSettingsGroup, (group) => {
    if (group && groups.value.some((item) => item.group === group)) {
      activeGroup.value = group;
      paymentCredentialSection.value = 'common';
      settingSearch.value = '';
      onlyIncomplete.value = false;
    }
  });
</script>

<style scoped lang="less">
  .settings-page {
    color: var(--ink);
  }

  .settings-hero {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 28px;
    min-height: 158px;
    margin-bottom: 16px;
    padding: 28px 32px;
    color: var(--ink);
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 8px;
    box-shadow: var(--shadow-sm);
  }

  .settings-hero-copy {
    min-width: 0;
  }

  .hero-eyebrow {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--accent);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.08em;
  }

  .hero-eyebrow span {
    width: 7px;
    height: 7px;
    background: var(--accent);
    border-radius: 50%;
    box-shadow: 0 0 0 4px var(--color-primary-light-2);
  }

  .settings-hero h2 {
    margin: 10px 0 6px;
    color: var(--ink);
    font-size: 28px;
    line-height: 1.15;
    letter-spacing: 0;
  }

  .settings-hero p {
    margin: 0;
    color: var(--muted);
    font-size: 13px;
  }

  .settings-hero-actions {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: flex-end;
    gap: 9px;
    flex-wrap: wrap;
  }

  .settings-hero-actions :deep(.arco-btn:not(.arco-btn-primary)) {
    color: var(--ink);
    background: var(--surface);
    border-color: var(--line);
  }

  .settings-hero-actions :deep(.arco-btn:not(.arco-btn-primary):hover) {
    color: var(--accent-hover);
    background: var(--color-primary-light-1);
    border-color: var(--accent-bright);
  }

  .priority-tag {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    color: var(--accent-hover) !important;
    background: var(--color-primary-light-1) !important;
    border-color: var(--color-primary-light-3) !important;
  }

  .readonly-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 9px;
    color: rgb(var(--warning-7));
    background: var(--color-warning-light-1);
    border: 1px solid var(--color-warning-light-3);
    border-radius: 4px;
    font-size: 12px;
  }

  .action-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 18px;
    margin-left: 3px;
    padding: 0 5px;
    color: currentColor;
    background: var(--color-primary-light-2);
    border-radius: 9px;
    font-size: 11px;
    line-height: 18px;
  }

  .settings-overview {
    display: grid;
    grid-template-columns: 190px minmax(0, 1fr);
    min-height: 98px;
    margin-bottom: 14px;
  }

  .overview-heading {
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 6px;
    padding: 18px 24px;
    border-right: 1px solid var(--line);
  }

  .overview-heading span {
    font-size: 14px;
    font-weight: 700;
  }

  .overview-heading small {
    color: var(--muted);
    font-size: 11px;
    white-space: nowrap;
  }

  .overview-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }

  .overview-stat {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
    padding: 17px 20px;
    border-right: 1px solid var(--line);
  }

  .overview-stat:last-child {
    border-right: 0;
  }

  .overview-stat--alert {
    background: var(--color-warning-light-1);
  }

  .stat-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 34px;
    width: 34px;
    height: 34px;
    border-radius: 7px;
    font-size: 17px;
  }

  .stat-icon--brand {
    color: var(--accent);
    background: var(--color-primary-light-1);
  }

  .stat-icon--green {
    color: rgb(var(--success-7));
    background: var(--color-success-light-1);
  }

  .stat-icon--orange {
    color: rgb(var(--warning-7));
    background: var(--color-warning-light-1);
  }

  .stat-icon--slate {
    color: var(--muted);
    background: var(--canvas);
  }

  .overview-stat strong {
    display: block;
    font-size: 21px;
    line-height: 1.1;
  }

  .overview-stat small {
    display: block;
    margin-top: 5px;
    color: var(--muted);
    font-size: 11px;
  }

  .settings-notice {
    display: flex;
    align-items: center;
    min-height: 52px;
    margin-bottom: 16px;
    color: var(--ink);
    background: var(--color-primary-light-1);
    border: 1px solid var(--color-primary-light-3);
    border-radius: 6px;
  }

  .settings-notice :deep(.arco-alert-content) {
    width: 100%;
  }

  .notice-copy {
    display: flex;
    align-items: baseline;
    gap: 9px;
    min-width: 0;
    font-size: 12px;
    line-height: 1.6;
  }

  .notice-copy strong {
    flex: 0 0 auto;
    color: var(--accent-hover);
    font-size: 12px;
  }

  .settings-layout {
    display: block;
  }

  .settings-topnav {
    display: flex;
    align-items: stretch;
    gap: 22px;
    min-height: 86px;
    margin-bottom: 14px;
    padding: 0 18px;
    overflow-x: auto;
    scrollbar-width: thin;
    scrollbar-color: var(--accent-bright) transparent;
  }

  .settings-topnav::-webkit-scrollbar {
    height: 5px;
  }

  .settings-topnav::-webkit-scrollbar-track {
    background: transparent;
  }

  .settings-topnav::-webkit-scrollbar-thumb {
    background: var(--accent-bright);
    border-radius: 999px;
  }

  .settings-topnav-heading {
    display: flex;
    flex: 0 0 150px;
    flex-direction: column;
    justify-content: center;
    gap: 4px;
    border-right: 1px solid var(--line);
  }

  .settings-topnav-heading strong {
    color: var(--ink);
    font-size: 13px;
  }

  .settings-topnav-heading small {
    color: var(--muted);
    font-size: 10px;
  }

  .settings-topnav-tabs {
    display: flex;
    flex: 1 1 auto;
    align-items: stretch;
    gap: 4px;
    min-width: max-content;
  }

  .settings-topnav-tab {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 9px;
    min-width: 126px;
    padding: 12px 15px 11px;
    color: var(--muted);
    text-align: left;
    background: transparent;
    border: 0;
    border-bottom: 3px solid transparent;
    cursor: pointer;
    transition: color 160ms ease, background 160ms ease, border-color 160ms ease;
  }

  .settings-topnav-tab:hover {
    color: var(--accent);
    background: var(--canvas);
  }

  .settings-topnav-tab.active {
    color: var(--accent);
    background: var(--color-primary-light-1);
    border-bottom-color: var(--accent);
  }

  .settings-topnav-tab-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 30px;
    width: 30px;
    height: 30px;
    color: var(--muted);
    background: var(--canvas);
    border-radius: 6px;
    font-size: 15px;
  }

  .settings-topnav-tab.active .settings-topnav-tab-icon {
    color: var(--accent);
    background: var(--color-primary-light-2);
  }

  .settings-topnav-tab-copy {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 4px;
  }

  .settings-topnav-tab-copy strong {
    color: inherit;
    font-size: 12px;
    white-space: nowrap;
  }

  .settings-topnav-tab-copy small {
    color: var(--muted);
    font-size: 10px;
    white-space: nowrap;
  }

  .settings-topnav-dirty {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 17px;
    height: 17px;
    padding: 0 4px;
    color: rgb(var(--warning-7));
    background: var(--color-warning-light-1);
    border-radius: 9px;
    font-size: 10px;
    font-weight: 700;
  }

  .settings-index {
    padding: 0;
    overflow: hidden;
  }

  .settings-empty-state {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 260px;
    padding: 48px 24px;
    background: var(--surface);
  }

  .settings-index-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    padding: 24px 28px 20px;
    border-bottom: 1px solid var(--line);
  }

  .settings-index-header h3 {
    margin: 7px 0 5px;
    font-size: 20px;
  }

  .settings-index-header p {
    margin: 0;
    color: var(--muted);
    font-size: 12px;
  }

  .settings-index-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1px;
    background: var(--line);
  }

  .settings-index-card {
    display: grid;
    grid-template-columns: 42px minmax(0, 1fr) 18px;
    align-items: start;
    gap: 14px;
    min-height: 156px;
    padding: 24px 26px;
    color: var(--ink);
    text-align: left;
    background: var(--surface);
    border: 0;
    cursor: pointer;
    transition: background 160ms ease, box-shadow 160ms ease;
  }

  .settings-index-card:hover {
    background: var(--canvas);
    box-shadow: inset 0 0 0 1px var(--accent-bright);
  }

  .settings-index-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    grid-column: 1;
    grid-row: 1 / 3;
    width: 42px;
    height: 42px;
    color: var(--accent);
    background: var(--color-primary-light-1);
    border-radius: 8px;
    font-size: 19px;
  }

  .settings-index-copy {
    display: flex;
    min-width: 0;
    flex-direction: column;
    grid-column: 2;
    grid-row: 1 / 3;
    gap: 7px;
  }

  .settings-index-copy strong {
    overflow: hidden;
    font-size: 15px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .settings-index-copy small {
    min-height: 32px;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.5;
  }

  .settings-index-meta {
    display: flex;
    justify-content: space-between;
    color: var(--muted);
    font-size: 10px;
  }

  .settings-index-copy :deep(.arco-progress-line-bar) {
    background: var(--accent-bright);
  }

  .settings-index-arrow {
    grid-column: 3;
    grid-row: 1 / 3;
    align-self: center;
    justify-self: end;
    color: var(--color-text-4);
    transition: transform 160ms ease, color 160ms ease;
  }

  .settings-index-card:hover .settings-index-arrow {
    color: var(--accent);
    transform: translateX(3px);
  }

  .settings-nav {
    position: sticky;
    top: 88px;
    padding: 0;
    overflow: hidden;
  }

  .settings-nav-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 18px 18px 15px;
    border-bottom: 1px solid var(--line);
  }

  .settings-nav-header div {
    display: flex;
    flex-direction: column;
    gap: 4px;
  }

  .settings-nav-header strong {
    font-size: 14px;
  }

  .settings-nav-header span {
    color: var(--muted);
    font-size: 11px;
  }

  .settings-nav-header > svg {
    color: var(--color-text-4);
    font-size: 16px;
  }

  .settings-nav-item {
    position: relative;
    display: grid;
    grid-template-columns: 34px minmax(0, 1fr) 16px;
    align-items: center;
    width: 100%;
    min-height: 76px;
    gap: 10px;
    padding: 12px 15px 12px 18px;
    color: var(--ink);
    text-align: left;
    background: transparent;
    border: 0;
    border-bottom: 1px solid var(--color-primary-light-1);
    cursor: pointer;
    transition: background 160ms ease, color 160ms ease;
  }

  .settings-nav-item::before {
    position: absolute;
    top: 0;
    bottom: 0;
    left: 0;
    width: 3px;
    background: transparent;
    content: '';
  }

  .settings-nav-item:hover {
    background: var(--canvas);
  }

  .settings-nav-item.active {
    color: var(--accent);
    background: var(--color-primary-light-1);
  }

  .settings-nav-item.active::before {
    background: var(--accent);
  }

  .nav-item-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    color: var(--muted);
    background: var(--color-primary-light-1);
    border-radius: 7px;
    font-size: 16px;
  }

  .settings-nav-item.active .nav-item-icon {
    color: var(--accent);
    background: var(--color-primary-light-2);
  }

  .nav-item-main {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 5px;
  }

  .nav-item-main strong {
    font-size: 13px;
    line-height: 1.2;
  }

  .nav-item-main small {
    overflow: hidden;
    color: var(--muted);
    font-size: 10px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .nav-item-main :deep(.arco-progress) {
    width: 100%;
    max-width: 150px;
  }

  .nav-item-main :deep(.arco-progress-line-bar) {
    background: var(--accent-bright);
  }

  .nav-item-dirty {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 18px;
    padding: 0 4px;
    color: rgb(var(--warning-7));
    background: var(--color-warning-light-1);
    border-radius: 9px;
    font-size: 10px;
    font-weight: 700;
  }

  .nav-item-arrow {
    color: var(--color-text-4);
    font-size: 13px;
    transition: transform 160ms ease, color 160ms ease;
  }

  .settings-nav-item.active .nav-item-arrow {
    color: var(--accent);
    transform: translateX(2px);
  }

  .nav-footer {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 14px 18px 16px;
    color: var(--color-text-3);
    font-size: 11px;
  }

  .settings-panel {
    min-height: 0;
  }

  .settings-panel--payment-overview {
    min-height: 0;
  }

  .settings-panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    min-height: 110px;
    padding: 22px 26px;
    border-bottom: 1px solid var(--line);
  }

  .panel-title {
    min-width: 0;
  }

  .panel-kicker {
    color: var(--accent);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.08em;
  }

  .panel-title h3 {
    margin: 6px 0 5px;
    font-size: 20px;
    line-height: 1.2;
  }

  .panel-title p {
    margin: 0;
    color: var(--muted);
    font-size: 12px;
  }

  .panel-header-actions {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 14px;
  }

  .panel-count {
    color: var(--muted);
    font-size: 11px;
    white-space: nowrap;
  }

  .configuration-guide {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin: 16px 26px 0;
    padding: 13px 15px;
    color: var(--accent-hover);
    background: var(--color-primary-light-1);
    border: 1px solid var(--color-primary-light-3);
    border-radius: 5px;
  }

  .configuration-guide-copy {
    min-width: 0;
    flex: 1 1 auto;
  }

  .configuration-guide-actions {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    align-self: center;
    gap: 8px;
    flex-wrap: wrap;
    justify-content: flex-end;
  }

  .configuration-guide-actions :deep(.arco-btn) {
    min-width: 124px;
    background: var(--surface);
  }

  .configuration-guide--payment {
    color: rgb(var(--warning-7));
    background: var(--color-warning-light-1);
    border-color: var(--color-warning-light-3);
  }

  .configuration-guide-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 30px;
    width: 30px;
    height: 30px;
    color: var(--accent);
    background: var(--color-primary-light-2);
    border-radius: 6px;
    font-size: 16px;
  }

  .configuration-guide--payment .configuration-guide-icon {
    color: rgb(var(--warning-7));
    background: var(--color-warning-light-2);
  }

  .configuration-guide strong {
    display: block;
    font-size: 12px;
  }

  .configuration-guide p {
    margin: 4px 0 0;
    color: inherit;
    font-size: 11px;
    line-height: 1.65;
  }

  .integration-check-result {
    display: grid;
    grid-template-columns: 28px minmax(0, 1fr) auto;
    align-items: center;
    gap: 11px;
    margin: 10px 26px 0;
    padding: 11px 14px;
    color: rgb(var(--success-7));
    background: var(--color-success-light-1);
    border: 1px solid var(--color-success-light-3);
    border-radius: 5px;
  }

  .integration-check-result--error {
    color: rgb(var(--danger-7));
    background: var(--color-danger-light-1);
    border-color: var(--color-danger-light-3);
  }

  .integration-result-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    background: var(--color-success-light-2);
    border-radius: 5px;
    font-size: 15px;
  }

  .integration-check-result--error .integration-result-icon {
    background: var(--color-danger-light-2);
  }

  .integration-result-copy {
    min-width: 0;
  }

  .integration-result-copy strong {
    display: block;
    font-size: 12px;
  }

  .integration-result-copy p {
    margin: 3px 0 0;
    color: inherit;
    font-size: 11px;
    line-height: 1.5;
  }

  .configuration-guide--sms {
    color: var(--accent-hover);
    background: var(--color-primary-light-1);
    border-color: var(--color-primary-light-3);
  }

  .sms-console {
    padding: 22px 26px 0;
    background: var(--canvas);
    border-bottom: 1px solid var(--line);
  }

  .sms-console-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
  }

  .sms-console-header h4 {
    margin: 5px 0 4px;
    color: var(--ink);
    font-size: 16px;
  }

  .sms-console-header p {
    max-width: 760px;
    margin: 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.65;
  }

  .sms-global-controls {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-top: 18px;
  }

  .sms-global-control {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    min-height: 62px;
    padding: 12px 15px;
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 6px;
  }

  .sms-global-control > div {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 4px;
  }

  .sms-global-control strong {
    color: var(--ink);
    font-size: 12px;
  }

  .sms-global-control small {
    color: var(--muted);
    font-size: 10px;
    line-height: 1.45;
  }

  .sms-global-control--select .editor-control {
    width: 168px;
  }

  .sms-readiness {
    display: flex;
    align-items: flex-start;
    gap: 7px;
    min-height: 34px;
    margin-top: 12px;
    padding: 9px 12px;
    color: rgb(var(--warning-7));
    background: var(--color-warning-light-1);
    border: 1px solid var(--color-warning-light-3);
    border-radius: 5px;
    font-size: 11px;
    line-height: 1.45;
  }

  .sms-readiness--ready {
    color: rgb(var(--success-7));
    background: var(--color-success-light-1);
    border-color: var(--color-success-light-3);
  }

  .sms-custom-help {
    margin-top: 12px;
  }

  .sms-custom-help code {
    padding: 1px 4px;
    color: var(--accent-hover);
    background: var(--color-primary-light-2);
    border-radius: 3px;
    font-family: 'SFMono-Regular', Consolas, monospace;
    font-size: 10px;
  }

  .sms-provider-hints {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
    margin-top: 14px;
    padding-bottom: 22px;
  }

  .sms-provider-hint {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    min-width: 0;
    padding: 11px 12px;
    color: var(--muted);
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 6px;
    transition: border-color 160ms ease, background 160ms ease;
  }

  .sms-provider-hint.active {
    color: var(--accent-hover);
    background: var(--color-primary-light-1);
    border-color: var(--accent-bright);
  }

  .sms-provider-hint-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 26px;
    width: 26px;
    height: 26px;
    color: var(--accent);
    background: var(--color-primary-light-2);
    border-radius: 6px;
  }

  .sms-provider-hint > div {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 3px;
  }

  .sms-provider-hint strong {
    color: var(--ink);
    font-size: 11px;
  }

  .sms-provider-hint small {
    color: inherit;
    font-size: 10px;
    line-height: 1.45;
  }

  .settings-list-head {
    display: grid;
    grid-template-columns: minmax(280px, 0.95fr) minmax(440px, 1.05fr);
    gap: 28px;
    padding: 10px 26px;
    color: var(--color-text-3);
    background: var(--canvas);
    border-bottom: 1px solid var(--line);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
  }

  .payment-console {
    padding: 22px 26px 0;
    background: var(--canvas);
    border-bottom: 1px solid var(--line);
  }

  .payment-channel-breadcrumb {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 34px;
    margin: -6px 0 16px;
    padding: 8px 12px;
    color: var(--muted);
    background: var(--color-primary-light-1);
    border: 1px solid var(--color-primary-light-3);
    border-radius: 5px;
    font-size: 11px;
  }

  .payment-channel-breadcrumb strong {
    color: var(--ink);
    font-size: 13px;
  }

  .payment-subnav {
    display: flex;
    gap: 8px;
    margin: 18px 0 2px;
    padding-bottom: 2px;
    border-bottom: 1px solid var(--line);
  }

  .payment-subnav button {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    min-height: 34px;
    padding: 0 12px;
    color: var(--muted);
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 4px;
    cursor: pointer;
    font-size: 12px;
  }

  .payment-subnav button:hover {
    color: var(--accent);
    border-color: var(--accent-bright);
  }

  .payment-channel-breadcrumb .panel-kicker {
    font-size: 10px;
  }

  .payment-console-header,
  .payment-credential-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
  }

  .payment-console-header h4,
  .payment-credential-heading h4 {
    margin: 5px 0 4px;
    color: var(--ink);
    font-size: 16px;
  }

  .payment-console-header p,
  .payment-credential-heading p {
    max-width: 760px;
    margin: 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.65;
  }

  .payment-channel-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
    margin-top: 18px;
  }

  .payment-global-controls {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-top: 18px;
  }

  .payment-disabled-alert {
    margin-top: 14px;
  }

  .payment-credential-tabs {
    display: flex;
    gap: 8px;
    margin-top: 16px;
    padding-bottom: 1px;
    border-bottom: 1px solid var(--line);
  }

  .payment-credential-tabs button {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 13px;
    color: var(--muted);
    background: transparent;
    border: 0;
    border-bottom: 2px solid transparent;
    cursor: pointer;
    font-size: 12px;
  }

  .payment-credential-tabs button:hover {
    color: var(--accent);
  }

  .payment-credential-tabs button.active {
    color: var(--accent);
    border-bottom-color: var(--accent);
    font-weight: 700;
  }

  .payment-credential-tabs small {
    color: var(--color-text-3);
    font-size: 10px;
    font-weight: 400;
  }

  .payment-global-control {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    min-height: 58px;
    padding: 12px 15px;
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 6px;
  }

  .payment-global-control > div {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 4px;
  }

  .payment-global-control strong {
    color: var(--ink);
    font-size: 12px;
  }

  .payment-global-control small {
    color: var(--muted);
    font-size: 10px;
  }

  .payment-global-control--select .editor-control {
    width: 150px;
  }

  .payment-channel-card {
    overflow: hidden;
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 6px;
    box-shadow: var(--shadow-sm);
  }

  .payment-channel-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 16px 17px;
    background: var(--surface);
    border-bottom: 1px solid var(--line);
  }

  .payment-channel-header-state {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    flex: 0 0 auto;
  }

  .payment-channel-readiness {
    display: flex;
    align-items: flex-start;
    gap: 7px;
    min-height: 34px;
    padding: 9px 17px;
    color: rgb(var(--warning-7));
    background: var(--color-warning-light-1);
    border-bottom: 1px solid var(--color-warning-light-3);
    font-size: 11px;
    line-height: 1.45;
  }

  .payment-channel-readiness--ready {
    color: rgb(var(--success-7));
    background: var(--color-success-light-1);
    border-bottom-color: var(--color-success-light-3);
  }

  .payment-channel-title {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
  }

  .payment-channel-title > div {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 4px;
  }

  .payment-channel-title strong {
    color: var(--ink);
    font-size: 14px;
  }

  .payment-channel-title small {
    color: var(--muted);
    font-size: 11px;
  }

  .payment-channel-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 8px;
    font-size: 19px;
  }

  .payment-channel-icon--alipay {
    color: var(--accent);
    background: var(--color-primary-light-1);
  }

  .payment-channel-icon--wechat {
    color: rgb(var(--success-7));
    background: var(--color-success-light-1);
  }

  .payment-product-list {
    padding: 4px 17px;
  }

  .payment-product-row {
    display: grid;
    grid-template-columns: minmax(190px, 1fr) minmax(190px, 1.05fr) auto;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    min-height: 70px;
    padding: 9px 0;
    border-bottom: 1px solid var(--color-primary-light-1);
  }

  .payment-product-row:last-child {
    border-bottom: 0;
  }

  .payment-product-row--disabled {
    opacity: 0.62;
  }

  .payment-product-info {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 4px;
  }

  .payment-product-info strong {
    color: var(--ink);
    font-size: 12px;
  }

  .payment-product-info code {
    color: var(--color-text-3);
    font-family: 'SFMono-Regular', Consolas, monospace;
    font-size: 10px;
  }

  .payment-product-state {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 9px;
    flex: 0 0 auto;
    min-width: 108px;
  }

  .payment-channel-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 11px 17px;
    color: var(--muted);
    background: var(--surface);
    border-top: 1px solid var(--line);
    font-size: 10px;
  }

  .payment-credential-heading {
    margin-top: 24px;
    padding: 0 0 13px;
  }

  .setting-list--payment {
    border-top: 1px solid var(--line);
  }

  .setting-section-heading {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 15px 26px 11px;
    color: var(--ink);
    background: var(--surface);
    border-bottom: 1px solid var(--line);
  }

  .section-heading-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 25px;
    width: 25px;
    height: 25px;
    color: var(--accent);
    background: var(--color-primary-light-1);
    border-radius: 5px;
    font-size: 13px;
  }

  .setting-section-heading > div {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 3px;
  }

  .setting-section-heading strong {
    font-size: 12px;
  }

  .setting-section-heading small {
    color: var(--muted);
    font-size: 10px;
  }

  .setting-row {
    position: relative;
    display: grid;
    grid-template-columns: minmax(280px, 0.95fr) minmax(440px, 1.05fr);
    gap: 28px;
    min-height: 104px;
    padding: 21px 26px;
    background: var(--surface);
    border-bottom: 1px solid var(--line);
    transition: background 160ms ease;
  }

  .setting-row:last-child {
    border-bottom: 0;
  }

  .setting-row:hover {
    background: var(--color-primary-light-1);
  }

  .setting-row.is-changed {
    background: var(--color-warning-light-1);
  }

  .setting-row.is-changed::before {
    position: absolute;
    top: 0;
    bottom: 0;
    left: 0;
    width: 3px;
    background: rgb(var(--warning-6));
    content: '';
  }

  .setting-row.is-disabled {
    background: var(--canvas);
  }

  .setting-meta {
    min-width: 0;
  }

  .setting-title {
    display: flex;
    align-items: center;
    gap: 7px;
    flex-wrap: wrap;
  }

  .setting-title strong {
    margin-right: 2px;
    font-size: 13px;
  }

  .setting-title :deep(.arco-tag) {
    margin: 0;
    border-radius: 3px;
    font-size: 10px;
    line-height: 18px;
  }

  .setting-key {
    display: block;
    margin-top: 9px;
    overflow: hidden;
    color: var(--muted);
    font-family: 'SFMono-Regular', Consolas, monospace;
    font-size: 11px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .setting-meta p {
    max-width: 520px;
    margin: 8px 0 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.65;
  }

  .setting-editor {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 13px;
    min-width: 0;
  }

  .setting-editor--wide {
    align-items: start;
  }

  .editor-control {
    width: 100%;
    max-width: 520px;
  }

  .editor-control--compact {
    max-width: 320px;
  }

  .editor-control--json {
    max-width: none;
  }

  .editor-control--secret {
    max-width: 520px;
    color: var(--color-text-2);
    font-family: 'SFMono-Regular', Consolas, monospace;
    font-size: 11px;
    line-height: 1.55;
  }

  .setting-editor :deep(.arco-input-wrapper),
  .setting-editor :deep(.arco-select-view),
  .setting-editor :deep(.arco-input-number) {
    min-height: 38px;
    border-color: var(--line);
    border-radius: 5px;
    background: var(--surface);
  }

  .setting-editor :deep(.arco-input-wrapper:hover),
  .setting-editor :deep(.arco-select-view:hover),
  .setting-editor :deep(.arco-input-number:hover) {
    border-color: var(--accent-bright);
    background: var(--surface);
  }

  .setting-editor :deep(.arco-input-wrapper:focus-within),
  .setting-editor :deep(.arco-select-view.arco-select-view-focus),
  .setting-editor :deep(.arco-input-number-focused) {
    border-color: var(--accent);
    box-shadow: 0 0 0 2px var(--color-primary-light-2);
  }

  .setting-editor :deep(.arco-textarea-wrapper) {
    min-height: 80px;
    border-color: var(--line);
    border-radius: 5px;
    background: var(--surface);
  }

  .editor-status {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 9px;
    min-width: 126px;
  }

  .setting-state {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 11px;
    white-space: nowrap;
  }

  .setting-state--dirty {
    color: rgb(var(--warning-7));
  }

  .setting-state--safe,
  .setting-state--saved {
    color: rgb(var(--success-7));
  }

  .setting-state--locked {
    color: var(--color-text-3);
  }

  @media (max-width: 1180px) {
    .settings-hero {
      align-items: flex-start;
      flex-direction: column;
    }

    .settings-hero-actions {
      justify-content: flex-start;
    }

    .settings-layout {
      display: block;
      grid-template-columns: none;
    }

    .setting-row,
    .settings-list-head {
      grid-template-columns: minmax(240px, 0.9fr) minmax(360px, 1.1fr);
      gap: 18px;
      padding-right: 20px;
      padding-left: 20px;
    }

    .setting-section-heading {
      padding-right: 20px;
      padding-left: 20px;
    }

    .configuration-guide {
      align-items: stretch;
      flex-wrap: wrap;
      margin-right: 20px;
      margin-left: 20px;
    }

    .configuration-guide-actions {
      width: 100%;
      justify-content: flex-start;
      padding-left: 42px;
    }

    .integration-check-result {
      margin-right: 20px;
      margin-left: 20px;
    }

    .payment-console {
      padding-right: 20px;
      padding-left: 20px;
    }

    .sms-console {
      padding-right: 20px;
      padding-left: 20px;
    }
  }

  @media (max-width: 820px) {
    .settings-hero {
      padding: 23px 20px;
    }

    .settings-hero h2 {
      font-size: 24px;
    }

    .settings-overview {
      grid-template-columns: 1fr;
    }

    .overview-heading {
      padding: 15px 18px;
      border-right: 0;
      border-bottom: 1px solid var(--line);
    }

    .overview-stats {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .overview-stat:nth-child(2) {
      border-right: 0;
    }

    .overview-stat:nth-child(-n + 2) {
      border-bottom: 1px solid var(--line);
    }

    .notice-copy {
      align-items: flex-start;
      flex-direction: column;
      gap: 2px;
    }

    .settings-layout {
      grid-template-columns: 1fr;
    }

    .settings-index-grid {
      grid-template-columns: 1fr;
    }

    .settings-nav {
      position: static;
    }

    .settings-nav-item {
      display: inline-grid;
      width: 50%;
      vertical-align: top;
    }

    .settings-nav-header,
    .nav-footer {
      display: none;
    }

    .settings-panel-header {
      align-items: flex-start;
      flex-direction: column;
      padding: 20px;
    }

    .panel-header-actions {
      width: 100%;
      justify-content: space-between;
    }

    .setting-row,
    .settings-list-head {
      grid-template-columns: 1fr;
      gap: 13px;
      padding: 18px 20px;
    }

    .setting-section-heading {
      padding: 14px 20px 10px;
    }

    .settings-list-head {
      display: none;
    }

    .setting-editor {
      grid-template-columns: minmax(0, 1fr) auto;
    }

    .payment-channel-grid {
      grid-template-columns: 1fr;
    }

    .payment-global-controls {
      grid-template-columns: 1fr;
    }

    .payment-console-header,
    .payment-credential-heading {
      flex-direction: column;
    }

    .sms-console-header {
      flex-direction: column;
    }

    .sms-global-controls,
    .sms-provider-hints {
      grid-template-columns: 1fr;
    }

    .sms-global-control--select .editor-control {
      width: 160px;
    }
  }

  @media (max-width: 520px) {
    .settings-hero-actions,
    .settings-hero-actions > * {
      width: 100%;
    }

    .settings-hero-actions :deep(.arco-btn),
    .priority-tag,
    .readonly-pill {
      justify-content: center;
    }

    .settings-nav-item {
      width: 100%;
    }

    .panel-header-actions {
      align-items: flex-start;
      flex-direction: column;
      gap: 10px;
    }

    .setting-editor {
      grid-template-columns: 1fr;
      align-items: stretch;
    }

    .editor-control,
    .editor-control--compact {
      max-width: none;
    }

    .editor-status {
      justify-content: space-between;
    }
  }

  .settings-toolbar {
    display: flex;
    align-items: center;
    gap: 14px;
    min-height: 58px;
    margin: 0 26px;
    border-bottom: 1px solid var(--line);
  }

  .settings-search {
    width: min(410px, 46%);
  }

  .settings-toolbar-hint {
    margin-left: auto;
    color: var(--muted);
    font-size: 11px;
  }

  .settings-filter-empty {
    margin: 34px 26px;
  }

  .payment-status-legend {
    display: flex;
    align-items: center;
    gap: 18px;
    margin-top: 14px;
    color: var(--muted);
    font-size: 10px;
  }

  .payment-status-legend > span:not(.payment-status-legend-title) {
    display: inline-flex;
    align-items: center;
    gap: 5px;
  }

  .payment-status-legend-title {
    color: var(--color-text-2);
    font-weight: 700;
  }

  .status-dot {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 50%;
  }

  .status-dot--green {
    background: rgb(var(--success-6));
  }

  .status-dot--orange {
    background: rgb(var(--warning-6));
  }

  .status-dot--gray {
    background: var(--color-text-4);
  }

  .payment-product-info small {
    color: var(--muted);
    font-size: 10px;
    line-height: 1.45;
  }

  .payment-product-requirements {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 3px;
  }

  .payment-product-requirements span {
    color: var(--color-text-3);
    font-size: 10px;
  }

  .payment-product-requirements small {
    overflow: hidden;
    color: var(--muted);
    font-size: 10px;
    line-height: 1.45;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .setting-list {
    background: var(--surface);
  }

  @media (max-width: 820px) {
    .settings-toolbar {
      align-items: stretch;
      flex-wrap: wrap;
      padding: 12px 0;
    }

    .settings-search {
      width: 100%;
    }

    .settings-toolbar-hint {
      margin-left: 0;
    }

    .payment-product-row {
      grid-template-columns: minmax(0, 1fr) auto;
    }

    .payment-product-requirements {
      display: none;
    }

    .payment-status-legend {
      align-items: flex-start;
      flex-direction: column;
      gap: 7px;
    }
  }
</style>
