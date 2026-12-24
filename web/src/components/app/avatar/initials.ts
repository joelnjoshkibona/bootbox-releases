/** Up to two initials of a name ("Amina Juma" → "AJ"), as the prototype's initials() helper. */
export const initialsOf = (name: string): string =>
  (name ?? '')
    .split(/\s+/)
    .filter(Boolean)
    .map((x) => x[0])
    .join('')
    .slice(0, 2)

const AUTO = ['bg-c1/15 text-c1', 'bg-c2/15 text-c2', 'bg-c3/15 text-c3', 'bg-c4/15 text-c4', 'bg-c5/15 text-c5']

/** A stable tint per name (same user, same color everywhere); uses the fixed chart palette. */
export function autoTone(name: string): string {
  let h = 0
  for (const ch of name) h = (h * 31 + ch.charCodeAt(0)) >>> 0
  return AUTO[h % AUTO.length]
}
