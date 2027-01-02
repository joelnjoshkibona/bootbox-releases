/**
 * Rich-text allowlist. The server sanitizes again with the same list (HtmlSanitizerService), so
 * keep both in step. Tags not listed are unwrapped (their text stays); script-like tags are dropped;
 * <div> becomes <p>; links keep only http(s) and mailto hrefs and get rel="noopener". A field with photos in its text
 * (RichText `photos`) also keeps links to them, #photo-<id>; the server's cleaning allows them, and a product's own must too.
 */
export const ALLOWED: Record<string, string[]> = { P: [], H2: [], H3: [], STRONG: [], B: [], EM: [], I: [], U: [], A: ['href'], UL: [], OL: [], LI: [], BLOCKQUOTE: [], BR: [] }

const DROP = /^(SCRIPT|STYLE|IFRAME|OBJECT|EMBED|TEMPLATE|NOSCRIPT|SVG|MATH)$/

const PHOTO = /^#photo-[\w-]+$/

export function sanitizeHtml(html: string, { photos = false } = {}): string {
  const doc = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html')
  const root = doc.body.firstElementChild
  if (!root) return ''
  const walk = (node: Node) =>
    Array.from(node.childNodes).forEach((n) => {
      if (n.nodeType === Node.TEXT_NODE) return
      if (n.nodeType !== Node.ELEMENT_NODE || DROP.test((n as Element).tagName)) {
        n.parentNode?.removeChild(n)
        return
      }
      const el = n as Element
      walk(el)
      if (el.tagName === 'DIV') {
        const p = doc.createElement('p')
        while (el.firstChild) p.appendChild(el.firstChild)
        el.replaceWith(p)
        return
      }
      const allowed = ALLOWED[el.tagName]
      if (!allowed) {
        el.replaceWith(...Array.from(el.childNodes))
        return
      }
      Array.from(el.attributes).forEach((a) => {
        if (!allowed.includes(a.name) || (a.name === 'href' && !/^(https?:|mailto:)/i.test(a.value.trim()) && !(photos && PHOTO.test(a.value)))) el.removeAttribute(a.name)
      })
      if (el.tagName === 'A' && !(photos && PHOTO.test(el.getAttribute('href') ?? ''))) el.setAttribute('rel', 'noopener')
    })
  walk(root)
  return root.innerHTML
}

