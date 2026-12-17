import type { DebugProductResult } from '../types';

export interface DebugSchemaProperty {
  type?: string;
  title?: string;
  description?: string;
  enum?: unknown[];
  example?: unknown;
  default?: unknown;
  properties?: Record<string, DebugSchemaProperty>;
  items?: DebugSchemaProperty;
}

export interface DebugSchemaDocument extends DebugSchemaProperty {
  required?: string[];
  properties?: Record<string, DebugSchemaProperty>;
}

export interface CodeSampleInput {
  method: string;
  endpoint: string;
  payload: Record<string, unknown>;
  origin: string;
  contentType?: string;
}

export interface CodeSamples {
  curl: string;
  javascript: string;
  php: string;
  python: string;
}

export type DebugFieldControl = 'text' | 'number' | 'boolean' | 'enum' | 'json';

export interface DebugField {
  name: string;
  label: string;
  description: string;
  required: boolean;
  control: DebugFieldControl;
  property: DebugSchemaProperty;
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
  value !== null && typeof value === 'object' && !Array.isArray(value);

export const extractDebugResult = (
  value: unknown
): DebugProductResult | null => {
  if (!isRecord(value)) return null;
  let result: Record<string, unknown> | null = null;
  if (isRecord(value.data)) {
    result = value.data;
  } else if (isRecord(value.meta) && isRecord(value.meta.debug_result)) {
    result = value.meta.debug_result;
  }
  if (!result) return null;
  if (
    typeof result.request_id !== 'string' ||
    typeof result.status !== 'string' ||
    typeof result.result_code !== 'string' ||
    typeof result.idempotency_key !== 'string'
  ) {
    return null;
  }

  return result as unknown as DebugProductResult;
};

const fieldControl = (property: DebugSchemaProperty): DebugFieldControl => {
  if (property.enum?.length) return 'enum';
  if (property.type === 'boolean') return 'boolean';
  if (property.type === 'integer' || property.type === 'number')
    return 'number';
  if (property.type === 'array' || property.type === 'object') return 'json';
  return 'text';
};

export const buildDebugFields = (
  schema: DebugSchemaDocument | undefined
): DebugField[] => {
  const required = new Set(schema?.required || []);
  return Object.entries(schema?.properties || {}).map(([name, property]) => ({
    name,
    label: property.title || name,
    description: property.description || '',
    required: required.has(name),
    control: fieldControl(property),
    property,
  }));
};

const isEmpty = (value: unknown): boolean =>
  value === null || value === undefined || value === '';

export const validateDebugPayload = (
  payload: Record<string, unknown>,
  schema: DebugSchemaDocument | undefined
): Record<string, string> => {
  const errors: Record<string, string> = {};
  buildDebugFields(schema).forEach((field) => {
    const value = payload[field.name];
    if (field.required && isEmpty(value)) {
      errors[field.name] = `${field.label}为必填项`;
      return;
    }
    if (isEmpty(value)) return;
    if (
      field.property.type === 'integer' &&
      (typeof value !== 'number' || !Number.isInteger(value))
    ) {
      errors[field.name] = `${field.label}必须是整数`;
      return;
    }
    if (
      field.property.type === 'number' &&
      (typeof value !== 'number' || !Number.isFinite(value))
    ) {
      errors[field.name] = `${field.label}必须是数字`;
      return;
    }
    if (field.property.type === 'boolean' && typeof value !== 'boolean') {
      errors[field.name] = `${field.label}必须是布尔值`;
      return;
    }
    if (field.property.type === 'array' && !Array.isArray(value)) {
      errors[field.name] = `${field.label}必须是 JSON 数组`;
      return;
    }
    if (
      field.property.type === 'object' &&
      (value === null || typeof value !== 'object' || Array.isArray(value))
    ) {
      errors[field.name] = `${field.label}必须是 JSON 对象`;
      return;
    }
    if (
      field.property.enum?.length &&
      !field.property.enum.some((item) => item === value)
    ) {
      errors[field.name] = `${field.label}不是可选值`;
    }
  });
  return errors;
};

const defaultValue = (property: DebugSchemaProperty): unknown => {
  if (property.default !== undefined) return property.default;
  if (property.example !== undefined) return property.example;
  if (property.enum?.length) return property.enum[0];
  if (property.type === 'integer' || property.type === 'number') return 0;
  if (property.type === 'boolean') return false;
  if (property.type === 'array') return [];
  if (property.type === 'object') return {};
  return '';
};

export const buildDebugPayload = (
  schema: DebugSchemaDocument | undefined,
  example: Record<string, unknown> | undefined
): Record<string, unknown> =>
  Object.fromEntries(
    Object.entries(schema?.properties || {}).map(([name, property]) => [
      name,
      example && Object.prototype.hasOwnProperty.call(example, name)
        ? example[name]
        : defaultValue(property),
    ])
  );

const normalizeOrigin = (origin: string): string => origin.replace(/\/$/, '');

type QueryEntry = [name: string, value: string];
type SampleTransport = 'form' | 'json' | 'multipart' | 'query';

const flattenQueryValue = (name: string, value: unknown): QueryEntry[] => {
  if (Array.isArray(value)) {
    return value.flatMap((item, index) =>
      flattenQueryValue(`${name}[${index}]`, item)
    );
  }
  if (isRecord(value)) {
    return Object.entries(value).flatMap(([key, item]) =>
      flattenQueryValue(`${name}[${key}]`, item)
    );
  }
  return [[name, value === null || value === undefined ? '' : String(value)]];
};

const queryEntries = (payload: Record<string, unknown>): QueryEntry[] =>
  Object.entries(payload).flatMap(([name, value]) =>
    flattenQueryValue(name, value)
  );

const encodeQueryPart = (value: string): string =>
  encodeURIComponent(value).replace(
    /[!'()*]/g,
    (character) => `%${character.charCodeAt(0).toString(16).toUpperCase()}`
  );

const queryString = (entries: QueryEntry[]): string =>
  entries
    .map(
      ([name, value]) => `${encodeQueryPart(name)}=${encodeQueryPart(value)}`
    )
    .join('&');

const shellString = (value: string): string =>
  `'${value.replace(/'/g, "'\\''")}'`;

const phpString = (value: string): string =>
  `'${value.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;

const phpLiteral = (value: unknown): string => {
  if (value === null || value === undefined) return 'null';
  if (typeof value === 'string') return phpString(value);
  if (typeof value === 'boolean') return value ? 'true' : 'false';
  if (typeof value === 'number') return String(value);
  if (Array.isArray(value)) return `[${value.map(phpLiteral).join(', ')}]`;
  if (typeof value === 'object') {
    return `[${Object.entries(value)
      .map(([key, item]) => `${phpString(key)} => ${phpLiteral(item)}`)
      .join(', ')}]`;
  }
  return phpString(String(value));
};

const pythonString = (value: string): string =>
  `'${value.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;

const pythonLiteral = (value: unknown): string => {
  if (value === null || value === undefined) return 'None';
  if (typeof value === 'string') return pythonString(value);
  if (typeof value === 'boolean') return value ? 'True' : 'False';
  if (typeof value === 'number') return String(value);
  if (Array.isArray(value)) return `[${value.map(pythonLiteral).join(', ')}]`;
  if (typeof value === 'object') {
    return `{${Object.entries(value)
      .map(([key, item]) => `${pythonString(key)}: ${pythonLiteral(item)}`)
      .join(', ')}}`;
  }
  return pythonString(String(value));
};

export const buildCodeSamples = ({
  method,
  endpoint,
  payload,
  origin,
  contentType,
}: CodeSampleInput): CodeSamples => {
  const normalizedMethod = method.toUpperCase();
  const normalizedContentType = (contentType || 'application/json')
    .split(';')[0]
    .trim()
    .toLowerCase();
  const entries = queryEntries(payload);
  const isQuery =
    normalizedMethod === 'GET' || normalizedContentType === 'query';
  const isForm = normalizedContentType === 'application/x-www-form-urlencoded';
  const isMultipart = normalizedContentType === 'multipart/form-data';
  let transport: SampleTransport = 'json';
  if (isQuery) transport = 'query';
  else if (isForm) transport = 'form';
  else if (isMultipart) transport = 'multipart';
  const query = isQuery ? queryString(entries) : '';
  const url = `${normalizeOrigin(origin)}${endpoint}${
    query ? `${endpoint.includes('?') ? '&' : '?'}${query}` : ''
  }`;
  const body = JSON.stringify(payload, null, 2);
  const compactBody = JSON.stringify(payload);
  const hasBody = !isQuery;
  const curlBody = hasBody
    ? ` \\\n  --data '${compactBody.replace(/'/g, "'\\''")}'`
    : '';

  const contentTypeHeader = (): string => {
    if (transport === 'form') {
      return " \\\n  --header 'Content-Type: application/x-www-form-urlencoded'";
    }
    if (transport === 'json') {
      return " \\\n  --header 'Content-Type: application/json'";
    }
    return '';
  };

  const generatedCurlBody = (): string => {
    if (transport === 'form') {
      return entries
        .map(
          ([name, value]) =>
            ` \\\n  --data-urlencode ${shellString(`${name}=${value}`)}`
        )
        .join('');
    }
    if (transport === 'multipart') {
      return entries
        .map(
          ([name, value]) => ` \\\n  --form ${shellString(`${name}=${value}`)}`
        )
        .join('');
    }
    return transport === 'json' ? curlBody : '';
  };
  const appendJavascriptEntries = (variable: string): string =>
    entries
      .map(
        ([name, value]) =>
          `${variable}.append(${JSON.stringify(name)}, ${JSON.stringify(
            value
          )});`
      )
      .join('\n');
  const javascriptBody = (): string => {
    if (transport === 'form') {
      return `const body = new URLSearchParams();\n${appendJavascriptEntries(
        'body'
      )}\n\n`;
    }
    if (transport === 'multipart') {
      return `const body = new FormData();\n${appendJavascriptEntries(
        'body'
      )}\n\n`;
    }
    return '';
  };
  const phpPayload =
    isForm || isMultipart
      ? phpLiteral(payload)
      : `json_encode(${phpLiteral(payload)}, JSON_UNESCAPED_UNICODE)`;
  const pythonPayload =
    isForm || isMultipart
      ? pythonLiteral(Object.fromEntries(entries))
      : pythonLiteral(payload);
  let javascriptContentType = '';
  let javascriptRequestBody = '';
  let phpPostFields = '';
  let phpContentType = '';
  let pythonContentType = '';
  let pythonSetup = '';
  let pythonRequestBody = '';

  if (transport === 'form') {
    javascriptContentType =
      "\n    'Content-Type': 'application/x-www-form-urlencoded',";
    javascriptRequestBody = '\n  body,';
    phpPostFields = '\n    CURLOPT_POSTFIELDS => http_build_query($payload),';
    phpContentType =
      "\n        'Content-Type: application/x-www-form-urlencoded',";
    pythonContentType =
      "\n    'Content-Type': 'application/x-www-form-urlencoded',";
    pythonSetup = `
payload = ${pythonPayload}
`;
    pythonRequestBody = '\n    data=payload,';
  } else if (transport === 'multipart') {
    javascriptRequestBody = '\n  body,';
    phpPostFields = '\n    CURLOPT_POSTFIELDS => $payload,';
    pythonSetup = `
payload = ${pythonPayload}
files = {key: (None, value) for key, value in payload.items()}
`;
    pythonRequestBody = '\n    files=files,';
  } else if (transport === 'json') {
    javascriptContentType = "\n    'Content-Type': 'application/json',";
    javascriptRequestBody = `\n  body: JSON.stringify(${body}),`;
    phpPostFields = '\n    CURLOPT_POSTFIELDS => $payload,';
    phpContentType = "\n        'Content-Type: application/json',";
    pythonContentType = "\n    'Content-Type': 'application/json',";
    pythonRequestBody = `\n    json=${pythonLiteral(payload)},`;
  }

  return {
    curl: `curl --request ${normalizedMethod} '${url}' \\\n  --header 'Authorization: Bearer YOUR_CALL_SECRET' \\\n  --header "Idempotency-Key: request_$(openssl rand -hex 16)"${contentTypeHeader()}${generatedCurlBody()}`,
    javascript: `const idempotencyKey = \`request_\${crypto.randomUUID()}\`;
${javascriptBody}const response = await fetch('${url}', {
  method: '${normalizedMethod}',
  headers: {
    Authorization: 'Bearer YOUR_CALL_SECRET',
    'Idempotency-Key': idempotencyKey,${javascriptContentType}
  },${javascriptRequestBody}
});

const result = await response.json();`,
    php: `<?php
$payload = ${phpPayload};
$idempotencyKey = 'request_'.bin2hex(random_bytes(16));
$curl = curl_init();
curl_setopt_array($curl, [
    CURLOPT_URL => '${url}',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => '${normalizedMethod}',${phpPostFields}
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer YOUR_CALL_SECRET',
        'Idempotency-Key: '.$idempotencyKey,${phpContentType}
    ],
]);
$response = curl_exec($curl);
curl_close($curl);`,
    python: `import requests
from uuid import uuid4

idempotency_key = f'request_{uuid4().hex}'
headers = {
    'Authorization': 'Bearer YOUR_CALL_SECRET',
    'Idempotency-Key': idempotency_key,${pythonContentType}
}
${pythonSetup}
response = requests.request(
    '${normalizedMethod}',
    '${url}',
    headers=headers,${pythonRequestBody}
    timeout=15,
)
response.raise_for_status()
result = response.json()`,
  };
};
