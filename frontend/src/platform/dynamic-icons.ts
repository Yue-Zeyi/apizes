import type { Component } from 'vue';
import IconAlipayCircle from '@arco-design/web-vue/es/icon/icon-alipay-circle';
import IconApps from '@arco-design/web-vue/es/icon/icon-apps';
import IconArrowLeft from '@arco-design/web-vue/es/icon/icon-arrow-left';
import IconArrowRight from '@arco-design/web-vue/es/icon/icon-arrow-right';
import IconBarChart from '@arco-design/web-vue/es/icon/icon-bar-chart';
import IconBook from '@arco-design/web-vue/es/icon/icon-book';
import IconCheck from '@arco-design/web-vue/es/icon/icon-check';
import IconCheckCircle from '@arco-design/web-vue/es/icon/icon-check-circle';
import IconClockCircle from '@arco-design/web-vue/es/icon/icon-clock-circle';
import IconCode from '@arco-design/web-vue/es/icon/icon-code';
import IconCodeBlock from '@arco-design/web-vue/es/icon/icon-code-block';
import IconCloud from '@arco-design/web-vue/es/icon/icon-cloud';
import IconCopy from '@arco-design/web-vue/es/icon/icon-copy';
import IconDashboard from '@arco-design/web-vue/es/icon/icon-dashboard';
import IconDelete from '@arco-design/web-vue/es/icon/icon-delete';
import IconDown from '@arco-design/web-vue/es/icon/icon-down';
import IconEdit from '@arco-design/web-vue/es/icon/icon-edit';
import IconEmail from '@arco-design/web-vue/es/icon/icon-email';
import IconExclamation from '@arco-design/web-vue/es/icon/icon-exclamation';
import IconExclamationCircle from '@arco-design/web-vue/es/icon/icon-exclamation-circle';
import IconExport from '@arco-design/web-vue/es/icon/icon-export';
import IconEye from '@arco-design/web-vue/es/icon/icon-eye';
import IconFile from '@arco-design/web-vue/es/icon/icon-file';
import IconFire from '@arco-design/web-vue/es/icon/icon-fire';
import IconGift from '@arco-design/web-vue/es/icon/icon-gift';
import IconHistory from '@arco-design/web-vue/es/icon/icon-history';
import IconHome from '@arco-design/web-vue/es/icon/icon-home';
import IconInfoCircle from '@arco-design/web-vue/es/icon/icon-info-circle';
import IconLink from '@arco-design/web-vue/es/icon/icon-link';
import IconList from '@arco-design/web-vue/es/icon/icon-list';
import IconLock from '@arco-design/web-vue/es/icon/icon-lock';
import IconLocation from '@arco-design/web-vue/es/icon/icon-location';
import IconLeft from '@arco-design/web-vue/es/icon/icon-left';
import IconMenu from '@arco-design/web-vue/es/icon/icon-menu';
import IconMinus from '@arco-design/web-vue/es/icon/icon-minus';
import IconPhone from '@arco-design/web-vue/es/icon/icon-phone';
import IconPlayArrow from '@arco-design/web-vue/es/icon/icon-play-arrow';
import IconPlus from '@arco-design/web-vue/es/icon/icon-plus';
import IconPublic from '@arco-design/web-vue/es/icon/icon-public';
import IconQuestionCircle from '@arco-design/web-vue/es/icon/icon-question-circle';
import IconRefresh from '@arco-design/web-vue/es/icon/icon-refresh';
import IconRight from '@arco-design/web-vue/es/icon/icon-right';
import IconRobot from '@arco-design/web-vue/es/icon/icon-robot';
import IconSafe from '@arco-design/web-vue/es/icon/icon-safe';
import IconSave from '@arco-design/web-vue/es/icon/icon-save';
import IconSearch from '@arco-design/web-vue/es/icon/icon-search';
import IconSettings from '@arco-design/web-vue/es/icon/icon-settings';
import IconShareAlt from '@arco-design/web-vue/es/icon/icon-share-alt';
import IconStorage from '@arco-design/web-vue/es/icon/icon-storage';
import IconTool from '@arco-design/web-vue/es/icon/icon-tool';
import IconTrophy from '@arco-design/web-vue/es/icon/icon-trophy';
import IconUndo from '@arco-design/web-vue/es/icon/icon-undo';
import IconUser from '@arco-design/web-vue/es/icon/icon-user';
import IconUserGroup from '@arco-design/web-vue/es/icon/icon-user-group';
import IconWechatpay from '@arco-design/web-vue/es/icon/icon-wechatpay';

const dynamicIcons: Record<string, Component> = {
  'icon-alipay-circle': IconAlipayCircle,
  'icon-apps': IconApps,
  'icon-arrow-left': IconArrowLeft,
  'icon-arrow-right': IconArrowRight,
  'icon-bar-chart': IconBarChart,
  'icon-book': IconBook,
  // Legacy aliases retained for categories created before the icon picker was fixed.
  'icon-brackets': IconCodeBlock,
  'icon-check': IconCheck,
  'icon-check-circle': IconCheckCircle,
  'icon-clock-circle': IconClockCircle,
  'icon-code': IconCode,
  'icon-cloud': IconCloud,
  'icon-copy': IconCopy,
  'icon-dashboard': IconDashboard,
  'icon-building': IconHome,
  'icon-delete': IconDelete,
  'icon-down': IconDown,
  'icon-edit': IconEdit,
  'icon-email': IconEmail,
  'icon-exclamation': IconExclamation,
  'icon-exclamation-circle': IconExclamationCircle,
  'icon-export': IconExport,
  'icon-eye': IconEye,
  'icon-file': IconFile,
  'icon-fire': IconFire,
  'icon-gift': IconGift,
  'icon-history': IconHistory,
  'icon-info-circle': IconInfoCircle,
  'icon-link': IconLink,
  'icon-list': IconList,
  'icon-lock': IconLock,
  'icon-location': IconLocation,
  'icon-left': IconLeft,
  'icon-menu': IconMenu,
  'icon-minus': IconMinus,
  'icon-phone': IconPhone,
  'icon-play-arrow': IconPlayArrow,
  'icon-plus': IconPlus,
  'icon-public': IconPublic,
  'icon-question-circle': IconQuestionCircle,
  'icon-refresh': IconRefresh,
  'icon-right': IconRight,
  'icon-robot': IconRobot,
  'icon-safe': IconSafe,
  'icon-save': IconSave,
  'icon-search': IconSearch,
  'icon-settings': IconSettings,
  'icon-share-alt': IconShareAlt,
  'icon-storage': IconStorage,
  'icon-tool': IconTool,
  'icon-trophy': IconTrophy,
  'icon-undo': IconUndo,
  'icon-user': IconUser,
  'icon-user-group': IconUserGroup,
  'icon-wechatpay': IconWechatpay,
};

export default dynamicIcons;
