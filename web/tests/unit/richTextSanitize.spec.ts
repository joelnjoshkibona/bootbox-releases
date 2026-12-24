import { describe, expect, it } from 'vitest'
import { sanitizeHtml } from '@/components/app/rich-text/sanitize'

describe('sanitizeHtml (rich-text allowlist)', () => {
  it('keeps allowed tags and drops everything else', () => {
    expect(sanitizeHtml('<p>Entrance faces <strong>Sokoine Road</strong>.</p><ul><li>Parking</li></ul>')).toBe('<p>Entrance faces <strong>Sokoine Road</strong>.</p><ul><li>Parking</li></ul>')
    expect(sanitizeHtml('<p onclick="x()" style="color:red">Hi <span class="a">there</span><script>alert(1)</script></p>')).toBe('<p>Hi there</p>')
    expect(sanitizeHtml('<div>One</div><img src=x onerror=alert(1)>')).toBe('<p>One</p>')
  })

  it('keeps only http(s) and mailto links, with rel="noopener"', () => {
    expect(sanitizeHtml('<a href="https://kilima.example" target="_blank">site</a>')).toBe('<a href="https://kilima.example" rel="noopener">site</a>')
    expect(sanitizeHtml('<a href="javascript:alert(1)">x</a>')).toBe('<a rel="noopener">x</a>')
  })
})
