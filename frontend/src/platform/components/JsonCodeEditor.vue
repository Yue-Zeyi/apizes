<template>
  <div class="json-editor">
    <header>
      <span>{{ label }}</span>
      <div>
        <a-tag :color="isValid ? 'green' : 'red'">
          {{ isValid ? 'JSON 有效' : 'JSON 无效' }}
        </a-tag>
        <a-button size="mini" @click="formatValue">
          <icon-code /> 格式化
        </a-button>
      </div>
    </header>
    <a-textarea
      v-model="textValue"
      class="mono"
      :auto-size="{ minRows, maxRows }"
      :placeholder="placeholder"
      @blur="applyValue"
      @input="validateText"
    />
    <p v-if="!isValid">{{ errorMessage }}</p>
  </div>
</template>

<script setup lang="ts">
  import { ref, watch } from 'vue';
  import { parseJsonObject } from '../utils/product-config';

  const props = withDefaults(
    defineProps<{
      modelValue: Record<string, unknown>;
      label?: string;
      placeholder?: string;
      minRows?: number;
      maxRows?: number;
    }>(),
    {
      label: 'JSON',
      placeholder: '{}',
      minRows: 8,
      maxRows: 18,
    }
  );
  const emit = defineEmits<{
    (event: 'update:modelValue', value: Record<string, unknown>): void;
    (event: 'validityChange', valid: boolean, message: string): void;
  }>();

  const textValue = ref(JSON.stringify(props.modelValue || {}, null, 2));
  const isValid = ref(true);
  const errorMessage = ref('');

  watch(
    () => props.modelValue,
    (value) => {
      const next = JSON.stringify(value || {}, null, 2);
      if (next !== textValue.value) textValue.value = next;
      isValid.value = true;
      errorMessage.value = '';
      emit('validityChange', true, '');
    },
    { deep: true }
  );

  const validateText = (value?: string): void => {
    const nextValue = value ?? textValue.value;
    if (value !== undefined) textValue.value = value;
    try {
      parseJsonObject(nextValue, props.label);
      isValid.value = true;
      errorMessage.value = '';
      emit('validityChange', true, '');
    } catch (error) {
      isValid.value = false;
      errorMessage.value = error instanceof Error ? error.message : 'JSON 无效';
      emit('validityChange', false, errorMessage.value);
    }
  };
  const applyValue = (): void => {
    validateText();
    if (!isValid.value) return;
    emit('update:modelValue', parseJsonObject(textValue.value, props.label));
  };
  const formatValue = (): void => {
    validateText();
    if (!isValid.value) return;
    const parsed = parseJsonObject(textValue.value, props.label);
    textValue.value = JSON.stringify(parsed, null, 2);
    emit('update:modelValue', parsed);
  };
</script>

<style scoped lang="less">
  .json-editor > header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 8px;
  }
  .json-editor > header > span {
    font-weight: 600;
  }
  .json-editor > header > div {
    display: flex;
    align-items: center;
    gap: 7px;
  }
  .json-editor :deep(textarea) {
    color: var(--brand-blue-soft);
    background: var(--surface-strong);
    border-color: var(--surface-strong-line);
    line-height: 1.65;
  }
  .json-editor > p {
    margin: 6px 0 0;
    color: var(--danger);
    font-size: 12px;
  }
</style>
