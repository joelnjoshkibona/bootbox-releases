import type { Plugin } from 'vite'

/**
 * Legal comments once, at the end of each file. Vite 8's bundler (Rolldown) keeps legal comments only where they are
 * (`output.comments.legal`), and every Lucide icon carries the same ISC header, so app.js would repeat it for each icon
 * it holds. This moves each file's legal comments to its end, each one once: what esbuild's `legalComments: 'eof'` did
 * before Vite 8. A blank line stays where each comment line was, so the file's source map still points at the right lines. The bundler writes a legal comment on its own line, which is what is matched here.
 */
const LEGAL = /^\/\*(?:![\s\S]*?|\*(?:(?!\*\/)[\s\S])*?@(?:license|preserve)[\s\S]*?)\*\/\n/gm

export function moveLegalComments(code: string): string {
  const found = new Set<string>()
  const rest = code.replace(LEGAL, (comment) => {
    found.add(comment.trimEnd())
    return '\n'.repeat(comment.split('\n').length - 1)
  })
  if (found.size === 0) return code
  return `${rest.replace(/\n*$/, '\n')}${[...found].join('\n')}\n`
}

export function legalCommentsAtEnd(): Plugin {
  return {
    name: 'bootbox-legal-comments-at-end',
    apply: 'build',
    generateBundle(_, bundle) {
      for (const chunk of Object.values(bundle)) if (chunk.type === 'chunk') chunk.code = moveLegalComments(chunk.code)
    },
  }
}
