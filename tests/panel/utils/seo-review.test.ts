// @vitest-environment happy-dom
import type { YoastAnalysisOptions } from '../../../src/panel/types'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { extractContent } from '../../../src/panel/utils/seo-review'

const workers: FakeWorker[] = []

class FakeWorker {
  url: string
  postMessage = vi.fn()
  terminate = vi.fn()

  constructor(url: string) {
    this.url = url
    workers.push(this)
  }
}

class FakeAnalysisWorkerWrapper {
  initialize = vi.fn()
  analyze = vi.fn(async () => ({
    result: { seo: { '': { results: [] } }, readability: { results: [] } },
  }))
}

vi.mock('kirbyuse', () => ({
  resolvePluginAsset: (filename: string) => ({ url: `/media/${filename}` }),
  loadPluginModule: async () => ({
    Paper: class {},
    helpers: { measureTextWidth: () => 0 },
    AnalysisTranslations: {},
    AnalysisWorkerWrapper: FakeAnalysisWorkerWrapper,
  }),
}))

const options: YoastAnalysisOptions = {
  assessments: [],
  logLevel: 1,
  keyword: '',
  synonyms: [],
  url: 'https://example.com/about',
  title: 'About',
  description: '',
  language: 'de-DE',
}

describe('analysis worker', () => {
  beforeEach(() => {
    vi.resetModules()
    vi.stubGlobal('Worker', FakeWorker)
    workers.length = 0
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('hands a preloaded worker its language once and keeps it for the next run', async () => {
    const { createYoastSeoReport, preloadYoastSeo } =
      await import('../../../src/panel/utils/seo-review')

    preloadYoastSeo()
    expect(workers).toHaveLength(1)

    await runReport(createYoastSeoReport)
    preloadYoastSeo()
    await runReport(createYoastSeoReport)

    expect(workers).toHaveLength(1)
    expect(workers[0]!.postMessage).toHaveBeenCalledExactlyOnceWith({ language: 'de' })
  })

  it('replaces the de worker for an en-US options.language', async () => {
    const { createYoastSeoReport, preloadYoastSeo } =
      await import('../../../src/panel/utils/seo-review')

    await runReport(createYoastSeoReport)
    preloadYoastSeo()
    await runReport(createYoastSeoReport, 'en-US')

    expect(workers).toHaveLength(2)
    expect(workers[0]!.terminate).toHaveBeenCalledOnce()
    expect(workers[1]!.postMessage).toHaveBeenCalledExactlyOnceWith({ language: 'en' })
  })
})

function runReport(
  createYoastSeoReport: typeof import('../../../src/panel/utils/seo-review').createYoastSeoReport,
  language = options.language,
) {
  return createYoastSeoReport({
    htmlDocument: new DOMParser().parseFromString('<main>Text</main>', 'text/html'),
    contentSelector: 'main',
    options: { ...options, language },
    language: 'de',
  })
}

describe('extractContent', () => {
  it('keeps the tags of the elements the selector matches', () => {
    const htmlDocument = new DOMParser().parseFromString(
      `<main><h2>Title</h2><img src="a.jpg" alt=""></main>`,
      'text/html',
    )

    expect(extractContent(htmlDocument, 'main > *')).toBe(
      `<h2>Title</h2>\n<img src="a.jpg" alt="">`,
    )
  })
})
