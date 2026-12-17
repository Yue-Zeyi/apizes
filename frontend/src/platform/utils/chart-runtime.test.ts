import { describe, expect, it } from 'vitest';
import { BarChart, LineChart } from 'echarts/charts';
import {
  GridComponent,
  LegendComponent,
  TooltipComponent,
} from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import { chartModules } from './chart-runtime';

describe('chart runtime', () => {
  it('registers the renderer and every chart module used by operations views', () => {
    expect(chartModules).toEqual(
      expect.arrayContaining([
        CanvasRenderer,
        BarChart,
        LineChart,
        GridComponent,
        LegendComponent,
        TooltipComponent,
      ])
    );
  });
});
