import { type ClassValue, clsx } from 'clsx'

/**
 * Joins class names the way the prototype's cn does: no merging, so when two Tailwind classes clash (a size's
 * h-8 and a page's h-7) the stylesheet order decides, exactly as in the prototype and its screenshots.
 */
export function cn(...inputs: ClassValue[]) {
  return clsx(inputs)
}
