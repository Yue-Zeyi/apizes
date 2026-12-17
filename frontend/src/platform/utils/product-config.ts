type SchemaFieldType =
  | 'string'
  | 'integer'
  | 'number'
  | 'boolean'
  | 'object'
  | 'array';

export interface SchemaFieldRow {
  name: string;
  title: string;
  type: SchemaFieldType;
  required: boolean;
  description: string;
  example: string;
}

interface SchemaProperty {
  type?: SchemaFieldType;
  title?: string;
  description?: string;
  example?: unknown;
  [key: string]: unknown;
}

export interface JsonSchemaDocument {
  type?: string;
  required?: string[];
  properties?: Record<string, SchemaProperty>;
  [key: string]: unknown;
}

const exampleText = (value: unknown): string => {
  if (value === undefined || value === null) return '';
  return typeof value === 'string' ? value : JSON.stringify(value);
};

export const schemaToRows = (
  schema: JsonSchemaDocument | null | undefined
): SchemaFieldRow[] => {
  const required = new Set(schema?.required || []);
  return Object.entries(schema?.properties || {}).map(([name, property]) => ({
    name,
    title: property.title || '',
    type: property.type || 'string',
    required: required.has(name),
    description: property.description || '',
    example: exampleText(property.example),
  }));
};

const typedExample = (value: string, type: SchemaFieldType): unknown => {
  if (type === 'boolean') {
    if (value === 'true') return true;
    if (value === 'false') return false;
  }
  if (type === 'integer' || type === 'number') {
    const numeric = Number(value);
    if (Number.isFinite(numeric)) return numeric;
  }
  if (type === 'object' || type === 'array') {
    try {
      return JSON.parse(value);
    } catch {
      return value;
    }
  }
  return value;
};

export const rowsToSchema = (rows: SchemaFieldRow[]): JsonSchemaDocument => {
  const names = rows.map((row) => row.name.trim());
  if (names.some((name) => !name)) throw new Error('字段名不能为空');
  if (new Set(names).size !== names.length) throw new Error('字段名不能重复');

  const properties = Object.fromEntries(
    rows.map((row, index) => {
      const property: SchemaProperty = { type: row.type };
      if (row.title.trim()) property.title = row.title.trim();
      if (row.description.trim()) property.description = row.description.trim();
      if (row.example.trim())
        property.example = typedExample(row.example.trim(), row.type);
      return [names[index], property];
    })
  );
  const required = rows
    .filter((row) => row.required)
    .map((row) => row.name.trim());

  return {
    type: 'object',
    ...(required.length ? { required } : {}),
    properties,
  };
};

export const parseJsonObject = (
  value: string,
  label: string
): Record<string, unknown> => {
  if (!value.trim()) return {};
  let parsed: unknown;
  try {
    parsed = JSON.parse(value);
  } catch {
    throw new Error(`${label}不是有效的 JSON`);
  }
  if (parsed === null || Array.isArray(parsed) || typeof parsed !== 'object') {
    throw new Error(`${label}必须是 JSON 对象`);
  }
  return parsed as Record<string, unknown>;
};
