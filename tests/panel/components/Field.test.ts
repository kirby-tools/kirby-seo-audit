// @vitest-environment happy-dom
import { shallowMount } from '@vue/test-utils'
import { expect, it, vi } from 'vitest'
import { ref } from 'vue'
import Field from '../../../src/panel/components/Field.vue'

vi.mock('kirbyuse', () => ({
  useContent: () => ({ currentContent: ref({}) }),
  usePanel: () => ({}),
}))

vi.mock('@kirby-tools/licensing/components', () => ({
  LicensingButtonGroup: {},
}))

let analyzeOn: () => unknown

vi.mock('../../../src/panel/composables', () => ({
  useAnalysis: (options: { analyzeOn: () => unknown }) => {
    analyzeOn = options.analyzeOn
    return {
      analyze: vi.fn(),
      isAnalyzing: ref(false),
      rating: ref(),
      report: ref(),
    }
  },
  useReportLabels: () => ({}),
  usePluginContext: async () => ({ config: {} }),
}))

it('keeps disabled off k-field', () => {
  const wrapper = shallowMount(Field, {
    props: {
      name: 'seo',
      label: 'SEO Audit',
      licenseStatus: 'active',
      licenseDialog: '',
    },
    attrs: { disabled: true },
  })

  expect(wrapper.attributes('disabled')).toBeUndefined()
})

it('leaves an absent analyzeOn null instead of false', () => {
  shallowMount(Field, {
    props: {
      name: 'seo',
      label: 'SEO Audit',
      licenseStatus: 'active',
      licenseDialog: '',
    },
  })

  expect(analyzeOn()).toBeNull()
})
