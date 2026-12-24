import pluginVue from 'eslint-plugin-vue'
import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript'

export default defineConfigWithVueTs(
  // tools/ and brand/ are the repository's (beside the web app when it is a product's only part), not the web app's code
  { ignores: ['dist/**', 'node_modules/**', 'playwright-report/**', 'test-results/**', 'tools/**', 'brand/**'] },
  pluginVue.configs['flat/recommended'],
  vueTsConfigs.recommended,
  {
    rules: {
      // shadcn-vue style: one-word primitive names (Button, Input, Badge) are the library's names.
      'vue/multi-word-component-names': 'off',
      // Ported prototype markup keeps its long single-line class lists.
      'vue/max-attributes-per-line': 'off',
      'vue/singleline-html-element-content-newline': 'off',
      'vue/html-self-closing': 'off',
      // Optional props are undefined by default; TypeScript already types them as optional.
      'vue/require-default-prop': 'off',
    },
  },
)
