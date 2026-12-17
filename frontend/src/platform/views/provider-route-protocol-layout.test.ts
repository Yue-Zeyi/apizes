import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const VIEW_PATH = fileURLToPath(
  new URL('./ProviderManagementView.vue', import.meta.url)
);

const DRAWER_BODY_HORIZONTAL_PADDING = 32;
const GRID_GAP = 14;
// Arco button radios have 12px horizontal content padding and 1.5px margins.
// The five HTTP verbs occupy at least 312px together at the default 14px type.
const METHOD_RADIO_GROUP_MIN_WIDTH = 312;

type GridTrack = {
  minimum: number;
};

const routeProtocolGridDeclaration = (source: string, startAt = 0): string => {
  const match = source
    .slice(startAt)
    .match(/\.route-protocol-grid\s*\{\s*grid-template-columns:\s*([^;]+);/m);

  if (!match) throw new Error('route protocol grid declaration not found');
  return match[1].trim();
};

const parseGridTracks = (declaration: string): GridTrack[] =>
  Array.from(
    declaration.matchAll(/minmax\((\d+)px,\s*[^)]+\)|(\d+)px/g),
    (match) => ({ minimum: Number(match[1] || match[2]) })
  );

const minimumGridWidth = (tracks: GridTrack[]): number =>
  tracks.reduce((total, track) => total + track.minimum, 0) +
  GRID_GAP * (tracks.length - 1);

describe('provider route protocol layout', () => {
  it('keeps the five-method selector inside its column at the 980px drawer width', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');
    const tracks = parseGridTracks(routeProtocolGridDeclaration(source));
    const drawerContentWidth = 980 - DRAWER_BODY_HORIZONTAL_PADDING;

    expect(tracks).toHaveLength(3);
    expect(tracks[0].minimum).toBeGreaterThanOrEqual(
      METHOD_RADIO_GROUP_MIN_WIDTH
    );
    expect(minimumGridWidth(tracks)).toBeLessThanOrEqual(drawerContentWidth);
  });

  it('uses a non-overflowing protocol grid before the mobile one-column breakpoint', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');
    const mediumLayoutStart = source.indexOf('@media (max-width: 860px)');
    const tracks = parseGridTracks(
      routeProtocolGridDeclaration(source, mediumLayoutStart)
    );
    const drawerContentWidth = 700 - DRAWER_BODY_HORIZONTAL_PADDING;

    expect(mediumLayoutStart).toBeGreaterThan(-1);
    expect(tracks[0].minimum).toBeGreaterThanOrEqual(
      METHOD_RADIO_GROUP_MIN_WIDTH
    );
    expect(minimumGridWidth(tracks)).toBeLessThanOrEqual(drawerContentWidth);
  });
});
