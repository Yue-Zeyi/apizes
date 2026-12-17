<template>
  <section class="schema-editor">
    <header>
      <div>
        <strong>{{ title }}</strong>
        <span>{{ description }}</span>
      </div>
      <div class="schema-actions">
        <span>高级 JSON</span>
        <a-switch v-model="advancedMode" />
        <a-button v-if="!advancedMode" size="small" @click="addRow">
          <icon-plus /> 添加字段
        </a-button>
      </div>
    </header>

    <JsonCodeEditor
      v-if="advancedMode"
      :model-value="modelValue"
      :label="title"
      @update:model-value="emit('update:modelValue', $event)"
    />

    <div v-else class="schema-table">
      <div class="schema-head">
        <span>字段名</span>
        <span>显示名称</span>
        <span>类型</span>
        <span>必填</span>
        <span>示例值</span>
        <span>说明</span>
        <span>操作</span>
      </div>
      <div v-for="(row, index) in rows" :key="index" class="schema-row">
        <a-input v-model="row.name" placeholder="mobile" @change="applyRows" />
        <a-input v-model="row.title" placeholder="手机号" @change="applyRows" />
        <a-select v-model="row.type" @change="applyRows">
          <a-option value="string">文本</a-option>
          <a-option value="integer">整数</a-option>
          <a-option value="number">数值</a-option>
          <a-option value="boolean">布尔</a-option>
          <a-option value="object">对象</a-option>
          <a-option value="array">数组</a-option>
        </a-select>
        <div class="required-cell">
          <a-switch v-model="row.required" @change="applyRows" />
        </div>
        <a-input v-model="row.example" placeholder="示例" @change="applyRows" />
        <a-input
          v-model="row.description"
          placeholder="字段说明"
          @change="applyRows"
        />
        <a-tooltip content="删除字段">
          <a-button
            shape="circle"
            status="danger"
            aria-label="删除字段"
            @click="removeRow(index)"
          >
            <icon-delete />
          </a-button>
        </a-tooltip>
      </div>
      <button
        v-if="!rows.length"
        type="button"
        class="schema-empty"
        @click="addRow"
      >
        <icon-plus /> 添加第一个字段
      </button>
    </div>
    <p v-if="validationMessage" class="schema-error">{{ validationMessage }}</p>
  </section>
</template>

<script setup lang="ts">
  import { ref, watch } from 'vue';
  import JsonCodeEditor from './JsonCodeEditor.vue';
  import {
    rowsToSchema,
    schemaToRows,
    type JsonSchemaDocument,
    type SchemaFieldRow,
  } from '../utils/product-config';

  const props = withDefaults(
    defineProps<{
      modelValue: JsonSchemaDocument;
      title: string;
      description?: string;
    }>(),
    { description: '' }
  );
  const emit = defineEmits<{
    (event: 'update:modelValue', value: JsonSchemaDocument): void;
  }>();
  const advancedMode = ref(false);
  const rows = ref<SchemaFieldRow[]>(schemaToRows(props.modelValue));
  const validationMessage = ref('');

  watch(
    () => props.modelValue,
    (value) => {
      if (!advancedMode.value) rows.value = schemaToRows(value);
    },
    { deep: true }
  );

  const addRow = (): void => {
    rows.value.push({
      name: '',
      title: '',
      type: 'string',
      required: false,
      description: '',
      example: '',
    });
  };
  const applyRows = (): void => {
    try {
      const schema = rowsToSchema(rows.value);
      validationMessage.value = '';
      emit('update:modelValue', schema);
    } catch (error) {
      validationMessage.value =
        error instanceof Error ? error.message : '字段配置无效';
    }
  };
  const removeRow = (index: number): void => {
    rows.value.splice(index, 1);
    applyRows();
  };
</script>

<style scoped lang="less">
  .schema-editor > header,
  .schema-actions {
    display: flex;
    align-items: center;
  }
  .schema-editor > header {
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 12px;
  }
  .schema-editor > header strong,
  .schema-editor > header span {
    display: block;
  }
  .schema-editor > header span,
  .schema-actions > span {
    margin-top: 3px;
    color: var(--muted);
    font-size: 11px;
  }
  .schema-actions {
    gap: 8px;
  }
  .schema-actions > span {
    margin: 0;
  }
  .schema-table {
    border: 1px solid var(--line);
    overflow-x: auto;
  }
  .schema-head,
  .schema-row {
    display: grid;
    grid-template-columns: 1fr 1fr 110px 70px 1fr 1.5fr 48px;
    gap: 8px;
    align-items: center;
    min-width: 960px;
    padding: 8px;
  }
  .schema-head {
    color: var(--muted);
    background: var(--color-fill-1);
    border-bottom: 1px solid var(--color-border-2);
    font-size: 11px;
    font-weight: 700;
  }
  .schema-row + .schema-row {
    border-top: 1px solid var(--line);
  }
  .required-cell {
    text-align: center;
  }
  .schema-empty {
    width: 100%;
    min-height: 72px;
    color: var(--muted);
    background: var(--surface);
    border: 0;
    cursor: pointer;
  }
  .schema-error {
    margin: 7px 0 0;
    color: var(--danger);
    font-size: 12px;
  }
</style>
