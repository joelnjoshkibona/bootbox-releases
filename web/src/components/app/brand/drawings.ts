/**
 * A product's optional drawings for its sign-in, in its own brand/ folder: `wide-logo.svg` (the whole name, in place of
 * the mark and the name), `line-foot.svg` (a thin line under the form) and `line-fill.svg` (the same, large, behind it).
 * Each is one SVG in `currentColor`. None in Bootbox.
 */
const FILES = import.meta.glob<string>(['../../../../brand/wide-logo.svg', '../../../../brand/line-foot.svg', '../../../../brand/line-fill.svg'], { eager: true, query: '?raw', import: 'default' })
const drawing = (name: string): string | null => {
  const svg = Object.entries(FILES).find(([path]) => path.endsWith(`/${name}.svg`))?.[1]
  return svg ? svg.slice(svg.indexOf('<svg')).trim() : null
}

export const WIDE_LOGO = drawing('wide-logo')
const foot = drawing('line-foot')
export const LINE: { foot: string | null; fill: string | null } = { foot, fill: drawing('line-fill') ?? foot }
