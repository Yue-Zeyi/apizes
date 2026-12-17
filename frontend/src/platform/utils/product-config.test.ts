import { describe, expect, it } from 'vitest';
import { parseJsonObject, rowsToSchema, schemaToRows } from './product-config';

describe('product configuration helpers', () => {
  it('converts JSON Schema properties into stable editable rows', () => {
    expect(
      schemaToRows({
        type: 'object',
        required: ['mobile'],
        properties: {
          mobile: {
            type: 'string',
            title: '手机号',
            description: '11 位手机号码',
            example: '13800138000',
          },
          count: { type: 'integer', title: '返回数量' },
        },
      })
    ).toEqual([
      {
        name: 'mobile',
        title: '手机号',
        type: 'string',
        required: true,
        description: '11 位手机号码',
        example: '13800138000',
      },
      {
        name: 'count',
        title: '返回数量',
        type: 'integer',
        required: false,
        description: '',
        example: '',
      },
    ]);
  });

  it('builds JSON Schema and rejects duplicate or empty field names', () => {
    expect(
      rowsToSchema([
        {
          name: 'matched',
          title: '是否一致',
          type: 'boolean',
          required: true,
          description: '核验结果',
          example: 'true',
        },
      ])
    ).toEqual({
      type: 'object',
      required: ['matched'],
      properties: {
        matched: {
          type: 'boolean',
          title: '是否一致',
          description: '核验结果',
          example: true,
        },
      },
    });
    expect(() =>
      rowsToSchema([
        {
          name: '',
          title: '',
          type: 'string',
          required: false,
          description: '',
          example: '',
        },
      ])
    ).toThrow('字段名不能为空');
    expect(() =>
      rowsToSchema([
        {
          name: 'code',
          title: '编码',
          type: 'string',
          required: false,
          description: '',
          example: '',
        },
        {
          name: 'code',
          title: '重复编码',
          type: 'string',
          required: false,
          description: '',
          example: '',
        },
      ])
    ).toThrow('字段名不能重复');
  });

  it('parses only JSON objects with a field-specific error', () => {
    expect(parseJsonObject('', '请求示例')).toEqual({});
    expect(parseJsonObject('{"mobile":"13800138000"}', '请求示例')).toEqual({
      mobile: '13800138000',
    });
    expect(() => parseJsonObject('[]', '请求示例')).toThrow(
      '请求示例必须是 JSON 对象'
    );
    expect(() => parseJsonObject('{bad', '请求示例')).toThrow(
      '请求示例不是有效的 JSON'
    );
  });
});
