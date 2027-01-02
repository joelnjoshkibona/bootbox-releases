/**
 * Tiptap and ProseMirror (~370 KB) are their own file, loaded by RichText when it mounts (and fetched once the
 * app is idle, so a form opened later, or offline, finds it already there). Nothing else may import this statically.
 */
export { Placeholder } from '@tiptap/extensions'
export { default as StarterKit } from '@tiptap/starter-kit'
export { Editor, EditorContent } from '@tiptap/vue-3'
export { followPhotos, PhotoLink, placePhoto } from '@/components/app/rich-text/photos'
