/**
 * the splash draws the product's mark (brand/mark.svg) in its parts: the frame (dim while it waits, with a light
 * running round it) and the button (faint, then pressed when the app is ready). The first path is the frame and the
 * rest the button. A mark of one shape has no frame: the light runs round the shape itself and the shape is the button,
 * so the press still shows.
 */
export function splashParts(svg: string): string {
  const paths = svg.match(/<path[^>]*\/>/g) ?? []
  const head = svg.replace(/<path[\s\S]*$/, '').replace(/width="100%" height="100%" /, '')
  const outline = paths[0] ?? ''
  const frame = paths.length > 1 ? outline : ''
  const button = paths.length > 1 ? paths.slice(1).join('') : outline
  return `${head}<g class="sp-frame">${frame}</g><g class="sp-light">${outline.replace('<path ', '<path pathLength="100" ')}</g><g class="sp-button">${button}</g></svg>`
}
