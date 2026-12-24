import { cloneVNode, Fragment, h, isVNode, type FunctionalComponent, type VNode } from 'vue'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'

/**
 * A form's footer while its save waits for approval: its main button (the one drawn as the default) says `word`
 * ("Request to save") in place of its own, whatever form wrote it; the rest stays.
 */
export const AskingFooter: FunctionalComponent<{ word: string | null }> = (props, { slots }) => {
  const nodes = slots.default?.() ?? []
  return props.word ? nodes.map((n) => reword(n, props.word!)) : nodes
}
AskingFooter.props = ['word']

function reword(node: VNode, word: string): VNode {
  if (node.type === Fragment && Array.isArray(node.children)) {
    const copy = cloneVNode(node)
    copy.children = node.children.map((c) => (isVNode(c) ? reword(c, word) : c))
    return copy
  }
  const variant = node.props?.variant
  if (node.type !== Button || (variant && variant !== 'default')) return node
  return h(Button, node.props, { default: () => [h(Icon, { name: 'Stamp', size: 14 }), word] })
}
