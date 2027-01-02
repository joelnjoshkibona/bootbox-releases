import { mergeAttributes, Node, type Editor } from '@tiptap/vue-3'

/** A photo that is somewhere beside the text (attached to the same record): the text only says where it goes. */
export type RichTextPhoto = { id: string; words: string; src?: string | null }

/** One link to a photo in the text, a whole thing: written and deleted at once, never typed into. */
export const PhotoLink = Node.create({
  name: 'photoLink',
  group: 'inline',
  inline: true,
  atom: true,
  priority: 1100, // read before the ordinary link
  addAttributes: () => ({
    id: { default: null, parseHTML: (el) => el.getAttribute('href')?.slice('#photo-'.length) ?? null, renderHTML: () => ({}) },
    words: { default: '', parseHTML: (el) => el.textContent ?? '', renderHTML: () => ({}) },
  }),
  parseHTML: () => [{ tag: 'a[href^="#photo-"]', priority: 1100 }],
  renderHTML: ({ node, HTMLAttributes }) => ['a', mergeAttributes(HTMLAttributes, { href: `#photo-${node.attrs.id}` }), node.attrs.words as string],
  renderText: ({ node }) => node.attrs.words as string, // counted, as the server counts the text it is given
})

/** Puts a photo where the cursor is. A photo is in a text once: one that is there already moves. */
export function placePhoto(editor: Editor, photo: RichTextPhoto) {
  editor
    .chain()
    .focus()
    .command(({ tr }) => {
      const at: number[] = []
      tr.doc.descendants((node, pos) => void (node.type.name === 'photoLink' && String(node.attrs.id) === photo.id && at.push(pos)))
      at.reverse().forEach((pos) => tr.delete(pos, pos + 1)) // from the end, so the places before stay right
      return true
    })
    .insertContent([{ type: 'photoLink', attrs: { id: photo.id, words: photo.words } }, { type: 'text', text: ' ' }])
    .run()
}

/** The links follow the photos: new words show in the text, and a photo taken away takes its link with it. */
export function followPhotos(editor: Editor, photos: RichTextPhoto[], gone: string[]) {
  const words = new Map(photos.map((p) => [p.id, p.words]))
  const tr = editor.state.tr
  editor.state.doc.descendants((node, pos) => {
    if (node.type.name !== 'photoLink') return
    const id = String(node.attrs.id)
    const now = words.get(id)
    if (gone.includes(id)) tr.delete(tr.mapping.map(pos), tr.mapping.map(pos + node.nodeSize))
    else if (now !== undefined && now !== node.attrs.words) tr.setNodeMarkup(tr.mapping.map(pos), undefined, { id, words: now })
  })
  if (tr.docChanged) editor.view.dispatch(tr)
}
